<?php

namespace App\Services;

use App\Models\CustomerMonthlySubscription;
use App\Models\Order;
use App\Models\PaymentRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Customer eligibility is independent of vendor assignment and security deposits. */
class CustomerPurchaseEligibilityService
{
    private const PAYMENT_RESERVATION_MINUTES = 60;

    public function enabled(): bool
    {
        return Schema::hasTable('customer_checkout_operations');
    }

    public function status(object $customer): array
    {
        $subscription = app(CustomerMonthlySubscriptionService::class)->status((int) $customer->id);
        $renewalRequired = $subscription['status'] === 'expired';
        $awaitingPackage = !$subscription['active'] && Order::where('customer_id', $customer->id)
            ->where('is_guest', 0)->whereIn('order_status', ['pending', 'confirmed', 'processing'])->exists();
        $activated = true;
        $newAccount = in_array($customer->onboarding_journey, ['checkout_first', 'standard'], true)
            && !\App\Models\CustomerMonthlySubscription::where('customer_id', $customer->id)->exists();
        $first = ($newAccount || ($customer->onboarding_journey === 'checkout_first' && $subscription['active']))
            && !$customer->first_checkout_operation_id
            && !Order::where('customer_id', $customer->id)->where('is_guest', 0)->exists();
        $resume = $customer->first_checkout_operation_id && $this->enabled()
            && DB::table('customer_checkout_operations')->where('id', $customer->first_checkout_operation_id)->whereNull('consumed_at')->exists();
        $reasons = [];
        if (!$customer->is_active || $customer->account_deleted_at) $reasons[] = 'administrative_freeze';
        if (!$subscription['active']) $reasons[] = 'monthly_subscription';
        return [
            'onboarding_journey' => $customer->onboarding_journey ?: 'legacy',
            'account_activated' => $activated,
            'administratively_frozen' => !(bool) $customer->is_active || (bool) $customer->account_deleted_at,
            'subscription' => $subscription,
            'is_urgent_account' => $newAccount,
            'show_credit_indicator' => app(CustomerMonthlyAllowanceService::class)->enforcesCheckoutLimit()
                && !$newAccount && $subscription['active'],
            'can_pay_before_subscription' => !$subscription['active'] && !$renewalRequired && !$awaitingPackage,
            'initial_order_exception_available' => $first,
            'can_resume_initial_checkout' => (bool) $resume,
            'can_checkout' => !$renewalRequired && !in_array('administrative_freeze', $reasons, true),
            'pending_reasons' => $reasons,
            'message' => $this->message($reasons),
        ];
    }

    public function paymentSecondsRemaining(object $operation): int
    {
        return $operation->consumed_at ? 0 : max(0, Carbon::parse($operation->created_at)
            ->addMinutes(self::PAYMENT_RESERVATION_MINUTES)->timestamp - now()->timestamp);
    }

    public function expireAbandonedCheckout(int $customerId, ?string $operationId = null, ?string $confirmedPaymentId = null): void
    {
        $stale = DB::table('customer_checkout_operations')->where('customer_id', $customerId)
            ->whereNull('consumed_at')->where('created_at', '<=', now()->subMinutes(self::PAYMENT_RESERVATION_MINUTES))
            ->when($operationId, fn ($query) => $query->where('id', $operationId));
        if (!$operationId) {
            // Each stale operation is closed on its own so one that already has an order or payment cannot block the rest.
            foreach ((clone $stale)->orderBy('created_at')->pluck('id') as $staleId) {
                $this->expireAbandonedCheckout($customerId, (string) $staleId);
            }
            return;
        }
        if (!(clone $stale)->exists()) return;

        DB::transaction(function () use ($customerId, $stale, $confirmedPaymentId) {
            $customer = User::lockForUpdate()->find($customerId);
            if (!$customer) return;

            $operation = $stale->lockForUpdate()->first();
            if (!$operation || Order::where('customer_id', $customerId)
                ->where('customer_checkout_operation_id', $operation->id)->exists()) return;

            if (Schema::hasTable('payment_requests')) {
                $payments = PaymentRequest::where('payer_id', $customerId)
                    ->where('additional_data->customer_checkout_operation_id', $operation->id)
                    ->when($confirmedPaymentId, fn ($query) => $query->where('id', '<>', $confirmedPaymentId))
                    ->lockForUpdate()->get(['is_paid']);
                if ($payments->contains(fn ($payment) => (bool) $payment->is_paid)) return;
            }

            if (app(CustomerMonthlyAllowanceService::class)->enforcesCheckoutLimit() && !empty($operation->monthly_subscription_id)) {
                $subscription = CustomerMonthlySubscription::where('customer_id', $customerId)
                    ->lockForUpdate()->findOrFail($operation->monthly_subscription_id);
                $unconverted = max(0, (float) $operation->reserved_limit_amount - (float) $operation->converted_limit_amount);
                $subscription->update(['committed_allowance' => max(0, round((float) $subscription->committed_allowance - $unconverted, 3))]);
            }

            // A closed operation without order IDs retains its snapshot for delayed payment reconciliation.
            DB::table('customer_checkout_operations')->where('id', $operation->id)
                ->update(['consumed_at' => now(), 'updated_at' => now()]);
            if ($customer->first_checkout_operation_id === $operation->id) {
                DB::table('users')->where('id', $customerId)->update(['first_checkout_operation_id' => null]);
            }
        }, 3);
    }

    public function reserve(int $customerId, string $fingerprint, ?string $operationId = null, string $method = '', ?array $cartSnapshot = null): object
    {
        if (!$operationId) $this->expireAbandonedCheckout($customerId);

        return DB::transaction(function () use ($customerId, $fingerprint, $operationId, $method, $cartSnapshot) {
            $customer = User::lockForUpdate()->findOrFail($customerId);
            $state = $this->status($customer);
            if ($operationId) {
                $operation = DB::table('customer_checkout_operations')->where('id', $operationId)
                    ->where('customer_id', $customerId)->lockForUpdate()->first();
                if (!$operation) $this->deny(['invalid_checkout_operation']);
                // A confirmed gateway callback may arrive after expiry; its server reservation is authoritative.
                return $operation;
            }
            if (!$state['can_checkout']) $this->deny($state['pending_reasons']);
            $open = DB::table('customer_checkout_operations')->where('customer_id', $customerId)->whereNull('consumed_at')->lockForUpdate()->first();
            if ($open) {
                if (!hash_equals($open->cart_fingerprint, $fingerprint)) $this->deny(['pending_checkout_changed']);
                if (!$open->first_exception && $state['pending_reasons']) $this->deny($state['pending_reasons']);
                if ($open->first_exception && in_array($method, ['cash_on_delivery', 'cash'], true)) $this->deny(['first_order_prepayment']);
                return $open;
            }
            if ($customer->first_checkout_operation_id) {
                $existing = DB::table('customer_checkout_operations')->where('id', $customer->first_checkout_operation_id)->lockForUpdate()->first();
                if ($existing && !$existing->consumed_at && hash_equals($existing->cart_fingerprint, $fingerprint)) return $existing;
            }
            if ($state['pending_reasons'] && !$state['initial_order_exception_available'] && !$state['can_pay_before_subscription']) $this->deny($state['pending_reasons']);
            $exception = $state['initial_order_exception_available'] || $state['can_pay_before_subscription'];
            if ($exception && in_array($method, ['cash_on_delivery', 'cash'], true)) $this->deny(['first_order_prepayment']);
            $amount = 0.0;
            if (app(CustomerMonthlyAllowanceService::class)->enforcesCheckoutLimit() && $cartSnapshot !== null) {
                $amount = round((float) collect($cartSnapshot)->sum(fn ($group) => collect($group['cart_list'] ?? [])->sum(fn ($item) => max(0, (float) ($item['price'] ?? 0) - (float) ($item['discount'] ?? 0)) * (int) ($item['quantity'] ?? 0))), 3);
                app(CustomerMonthlyAllowanceService::class)->assertCart($customerId, $amount, $exception);
            }
            $id = (string) Str::uuid();
            $record = [
                'id' => $id, 'customer_id' => $customerId, 'cart_fingerprint' => $fingerprint,
                'first_exception' => $exception, 'qualified_at' => $state['pending_reasons'] ? null : now(),
                'created_at' => now(), 'updated_at' => now(),
            ];
            if (Schema::hasColumn('customer_checkout_operations', 'origin_snapshot')) {
                $record['origin_snapshot'] = json_encode([
                    'version' => 1,
                    'onboarding_journey' => $state['onboarding_journey'],
                    'is_first_order' => $state['initial_order_exception_available'],
                    'account_activation_status' => $customer->activation_status,
                    'account_activated' => $state['account_activated'],
                    'has_active_package' => $state['subscription']['active'],
                    'package_id' => $state['subscription']['package_id'] ?? null,
                    'recorded_at' => now()->toIso8601String(),
                ], JSON_UNESCAPED_UNICODE);
            }
            if (!$exception && app(CustomerMonthlyAllowanceService::class)->enforcesCheckoutLimit() && Schema::hasColumn('customer_checkout_operations','monthly_subscription_id')) {
                $sub = app(CustomerMonthlyAllowanceService::class)->active($customerId);
                if (!$sub || $cartSnapshot === null) $this->deny(['purchasing_limit']);
                $sub = \App\Models\CustomerMonthlySubscription::lockForUpdate()->findOrFail($sub->id);
                if ($amount > round((float)$sub->granted_allowance + (float)$sub->additional_allowance - (float)$sub->committed_allowance,3)) $this->deny(['purchasing_limit']);
                $sub->increment('committed_allowance',$amount);
                $record['monthly_subscription_id'] = $sub->id;
                $record['reserved_limit_amount'] = $amount;
            }
            if (Schema::hasColumn('customer_checkout_operations', 'cart_snapshot')) $record['cart_snapshot'] = $cartSnapshot === null ? null : json_encode($cartSnapshot);
            DB::table('customer_checkout_operations')->insert($record);
            if ($state['initial_order_exception_available']) {
                DB::table('users')->where('id', $customerId)->update(['first_checkout_operation_id' => $id]);
            }
            return DB::table('customer_checkout_operations')->where('id', $id)->first();
        }, 3);
    }

    public function reevaluateCustomer(int $customerId): void
    {
        if (!$this->enabled()) return;
        DB::transaction(function () use ($customerId) {
            $customer = User::lockForUpdate()->find($customerId);
            if (!$customer) return;
            $coverage = [];
            foreach (Order::where('customer_id', $customerId)->where('is_guest', 0)
                ->whereNotNull('customer_checkout_operation_id')->whereNull('customer_eligible_at')->lockForUpdate()->get() as $order) {
                $operationId = $order->customer_checkout_operation_id;
                $coverage[$operationId] ??= app(CustomerMonthlyAllowanceService::class)->canCoverInitialOperation($customerId, $operationId);
                $this->evaluateLocked($order, $customer, $coverage[$operationId]);
            }
        }, 3);
    }

    public function orderPayload(Order $order): array
    {
        if ($order->is_guest || !$order->customer_checkout_operation_id || !$this->enabled()) return ['eligible_at' => null, 'fulfillment_status' => null, 'pending_reasons' => [], 'message' => '', 'customer' => null, 'origin' => null, 'is_urgent_order' => false, 'stage' => null, 'next_action' => null];
        $customer = User::find($order->customer_id);
        $state = $customer ? $this->status($customer) : null;
        $reasons = array_values(array_diff(json_decode((string) $order->getRawOriginal('customer_pending_reasons'), true) ?: [], ['outstanding_invoice', 'account_activation']));
        if (!app(CustomerMonthlyAllowanceService::class)->enforcesCheckoutLimit()) {
            $reasons = array_values(array_diff($reasons, ['purchasing_limit']));
        }
        $statusLabel = ['pending'=>'قيد الانتظار','confirmed'=>'تم التأكيد','processing'=>'قيد التجهيز','out_for_delivery'=>'في الطريق للتسليم','delivered'=>'تم التسليم','returned'=>'تم الإرجاع','failed'=>'تعذر التسليم','canceled'=>'ملغي'][$order->order_status] ?? $order->order_status;
        $operation = DB::table('customer_checkout_operations')->where('id', $order->customer_checkout_operation_id)->first();
        $initial = $operation?->first_exception;
        if ($state && ($state['administratively_frozen'] || $order->is_pause || $order->commerce_flow_status === 'under_investigation')) {
            $reasons[] = 'administrative_freeze';
        }
        $paymentApproved = $this->paymentApproved($order);
        $groupApproved = !$initial || $this->operationPaymentApproved((int) $order->customer_id, (string) $order->customer_checkout_operation_id);
        if ($initial && !$groupApproved && !array_intersect($reasons, ['order_payment_rejected', 'initial_order_review_rejected'])) $reasons[] = 'order_payment_review';
        $reasons = array_values(array_unique($reasons));
        $next = $this->nextRequirement($reasons, $customer?->activation_status);
        if (!in_array($order->order_status, ['pending', 'confirmed', 'processing'], true)) {
            $next = ['stage' => $order->order_status, 'action' => null, 'message' => $statusLabel];
        }
        $canRequestPackage = $initial && $order->payment_status === 'paid'
            && (!$order->customer_initial_payment_review_status || $order->customer_initial_payment_review_status === 'approved')
            && !$order->customer_eligible_at && in_array('monthly_subscription', $reasons, true)
            && in_array($order->order_status, ['pending', 'confirmed', 'processing'], true)
            && $groupApproved && ($state['account_activated'] ?? false) && !($state['administratively_frozen'] ?? true)
            && $next['action'] === 'choose_package';
        $refund = Schema::hasTable('order_admin_purchase_refunds')
            ? \App\Models\OrderAdminPurchaseRefund::where('order_id', $order->id)
                ->where('customer_id', $order->customer_id)->where('reason', 'customer_canceled_waiting_for_package')->first() : null;
        $canCancelForPackage = !$refund && $order->payment_status === 'paid' && $order->order_status === 'pending'
            && !$order->customer_eligible_at && in_array('monthly_subscription', $reasons, true);
        return ['is_urgent_order' => (bool) $initial, 'can_request_package' => (bool) $canRequestPackage,
            'can_cancel_for_package' => $canCancelForPackage,
            'package_refund' => $refund ? ['status' => $refund->status, 'amount' => (float) $refund->amount,
                'requested_at' => $refund->created_at?->toIso8601String(), 'due_at' => in_array($refund->status, ['customer_requested', 'rejected'], true) ? null : $refund->due_at?->toIso8601String(),
                'rejection_reason' => $refund->status === 'rejected' ? $refund->admin_note : null,
                'completed_at' => $refund->completed_at?->toIso8601String()] : null,
            'origin' => json_decode($operation->origin_snapshot ?? 'null', true),
            'stage' => $next['stage'],
            'next_action' => (($paymentApproved && $groupApproved) || in_array($next['action'], ['resubmit_payment_proof', 'contact_support'], true)) ? $next['action'] : null,
            'package_request_sent' => $initial && Schema::hasColumn('notifications', 'customer_event_key')
                && DB::table('notifications')->where('customer_id', $order->customer_id)
                    ->where('customer_event_key', 'initial-order-'.$this->packageNoticeOrderId($order).'-requirements')->exists(),
            'eligible_at' => $order->customer_eligible_at, 'fulfillment_status' => $order->customer_fulfillment_status,
            'payment_review_status' => $order->payment_status === 'paid' ? ($order->customer_initial_payment_review_status ?: 'approved') : ($order->activation_status === 'offline_payment_rejected' ? 'rejected' : (in_array($order->payment_method,['cash_on_delivery','cash'],true) ? 'awaiting_collection' : 'pending')),
            'pending_reasons' => $reasons, 'message' => (!$order->customer_checkout_operation_id || !in_array($order->order_status,['pending','confirmed','processing'],true)) ? $statusLabel : $next['message'], 'customer' => $state];
    }

    /** Gate checkout-first registration and reserved first-order exceptions, preserving established journeys. */
    public function initialCheckoutGate(object $customer): array
    {
        if (!$this->enabled()) {
            return ['applies' => false, 'payment_approved' => true];
        }
        $operation = $customer->first_checkout_operation_id
            ? DB::table('customer_checkout_operations')->where('id', $customer->first_checkout_operation_id)->where('customer_id', $customer->id)->first()
            : null;
        if ($customer->onboarding_journey !== 'checkout_first' && !$operation?->first_exception) {
            return ['applies' => false, 'payment_approved' => true];
        }
        if (!$operation || !$operation->consumed_at) return ['applies' => true, 'payment_approved' => false];
        if (Order::where('customer_id', $customer->id)->where('customer_checkout_operation_id', $operation->id)->whereNotNull('customer_eligible_at')->exists()) {
            return ['applies' => false, 'payment_approved' => true];
        }
        $orders = Order::where('customer_id', $customer->id)->where('customer_checkout_operation_id', $operation->id)
            ->whereNotIn('order_status', ['canceled', 'failed', 'returned'])->get();
        return ['applies' => true, 'payment_approved' => $orders->isNotEmpty() && $orders->every(fn (Order $order) => $this->paymentApproved($order))];
    }

    public function assertActivationAvailable(object $customer): void
    {
        if (!$this->initialCheckoutGate($customer)['payment_approved']) $this->deny(['order_payment_review']);
    }

    public function assertPackagePurchaseAvailable(object $customer): void
    {
        $gate = $this->initialCheckoutGate($customer);
        if (!$gate['applies'] || $gate['payment_approved']) return;
        // A later prepaid order may have been approved even if the first one was canceled.
        $operations = Order::where('customer_id', $customer->id)->whereNotNull('customer_checkout_operation_id')
            ->whereNotIn('order_status', ['canceled', 'failed', 'returned'])->pluck('customer_checkout_operation_id')->unique();
        foreach ($operations as $operationId) {
            if ($this->operationPaymentApproved((int) $customer->id, (string) $operationId)) return;
        }
        $this->deny(['order_payment_review']);
    }

    private function operationPaymentApproved(int $customerId, string $operationId): bool
    {
        $orders = Order::where('customer_id', $customerId)->where('customer_checkout_operation_id', $operationId)
            ->whereNotIn('order_status', ['canceled', 'failed', 'returned'])->get();
        return $orders->isNotEmpty() && $orders->every(fn (Order $order) => $this->paymentApproved($order));
    }

    private function paymentApproved(Order $order): bool
    {
        return $order->payment_status === 'paid'
            && in_array($order->customer_initial_payment_review_status, [null, 'approved'], true);
    }

    public function nextRequirement(array $reasons, ?string $activationStatus = null): array
    {
        $steps = [
            'administrative_freeze' => ['administrative_hold', 'contact_support', 'الحساب أو الطلب موقوف إداريًا. تواصل مع الدعم.'],
            'order_payment_rejected' => ['payment_rejected', 'resubmit_payment_proof', 'إثبات الدفع مرفوض. أعد إرساله لنفس الطلب دون دفع جديد.'],
            'initial_order_review_rejected' => ['payment_review_rejected', 'contact_support', 'تعذرت الموافقة على مراجعة الطلب. الدفع المسجل محفوظ؛ تواصل مع الدعم.'],
            'order_payment_review' => ['payment_under_review', null, 'الدفع قيد مراجعة الإدارة. سنُحدّث حالة طلبك بعد التأكد من وصول المبلغ.'],
            'monthly_subscription' => ['waiting_for_package', 'choose_package', 'طلب الشراء معلق، برجاء اختيار باقة مناسبة لمتابعة عملية الشراء. قيمة المشتريات مدفوعة بالفعل.'],
            'purchasing_limit' => ['waiting_for_suitable_package', 'choose_package', 'حد الباقة لا يغطي الطلب. اختر باقة مناسبة أو زد الحد المتاح؛ لا تدفع قيمة المنتجات مرة أخرى.'],
        ];
        foreach ($steps as $reason => [$stage, $action, $message]) {
            if (in_array($reason, $reasons, true)) return compact('stage', 'action', 'message');
        }
        return ['stage' => 'ready_for_fulfillment', 'action' => null, 'message' => 'استوفى الطلب شروط التنفيذ، وبانتظار استكمال إجراءات التجهيز.'];
    }

    public function approveOrderPayment(int $orderId, string $reference): void
    {
        $customerId = (int) Order::findOrFail($orderId)->customer_id;
        DB::transaction(function () use ($orderId, $reference, $customerId) {
            User::lockForUpdate()->findOrFail($customerId);
            $order = Order::lockForUpdate()->findOrFail($orderId);
            if ($order->payment_status === 'paid') {
                if ($order->customer_initial_payment_review_status === 'pending') $this->reviewInitialConfirmedPayment($orderId, true, (int) auth('admin')->id());
                $this->reevaluateCustomer($customerId);
                $this->notifyAwaitingPackage($orderId); return;
            }
            if (in_array($order->order_status, ['canceled', 'failed', 'returned'], true)) $this->deny(['order_canceled']);
            $updates = ['payment_status' => 'paid', 'transaction_ref' => $reference];
            if ($order->activation_status === 'offline_payment_rejected') $updates['activation_status'] = null;
            $order->update($updates);
            if ($order->customer_initial_payment_review_status) DB::table('orders')->where('id', $orderId)->update([
                'customer_initial_payment_review_status' => 'approved', 'customer_initial_payment_reviewed_by' => auth('admin')->id(),
                'customer_initial_payment_reviewed_at' => now(),
            ]);
            app(PostPurchaseInvoiceService::class)->createForPaidOrderGroup([$orderId]);
            $this->reevaluateCustomer($customerId);
            $this->notifyAwaitingPackage($orderId);
        }, 3);
    }

    public function rejectOrderPayment(int $orderId, string $note): void
    {
        $customerId = (int) Order::findOrFail($orderId)->customer_id;
        DB::transaction(function () use ($customerId, $orderId, $note) {
            User::lockForUpdate()->findOrFail($customerId);
            $order = Order::lockForUpdate()->findOrFail($orderId);
            if ($order->payment_status === 'paid' || $order->activation_status === 'offline_payment_rejected') return;
            if (!$order->customer_checkout_operation_id || $order->payment_method !== 'offline_payment') $this->deny(['invalid_checkout_operation']);
            $order->update(['activation_status' => 'offline_payment_rejected',
                'order_note' => trim(($order->order_note ? $order->order_note."\n" : '').'Offline payment rejected: '.$note)]);
            $this->reevaluateCustomer($customerId);
        }, 3);
    }

    public function assertCanFulfill(Order $order): void
    {
        if (!$order->customer_checkout_operation_id) return;
        $this->reevaluateCustomer((int) $order->customer_id);
        $order->refresh();
        $customer = User::find($order->customer_id);
        $initial = DB::table('customer_checkout_operations')->where('id', $order->customer_checkout_operation_id)->value('first_exception');
        if ($initial && !$this->paymentApproved($order)) $this->deny(['order_payment_review']);
        if ($initial && !$this->operationPaymentApproved((int) $order->customer_id, (string) $order->customer_checkout_operation_id)) $this->deny(['order_payment_review']);
        if (!$order->customer_eligible_at || !$customer?->is_active || $customer?->account_deleted_at || $order->is_pause || $order->commerce_flow_status === 'under_investigation') {
            $this->deny($order->customer_eligible_at ? ['administrative_freeze'] : (json_decode((string) $order->getRawOriginal('customer_pending_reasons'), true) ?: ['order_payment_review']));
        }
    }

    /** Review an already settled initial payment; never debit, refund or overwrite its reference. */
    public function reviewInitialConfirmedPayment(int $orderId, bool $approve, int $adminId, ?string $note = null): void
    {
        $customerId = (int) Order::findOrFail($orderId)->customer_id;
        DB::transaction(function () use ($orderId, $customerId, $approve, $adminId, $note) {
            User::lockForUpdate()->findOrFail($customerId);
            $order = Order::lockForUpdate()->findOrFail($orderId);
            $initial = DB::table('customer_checkout_operations')->where('id', $order->customer_checkout_operation_id)->value('first_exception');
            if (!$initial || $order->payment_status !== 'paid') $this->deny(['invalid_checkout_operation']);
            if ($order->customer_initial_payment_review_status !== 'pending') return;
            if (!$approve && !trim((string) $note)) $this->deny(['review_note_required']);
            DB::table('orders')->where('id', $orderId)->update([
                'customer_initial_payment_review_status' => $approve ? 'approved' : 'rejected',
                'customer_initial_payment_reviewed_by' => $adminId, 'customer_initial_payment_reviewed_at' => now(),
                'customer_initial_payment_review_note' => $note, 'updated_at' => now(),
            ]);
            $this->reevaluateCustomer($customerId);
            if ($approve) $this->notifyAwaitingPackage($orderId);
            if (!$approve) app(CustomerPaymentNotificationService::class)->notify($customerId, 'initial-order-'.$orderId.'-review-rejected',
                'تعذرت الموافقة على طلبك #'.$orderId.'. '.$note.'. الدفع المسجل محفوظ؛ تواصل مع الدعم للمراجعة.');
        }, 3);
    }

    private function evaluateLocked(Order $order, User $customer, bool $initialAllowanceAvailable): void
    {
        if (in_array($order->order_status, ['canceled', 'failed', 'returned', 'delivered'], true)) return;
        $state = $this->status($customer);
        $operation = DB::table('customer_checkout_operations')->where('id', $order->customer_checkout_operation_id)->first();
        $reasons = [];
        $cashOnDelivery = $operation?->qualified_at && !$operation?->first_exception
            && in_array($order->payment_method, ['cash_on_delivery','cash'], true);
        if ($order->payment_status !== 'paid' && !$cashOnDelivery) $reasons[] = $order->activation_status === 'offline_payment_rejected' ? 'order_payment_rejected' : 'order_payment_review';
        if ($order->payment_status === 'paid' && $operation?->first_exception && $order->customer_initial_payment_review_status
            && $order->customer_initial_payment_review_status !== 'approved') $reasons[] = $order->customer_initial_payment_review_status === 'rejected' ? 'initial_order_review_rejected' : 'order_payment_review';
        if ($operation?->first_exception && !$this->operationPaymentApproved((int) $order->customer_id, (string) $order->customer_checkout_operation_id)
            && !array_intersect($reasons, ['order_payment_review', 'order_payment_rejected', 'initial_order_review_rejected'])) $reasons[] = 'order_payment_review';
        if ($state['administratively_frozen'] || $order->is_pause || $order->commerce_flow_status === 'under_investigation') $reasons[] = 'administrative_freeze';
        if (!$state['subscription']['active'] && !$operation?->qualified_at) $reasons[] = 'monthly_subscription';
        if (!$reasons && !$initialAllowanceAvailable) $reasons[] = 'purchasing_limit';
        if (!$reasons && app(CustomerMonthlyAllowanceService::class)->enabled()
            && !app(CustomerMonthlyAllowanceService::class)->reserveOrder($order)) $reasons[] = 'purchasing_limit';
        $updates = ['customer_pending_reasons' => json_encode($reasons), 'customer_fulfillment_status' => $reasons ? 'pending_requirements' : 'preparing'];
        if (!$reasons) $updates['customer_eligible_at'] = now();
        // Keep vendor assignment, access restrictions and fulfillment routing intact.
        $changed = DB::table('orders')->where('id', $order->id)->whereNull('customer_eligible_at')->update($updates);
        $before = json_decode((string) $order->getRawOriginal('customer_pending_reasons'), true) ?: [];
        if ($changed && !$reasons && array_intersect($before, ['monthly_subscription', 'purchasing_limit'])) {
            // The order was waiting for a package and now continues on its own: tell both sides.
            $orderId = (int) $order->id; $customerId = (int) $order->customer_id;
            DB::afterCommit(function () use ($orderId, $customerId, $customer) {
                $name = trim(($customer->f_name ?? '').' '.($customer->l_name ?? '')) ?: ('#'.$customerId);
                AdminNotificationInbox::recordVendorAlert('admin-order:'.$orderId.':ready-after-package', [
                    'sent_by' => 'system', 'sent_to' => 'admin', 'customer_id' => $customerId,
                    'title' => 'طلب جاهز بعد اشتراك العميل',
                    'description' => 'طلب #'.$orderId.' — اشترك العميل '.$name.' في باقة واستوفى الطلب شروطه. راجع الطلب واختر التاجر ثم أرسله للتنفيذ.',
                    'notification_count' => 1, 'status' => 1,
                ]);
                app(CustomerPaymentNotificationService::class)->notify($customerId, 'order-'.$orderId.'-package-activated',
                    'تم تفعيل باقتك، وطلبك #'.$orderId.' استوفى الشروط وانتقل للمراجعة والتنفيذ. سنبلغك بكل خطوة.');
            });
        }
    }

    /**
     * A first order paid by a gateway (or the verified purchase wallet) is already settled:
     * it is approved at once, the customer is told the order waits for a package, and the
     * administration is alerted that the customer paid without a package. Offline transfers
     * keep the administrative payment review.
     *
     * @param int[] $orderIds
     */
    public function afterFirstOrderPlaced(array $orderIds): void
    {
        if (!Schema::hasColumn('orders', 'customer_initial_payment_review_status')) return;
        $orders = Order::whereIn('id', $orderIds)->get();
        $settled = $orders->filter(fn (Order $order) => $order->payment_status === 'paid'
            && !in_array($order->payment_method, ['offline_payment', 'cash_on_delivery', 'cash'], true));
        if ($settled->isEmpty()) return;
        DB::table('orders')->whereIn('id', $settled->pluck('id'))->where('customer_initial_payment_review_status', 'pending')
            ->update(['customer_initial_payment_review_status' => 'approved', 'customer_initial_payment_reviewed_at' => now(),
                'customer_initial_payment_review_note' => 'تأكيد بوابة الدفع', 'updated_at' => now()]);
        $customerId = (int) $settled->first()->customer_id;
        $this->reevaluateCustomer($customerId);
        foreach ($settled as $order) $this->notifyAwaitingPackage((int) $order->id);
        $customer = User::find($customerId);
        if (!$customer || app(CustomerMonthlySubscriptionService::class)->status($customerId)['active']) return;
        $name = trim(($customer->f_name ?? '').' '.($customer->l_name ?? '')) ?: ($customer->name ?? ('#'.$customerId));
        foreach ($settled as $order) {
            AdminNotificationInbox::recordVendorAlert('admin-order:'.$order->id.':paid-without-package', [
                'sent_by' => 'system', 'sent_to' => 'admin', 'customer_id' => $customerId,
                'title' => 'العميل '.$name.' دفع وليس مشتركًا في باقة',
                'description' => 'طلب #'.$order->id.' — تم تأكيد الدفع ('.number_format((float) $order->order_amount, 2).' ج.م) من بوابة الدفع، والطلب معلق حتى يشترك العميل في باقة. أُرسلت له رسالة تلقائية بذلك.',
                'notification_count' => 1, 'status' => 1,
            ]);
        }
    }

    public function requestPackageForOrder(int $orderId): void
    {
        $customerId = (int) Order::findOrFail($orderId)->customer_id;
        DB::transaction(function () use ($orderId, $customerId) {
            User::lockForUpdate()->findOrFail($customerId);
            $this->reevaluateCustomer($customerId);
            $order = Order::lockForUpdate()->findOrFail($orderId);
            if (!$this->orderPayload($order)['can_request_package']) $this->deny(['package_request_unavailable']);
            $this->sendAwaitingPackageNotice($order);
        }, 3);
    }

    /**
     * After administration approves a first-order payment (checkout-first guest or a new
     * standard account) the customer is told automatically that the payment is accepted
     * and the order waits for a package. The event key matches the manual admin action,
     * so the customer receives it once.
     */
    private function notifyAwaitingPackage(int $orderId): void
    {
        $order = Order::find($orderId);
        if (!$order || $order->is_guest || !$order->customer_checkout_operation_id) return;
        if (!$this->orderPayload($order)['can_request_package']) return;
        $this->sendAwaitingPackageNotice($order);
    }

    private function packageNoticeOrderId(Order $order): int
    {
        return (int) Order::where('customer_id', $order->customer_id)
            ->where('customer_checkout_operation_id', $order->customer_checkout_operation_id)->min('id');
    }

    private function sendAwaitingPackageNotice(Order $order): void
    {
        $orderId = $this->packageNoticeOrderId($order);
        app(CustomerPaymentNotificationService::class)->notify((int) $order->customer_id, 'initial-order-'.$orderId.'-requirements',
            'تم قبول عملية الدفع لطلبك #'.$orderId.'، لكن الطلب معلق لحين الاشتراك في باقة.',
            'customer_package');
    }

    public function message(array $reasons): string
    {
        $labels = ['administrative_freeze' => 'الحساب أو الطلب موقوف إداريًا. تواصل مع الدعم',
            'account_activation' => 'تفعيل الحساب', 'monthly_subscription' => 'دفع الاشتراك الشهري',
            'order_payment_rejected' => 'إعادة تقديم إثبات الدفع بعد رفضه', 'order_payment_review' => 'الدفع قيد التحقق', 'first_order_prepayment' => 'يلزم دفع قيمة الطلب الأول بالكامل',
            'invalid_checkout_operation' => 'تعذر العثور على عملية الشراء', 'order_canceled' => 'الطلب ملغي',
            'outstanding_invoice' => 'سداد الفاتورة المستحقة', 'pending_checkout_changed' => 'إتمام عملية الدفع المحفوظة قبل تغيير السلة. تواصل مع الدعم عند الحاجة'];
        $labels['purchasing_limit'] = 'زيادة الحد الائتماني أو اختيار باقة تغطي الطلب';
        $labels['initial_order_review_rejected'] = 'مراجعة الطلب الأول مع الدعم؛ الدفع المسجل محفوظ';
        $labels['review_note_required'] = 'سبب الرفض مطلوب';
        $labels['package_request_unavailable'] = 'اعتماد الدفع أولًا أو مراجعة متطلبات الطلب الحالية';
        if (!$reasons) return 'قيد التجهيز';
        if ($reasons === ['order_payment_review']) return $labels['order_payment_review'];
        return 'الطلب بانتظار '.implode(' و', array_map(fn ($reason) => $labels[$reason] ?? $reason, $reasons));
    }

    private function deny(array $reasons): never
    {
        throw ValidationException::withMessages(['customer_eligibility' => $this->message($reasons)]);
    }
}

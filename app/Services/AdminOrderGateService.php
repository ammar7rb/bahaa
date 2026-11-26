<?php

namespace App\Services;

use App\Events\OrderStatusEvent;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderAdminGateDecision;
use App\Models\OrderAdminPurchaseRefund;
use App\Models\OrderInsurance;
use App\Models\OrderRiskInvestigation;
use App\Models\OrderRiskInvestigationMessage;
use App\Models\SellerOrderInsurance;
use App\Models\SupportTicket;
use App\Support\Commerce\OrderCommerceState;
use App\Utils\OrderManager;
use DomainException;
use Illuminate\Support\Facades\DB;

class AdminOrderGateService
{
    public function __construct(
        private readonly OrderShippingDecisionService $shipping,
        private readonly InsuranceBalanceGovernanceService $governance,
        private readonly CustomerPostPurchaseInsuranceService $customerInsuranceFlow,
        private readonly CustomerPurchaseWalletPolicyService $purchaseWallet,
    ) {}

    /** @return array<string, mixed> */
    public function sellerInsuranceSuggestion(Order $order): array
    {
        if ($order->seller_is !== 'seller' || ! $order->seller) {
            return ['applicable' => false, 'amount' => 0, 'reason' => 'order_has_no_external_seller'];
        }
        return ['applicable' => false, 'amount' => 0, 'reason' => 'vendor_security_deposits_retired'];
    }

    /** A single locked transaction owns procurement, shipping, due dates and release. */
    public function approveAndRelease(Order $order, array $data, int $adminId): OrderAdminGateDecision
    {
        return DB::transaction(fn () => $this->approveReview($order, $data, $adminId));
    }

    private function approveReview(Order $order, array $data, int $adminId, array $splitAmounts = []): OrderAdminGateDecision
    {
        $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
        // A retry (including one waiting on the row lock) must not reassign or notify twice.
        if ($locked->admin_order_review_status === 'approved') {
            $receipt = $locked->adminGateDecisions()->where('action', 'released_to_seller')->first();
            if ($receipt) return $receipt;
        }
        if ($locked->admin_order_review_status === 'reassigned') {
            $receipt = $locked->adminGateDecisions()->where('action', 'released_after_reassignment')->first();
            if ($receipt) return $receipt;
        }
        $this->assertGateReadyForAssignment($locked);
        $this->assertOrderPaymentAccepted($locked);
        if (!hash_equals($this->reviewVersion($locked), (string) ($data['review_version'] ?? ''))) {
            throw new DomainException('تغيرت بيانات الطلب أثناء المراجعة. حدّث الصفحة وراجع القيم قبل الاعتماد.');
        }
        $entitlement = (float) $data['shipping_seller_entitlement'];
        if ($entitlement < 0 || $entitlement > (float) $locked->shipping_cost) {
            throw new DomainException('راجع مبلغ الشحن المخصص للتاجر.');
        }
        $choices = app(OrderItemReassignmentService::class)->savedChoices($locked);
        if ($choices->isNotEmpty()) {
            return $this->approveWithSavedChoices($locked, $data, $choices, $entitlement, $adminId);
        }
        $pricingSummary = app(OrderVendorPricingService::class)->summary($locked, null, true);
        $data['vendor_order_amount'] = $this->vendorAmountForReview($data, (float) $pricingSummary['merchandise_sale'], (float) $pricingSummary['procurement_amount']);
        app(OrderWorkItemService::class)->recordAdminReview($locked, $data['items'], $entitlement, $data['vendor_order_amount'], $adminId, $splitAmounts);
        // This review always assigns fulfillment to the vendor. The single entered
        // vendor shipping amount is also its cost in the existing accounting fields.
        $data['shipping_mode'] = 'seller_shipping';
        $data['shipping_seller_cost'] = $entitlement;
        unset($data['shipping_method_id'], $data['shipping_service_name'], $data['shipping_tracking_number']);
        $before = $locked->only(['seller_shipping_allocation', 'platform_shipping_margin', 'shipping_settlement_due_at', 'sales_settlement_due_at']);
        $assignment = $this->saveAssignment($locked, $data, $adminId);
        $pricing = app(OrderVendorPricingService::class)->approve($locked->fresh(), $adminId, isset($data['vendor_order_amount']) ? (float) $data['vendor_order_amount'] : null);
        if ($splitAmounts || (\Illuminate\Support\Facades\Schema::hasTable('order_reassignment_transfers')
            && DB::table('order_reassignment_transfers')->where('target_order_id', $locked->id)->exists())) {
            $transaction = \App\Models\OrderTransaction::query()->where('order_id', $locked->id)->lockForUpdate()->first();
            if ($transaction) {
                $transactionBefore = $transaction->only(['seller_amount', 'admin_commission', 'delivery_charge']);
                $transaction->seller_amount = (float) $pricing->procurement_amount;
                $transaction->admin_commission = max(0, (float) $pricing->merchandise_sale - (float) $pricing->procurement_amount);
                $transaction->delivery_charge = $entitlement;
                $transaction->save();
                app(OrderFinancialAuditService::class)->record($locked->fresh(), 'reassigned_vendor_entitlement_approved',
                    'order_transactions', $transaction->id, ['procurement_amount' => $pricing->procurement_amount,
                        'shipping_entitlement' => $entitlement, 'financial_before'=>$transactionBefore,
                        'financial_after'=>$transaction->only(array_keys($transactionBefore))], $adminId);
            }
        }
        $locked->refresh()->forceFill([
            'seller_shipping_allocation' => $entitlement,
            'platform_shipping_margin' => max(0, (float) $locked->shipping_cost - $entitlement),
        ])->save();
        app(ShippingPromiseService::class)->updateSettlementDueDate(
            $locked, \Carbon\Carbon::parse($data['shipping_settlement_due_at']),
            'اعتماد بيانات المراجعة وإرسال الطلب إلى التاجر', $adminId
        );
        // Applied after the shipping date, which would otherwise overwrite it.
        if (!empty($data['sales_settlement_due_at'])) {
            $sales = \Carbon\Carbon::parse($data['sales_settlement_due_at']);
            $locked->forceFill(['sales_settlement_due_at' => $sales,
                'shipping_due_separated' => !$sales->isSameDay(\Carbon\Carbon::parse($data['shipping_settlement_due_at']))])->save();
        }
        app(OrderFinancialAuditService::class)->record($locked->fresh(), 'shipping_assigned', 'order_shipping_decisions', $assignment->shipping_decision_id,
            ['financial_before'=>$before, 'financial_after'=>$locked->fresh()->only(array_keys($before))], $adminId);
        $assignment->update(['snapshot' => array_merge($assignment->snapshot ?? [], [
            'unified_review' => ['before' => $before, 'after' => $locked->only(array_keys($before)),
                'pricing_approval_id' => $pricing->id],
        ])]);
        return $this->releaseToSeller($locked, 'اعتماد وإرسال إلى التاجر', $adminId, $data);
    }

    private function approveWithSavedChoices(Order $order, array $data, \Illuminate\Support\Collection $choices,
        float $entitlement, int $adminId): OrderAdminGateDecision
    {
        $items = collect($data['items']);
        $amounts = $items->map(function ($item) {
            $value = $item['approved_line_procurement'] ?? null;
            if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0 || (float) $value > 999999999999) {
                throw new DomainException('حدد مستحق المنتجات لكل بند والتاجر الذي سينفذه.');
            }
            return (float) $value;
        });

        if (\App\Models\OrderVendorPricing::where('order_id', $order->id)->exists()) {
            throw new DomainException('تم اعتماد توزيع سابق لهذا الطلب؛ يلزم إجراء تعديل مالي مستقل قبل تغيير التاجر.');
        }
        $original = app(OrderVendorPricingService::class)->summary($order, null, true);
        app(OrderWorkItemService::class)->recordAdminReview($order, $data['items'], $entitlement, (float) $original['procurement_amount'], $adminId);
        $reassignment = app(OrderItemReassignmentService::class);
        $targets = $choices->map(fn ($choice) => $reassignment->applySavedChoice($order, $choice, $adminId));
        $sourceHasLines = $order->details()->exists();
        $parts = $targets->values();
        if ($sourceHasLines) $parts->push($order);

        $decisions = $parts->map(function (Order $part) use ($data, $items, $amounts, $adminId) {
            $part->refresh();
            $lines = collect(app(OrderVendorPricingService::class)->summary($part, null, true)['lines'])->keyBy('line_id');
            $partItems = $items->only($lines->keys()->all())->map(function ($item, $id) use ($lines) {
                $item['vendor_unit_price'] = $lines[$id]['vendor_unit_price'];
                return $item;
            });
            $eligibility = app(VendorFulfillmentEligibilityService::class);
            $advertised = collect();
            if (config('vendor_order_eligibility.enabled', false) && $eligibility->available()) {
                DB::table('sellers')->where('id', $part->seller_id)->lockForUpdate()->first();
                $advertised = $lines->filter(fn ($line) => $eligibility->slotFor((int) $part->seller_id, (int) $line['product_id']));
            }
            $partAmounts = $amounts->only($partItems->keys()->all());

            return $this->approveReview($part, array_replace($data, [
                'review_version' => $this->reviewVersion($part), 'items' => $partItems->all(),
                'vendor_pricing_mode' => 'amount', 'vendor_order_amount' => $partAmounts->sum(),
                'shipping_seller_entitlement' => $partItems->sum('shipping_vendor_cost'),
                'accessible_procurement_amount' => $partAmounts->only($advertised->keys()->all())->sum(),
                'accessible_shipping_amount' => $partItems->only($advertised->keys()->all())->sum('shipping_vendor_cost'),
            ]), $adminId, $partAmounts->all());
        });
        if ($sourceHasLines) return $decisions->last();

        return $order->adminGateDecisions()->create([
            'admin_id' => $adminId, 'action' => 'released_after_reassignment',
            'status_before' => OrderCommerceState::PENDING_ADMIN_REVIEW,
            'status_after' => $order->commerce_flow_status, 'note' => 'اعتماد وإرسال إلى التجار المختارين',
            'snapshot' => ['target_order_ids' => $parts->pluck('id')->all(),
                'release_decision_ids' => $decisions->pluck('id')->all()],
        ]);
    }

    public function vendorAmountFromCommission(float $sale, float $percent): float
    {
        if (!is_finite($sale) || $sale < 0 || !is_finite($percent) || $percent < 0 || $percent > 100) {
            throw new DomainException('قيمة المنتجات أو نسبة الشركة غير صحيحة.');
        }
        return round($sale * (1 - $percent / 100), 8);
    }

    public function vendorAmountForReview(array $data, float $sale, float $original): float
    {
        $mode = $data['vendor_pricing_mode'] ?? (isset($data['company_commission_percent']) ? 'percent' : 'amount');
        if ($mode === 'percent') {
            if (!isset($data['company_commission_percent'])) throw new DomainException('حدد نسبة الشركة قبل الإرسال.');
            return $this->vendorAmountFromCommission($sale, (float)$data['company_commission_percent']);
        }
        $value = $data['vendor_order_amount'] ?? (isset($data['vendor_pricing_mode']) ? null : $original);
        if ($mode !== 'amount' || !is_numeric($value) || !is_finite((float)$value) || (float)$value < 0 || (float)$value > 999999999999) throw new DomainException('حدد مستحق منتجات التاجر قبل الإرسال.');
        return round((float)$value, 8);
    }

    public function reviewVersion(Order $order): string
    {
        return hash('sha256', json_encode([
            $order->commerce_flow_status, $order->customer_initial_payment_review_status,
            $order->payment_status, $order->order_amount, $order->shipping_cost,
            $order->shipping_seller_cost, $order->shipping_seller_entitlement,
            $order->shipping_settlement_due_at, $order->expected_delivery_date,
            $order->only(['shipping_fulfillment_mode', 'shipping_method_id', 'delivery_service_name', 'third_party_delivery_tracking_id', 'seller_shipping_allocation', 'sales_settlement_due_at']),
            app(OrderVendorPricingService::class)->summary($order, null, true),
            app(OrderItemReassignmentService::class)->savedChoices($order)->pluck('id')->all(),
        ], JSON_THROW_ON_ERROR));
    }

    public function saveAssignment(Order $order, array $data, ?int $adminId): OrderAdminGateDecision
    {
        return DB::transaction(function () use ($order, $data, $adminId): OrderAdminGateDecision {
            $locked = Order::query()->with(['insurance', 'seller', 'sellerOrderInsurance'])->lockForUpdate()->findOrFail($order->id);
            $this->assertGateReadyForAssignment($locked);
            $this->assertOrderPaymentAccepted($locked);
            $before = $locked->commerce_flow_status;
            $locked->forceFill([
                'commerce_flow_status' => OrderCommerceState::ADMIN_ASSIGNMENT_IN_PROGRESS,
                'commerce_flow_status_updated_at' => now(),
                'admin_order_review_status' => 'assignment_in_progress',
                'operational_blocked_by' => 'admin_review',
                'operational_block_reason' => 'admin_is_assigning_shipping',
            ])->save();

            // Historical deposit records are retained for settlement, never
            // created, waived, charged or modified by a shipping decision.
            $shipping = $this->shipping->assign($locked, [
                'mode' => $data['shipping_mode'],
                'shipping_method_id' => $data['shipping_method_id'] ?? null,
                'customer_cost' => $data['shipping_customer_cost'] ?? $locked->shipping_cost,
                'seller_cost' => $data['shipping_seller_cost'] ?? null,
                'seller_entitlement' => $data['shipping_seller_entitlement'] ?? ($data['shipping_mode'] === 'seller_shipping' ? ($data['shipping_seller_cost'] ?? null) : null),
                'service_name' => $data['shipping_service_name'] ?? null,
                'tracking_number' => $data['shipping_tracking_number'] ?? null,
                'expected_delivery_date' => $data['shipping_expected_delivery_date'] ?? null,
                'instructions' => $data['shipping_instructions'] ?? null,
                'note' => 'قرار الشحن بواسطة الإدارة',
            ], $adminId);

            return OrderAdminGateDecision::query()->create([
                'order_id' => $locked->id, 'admin_id' => $adminId, 'action' => 'assignment_saved',
                'status_before' => $before, 'status_after' => OrderCommerceState::ADMIN_ASSIGNMENT_IN_PROGRESS,
                'shipping_decision_id' => $shipping->id,
                'note' => 'قرار الشحن بواسطة الإدارة',
                'snapshot' => $this->decisionSnapshot($locked->fresh(), $locked->sellerOrderInsurance, $shipping),
            ]);
        });
    }

    public function releaseToSeller(Order $order, string $note, ?int $adminId, array $allocation = []): OrderAdminGateDecision
    {
        return DB::transaction(function () use ($order, $note, $adminId, $allocation): OrderAdminGateDecision {
            $locked = Order::query()->with(['insurance', 'sellerOrderInsurance'])->lockForUpdate()->findOrFail($order->id);
            if ($locked->admin_order_review_status === 'approved') {
                $receipt = $locked->adminGateDecisions()->where('action', 'released_to_seller')->first();
                if ($receipt) return $receipt;
            }
            if (app(OrderItemReassignmentService::class)->savedChoices($locked)->isNotEmpty()) {
                throw new DomainException('تم حفظ اختيار تاجر بديل. راجع توزيع المستحقات للتاجر المختار قبل إرسال الطلب.');
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('order_details', 'vendor_unit_price_snapshot')
                && $locked->details()->whereNotNull('vendor_unit_price_snapshot')->exists()
                && !\App\Models\OrderVendorPricing::where('order_id', $locked->id)->exists()) {
                throw new \DomainException('اعتمد سعر التاجر قبل إرسال الطلب.');
            }
            $approval = \Illuminate\Support\Facades\Schema::hasTable('order_vendor_pricings')
                ? \App\Models\OrderVendorPricing::where('order_id', $locked->id)->first() : null;
            if ($approval && array_diff_key((array) $approval->snapshot, ['company_commission_rate' => true]) != app(OrderVendorPricingService::class)->summary($locked, (float) $approval->procurement_amount)) {
                throw new \DomainException('تغيرت بيانات الطلب بعد اعتماد التوريد؛ يلزم إجراء تعديل مالي مستقل قبل الإرسال.');
            }
            $this->assertGateReadyForAssignment($locked);
            $this->assertOrderPaymentAccepted($locked);
            if ($locked->commerce_flow_status !== OrderCommerceState::ADMIN_ASSIGNMENT_IN_PROGRESS) {
                throw new DomainException('admin_order_assignment_must_be_completed_first');
            }
            $shipping = $locked->shippingDecisions()->latest('id')->first();
            if (($locked->shipping_assignment_status ?? 'pending') !== 'assigned' || ! $shipping) {
                throw new DomainException('shipping_decision_is_required_before_seller_release');
            }
            app(CustomerPurchaseEligibilityService::class)->assertCanFulfill($locked);
            app(SellerOrderSubscriptionEligibilityService::class)->assertCanRelease($locked);
            app(VendorFulfillmentEligibilityService::class)->forward($locked, $allocation);

            $before = $locked->commerce_flow_status;
            $locked->forceFill([
                'commerce_flow_status' => OrderCommerceState::RELEASED_TO_SELLER,
                'commerce_flow_status_updated_at' => now(), 'checked' => 0,
                'order_status' => 'confirmed',
                'admin_order_review_status' => 'approved', 'admin_order_reviewed_by' => $adminId,
                'admin_order_reviewed_at' => now(), 'admin_order_review_note' => $note,
                'operational_blocked_by' => null, 'operational_block_reason' => null,
            ])->save();
            if ($locked->commerce_flow_version === PostPurchaseInvoiceService::CONTRACT_VERSION) {
                $locked->forceFill([
                    'post_purchase_status' => PostPurchaseInvoiceService::ORDER_STATUS_RELEASED,
                    'order_status' => 'confirmed',
                ])->save();
            }
            // Admin release is the receipt event. Opening the app or accepting
            // shipping later is not required to preserve this existing order.
            if (app(VendorFulfillmentEligibilityService::class)->hasRestrictions($locked)) {
                $locked->forceFill(['seller_shipping_response_status' => 'restricted', 'seller_shipping_response_due_at' => null])->save();
            } else {
                app(SellerShippingResponseService::class)->startResponseWindow($locked->fresh());
            }
            $decision = OrderAdminGateDecision::query()->create([
                'order_id' => $locked->id, 'admin_id' => $adminId, 'action' => 'released_to_seller',
                'status_before' => $before, 'status_after' => OrderCommerceState::RELEASED_TO_SELLER,
                'shipping_decision_id' => $shipping->id, 'note' => $note,
                'snapshot' => array_merge($this->decisionSnapshot($locked->fresh(), $locked->sellerOrderInsurance, $shipping), [
                    'seller_received_id' => (int) $locked->seller_id,
                    'seller_received_at' => now()->toIso8601String(),
                    'subscription_eligibility' => app(SellerOrderSubscriptionEligibilityService::class)->reason($locked),
                ]),
            ]);
            DB::afterCommit(fn () => event(new OrderStatusEvent(key: 'admin_order_released_to_seller', type: 'seller', order: $locked->fresh())));
            Notification::query()->firstOrCreate([
                'sent_to' => 'seller', 'seller_id' => $locked->seller_id,
                'title' => translate('new_approved_order'),
                'description' => translate('order_released_to_seller_notification').' #'.$locked->id,
            ], ['sent_by' => 'admin', 'notification_count' => 1, 'status' => 1]);
            return $decision;
        });
    }

    public function openInvestigation(Order $order, array $data, ?int $adminId): OrderRiskInvestigation
    {
        return DB::transaction(function () use ($order, $data, $adminId): OrderRiskInvestigation {
            $locked = Order::query()->with(['insurance', 'sellerOrderInsurance'])->lockForUpdate()->findOrFail($order->id);
            if ($existing = OrderRiskInvestigation::query()->where('order_id', $locked->id)->where('status', OrderRiskInvestigation::STATUS_OPEN)->first()) {
                return $existing;
            }
            $previous = $locked->commerce_flow_status;
            $investigation = OrderRiskInvestigation::query()->create([
                'order_id' => $locked->id, 'opened_by_admin_id' => $adminId, 'status' => OrderRiskInvestigation::STATUS_OPEN,
                'risk_level' => $data['risk_level'], 'reason' => $data['reason'], 'evidence' => $data['evidence'] ?? null,
                'customer_insurance_frozen' => (bool) $locked->insurance,
                'seller_insurance_frozen' => (bool) $locked->sellerOrderInsurance,
                'previous_flow_status' => $previous, 'opened_at' => now(),
            ]);
            $locked->forceFill([
                'commerce_flow_status' => OrderCommerceState::UNDER_INVESTIGATION,
                'commerce_flow_status_updated_at' => now(), 'admin_order_review_status' => 'under_investigation',
                'operational_blocked_by' => 'admin_investigation', 'operational_block_reason' => $data['reason'],
            ])->save();
            OrderAdminGateDecision::query()->create([
                'order_id' => $locked->id, 'admin_id' => $adminId, 'action' => 'investigation_opened',
                'status_before' => $previous, 'status_after' => OrderCommerceState::UNDER_INVESTIGATION,
                'note' => $data['reason'], 'snapshot' => ['risk_level' => $data['risk_level'], 'investigation_id' => $investigation->id],
            ]);
            return $investigation;
        });
    }

    public function sendInvestigationMessage(OrderRiskInvestigation $investigation, string $recipientType, string $message, ?int $adminId): OrderRiskInvestigationMessage
    {
        if (! in_array($recipientType, ['customer', 'seller'], true) || $investigation->status !== OrderRiskInvestigation::STATUS_OPEN) {
            throw new DomainException('invalid_order_investigation_message');
        }
        $order = $investigation->order;
        $recipientId = $recipientType === 'customer' ? (int) $order->customer_id : (int) $order->seller_id;
        $ticketId = null;
        if ($recipientType === 'customer') {
            $existingTicketId = $investigation->messages()->where('recipient_type', 'customer')->whereNotNull('support_ticket_id')->value('support_ticket_id');
            $ticket = $existingTicketId ? SupportTicket::query()->find($existingTicketId) : null;
            if (! $ticket) {
                $ticket = SupportTicket::query()->create([
                    'customer_id' => $recipientId, 'subject' => translate('order_investigation') . ' #' . $order->id,
                    'type' => 'complaint', 'purpose' => 'order_investigation', 'priority' => 'high',
                    'description' => $message, 'status' => 'open', 'review_status' => 'pending',
                ]);
            } else {
                $ticket->update(['reply' => trim(($ticket->reply ? $ticket->reply . "\n\n" : '') . $message)]);
            }
            $ticketId = $ticket->id;
        } else {
            Notification::query()->create([
                'sent_by' => 'admin', 'sent_to' => 'seller', 'seller_id' => $recipientId,
                'title' => translate('order_investigation'), 'description' => $message,
                'notification_count' => 1, 'status' => 1,
            ]);
        }

        return OrderRiskInvestigationMessage::query()->create([
            'investigation_id' => $investigation->id, 'admin_id' => $adminId,
            'recipient_type' => $recipientType, 'recipient_id' => $recipientId,
            'message' => $message, 'support_ticket_id' => $ticketId,
        ]);
    }

    public function resolveInvestigation(OrderRiskInvestigation $investigation, string $action, string $note, ?int $adminId): OrderRiskInvestigation
    {
        if (in_array($action, ['confiscate_seller_and_resume', 'confiscate_both_and_refund'], true)) throw new DomainException('seller_insurance_retired');
        $allowed = ['resume', 'cancel_and_refund', 'confiscate_customer_and_refund', 'confiscate_seller_and_resume', 'confiscate_both_and_refund'];
        if (! in_array($action, $allowed, true) || trim($note) === '') throw new DomainException('invalid_order_investigation_resolution');

        return DB::transaction(function () use ($investigation, $action, $note, $adminId): OrderRiskInvestigation {
            $order = Order::query()->lockForUpdate()->findOrFail($investigation->order_id);
            $locked = OrderRiskInvestigation::query()->where('order_id', $order->id)->lockForUpdate()->findOrFail($investigation->id);
            if ($locked->status !== OrderRiskInvestigation::STATUS_OPEN) return $locked;

            $refund = in_array($action, ['cancel_and_refund', 'confiscate_customer_and_refund', 'confiscate_both_and_refund'], true);
            if ($refund) app(OrderRefundBoundary::class)->assertAccountRefundAllowed($order);

            if (in_array($action, ['confiscate_customer_and_refund', 'confiscate_both_and_refund'], true)) {
                $customerInsurance = $order->insurance;
                if (! $customerInsurance) throw new DomainException('customer_order_insurance_not_found');
                $remaining = round((float) $customerInsurance->amount - (float) $customerInsurance->confiscated_amount, 2);
                if ($remaining > 0) $this->governance->confiscateCustomerInsurance($customerInsurance, $remaining, 'investigation-'.$locked->id.'-customer-confiscation', $note, $adminId, ['investigation_id' => $locked->id]);
            }
            if (in_array($action, ['confiscate_seller_and_resume', 'confiscate_both_and_refund'], true)) {
                $sellerInsurance = $order->sellerOrderInsurance;
                if (! $sellerInsurance) throw new DomainException('seller_order_insurance_not_found');
                $remaining = round((float) $sellerInsurance->amount - (float) $sellerInsurance->confiscated_amount, 2);
                if ($remaining > 0) $this->governance->confiscateSellerInsurance($sellerInsurance, $remaining, 'investigation-'.$locked->id.'-seller-confiscation', $note, $adminId, ['investigation_id' => $locked->id]);
            }

            if ($refund) {
                $this->schedulePurchaseRefund($order, $note, $adminId);
            } else {
                $restore = $locked->previous_flow_status ?: OrderCommerceState::PENDING_ADMIN_REVIEW;
                $order->forceFill([
                    'commerce_flow_status' => $restore, 'commerce_flow_status_updated_at' => now(),
                    'admin_order_review_status' => $restore === OrderCommerceState::PENDING_ADMIN_REVIEW ? 'pending' : 'assignment_in_progress',
                    'operational_blocked_by' => in_array($restore, [OrderCommerceState::PENDING_ADMIN_REVIEW, OrderCommerceState::ADMIN_ASSIGNMENT_IN_PROGRESS], true) ? 'admin_review' : null,
                    'operational_block_reason' => 'investigation_resolved',
                ])->save();
            }

            $locked->forceFill([
                'status' => OrderRiskInvestigation::STATUS_RESOLVED, 'resolved_by_admin_id' => $adminId,
                'resolution_action' => $action, 'resolution_note' => $note, 'resolved_at' => now(),
                'customer_insurance_frozen' => false, 'seller_insurance_frozen' => false,
            ])->save();
            OrderAdminGateDecision::query()->create([
                'order_id' => $order->id, 'admin_id' => $adminId, 'action' => 'investigation_resolved',
                'status_before' => OrderCommerceState::UNDER_INVESTIGATION, 'status_after' => $order->fresh()->commerce_flow_status,
                'note' => $note, 'snapshot' => ['investigation_id' => $locked->id, 'resolution_action' => $action],
            ]);
            return $locked->fresh();
        }, 3);
    }

    public function releaseDueUninsuredRefunds(int $limit = 100): int
    {
        $count = 0;
        OrderAdminPurchaseRefund::query()->where('status', 'scheduled')->where('due_at', '<=', now())->orderBy('id')->limit($limit)->get()
            ->each(function (OrderAdminPurchaseRefund $refund) use (&$count): void {
                $count += $this->releaseScheduledRefund($refund) ? 1 : 0;
            });
        return $count;
    }

    /** Credits one scheduled refund to the customer's purchase wallet; false when it is no longer releasable. */
    public function releaseScheduledRefund(OrderAdminPurchaseRefund $refund): bool
    {
                return DB::transaction(function () use ($refund): bool {
                    $order = Order::query()->lockForUpdate()->find($refund->order_id);
                    $locked = OrderAdminPurchaseRefund::query()->lockForUpdate()->find($refund->id);
                    if (!$order || !$locked || $locked->status !== 'scheduled' || (int)$locked->customer_id !== (int)$order->customer_id
                        || app(OrderRefundBoundary::class)->accountRefundBlockReason($order) !== null) return false;
                    $reference = 'admin-investigation-refund-order-'.$locked->order_id;
                    $customer = \App\Models\User::query()->lockForUpdate()->findOrFail($locked->customer_id);
                    $walletBefore = (float) $customer->wallet_balance;
                    $this->purchaseWallet->creditPurchaseRefund($locked->customer_id, $locked->amount, $reference);
                    $locked->update(['status' => 'completed', 'completed_at' => now(), 'reference' => $reference]);
                    Order::query()->whereKey($locked->order_id)->update(['commerce_flow_status' => OrderCommerceState::CANCELLED, 'commerce_flow_status_updated_at' => now(), 'operational_blocked_by' => null, 'operational_block_reason' => 'purchase_refund_completed']);
                    app(OrderFinancialAuditService::class)->record($order->fresh(),
                        'investigation_refund_completed', 'order_admin_purchase_refunds', (int)$locked->id,
                        ['financial_before'=>['refund_status'=>'scheduled','customer_wallet'=>$walletBefore],
                            'financial_after'=>['refund_status'=>'completed','customer_wallet'=>(float)$customer->fresh()->wallet_balance],
                            'amount'=>(float)$locked->amount,'reference'=>$reference]);
                    DB::afterCommit(fn () => app(CustomerCommunicationService::class)->recordRefund(
                        (int) $locked->customer_id, (int) $locked->order_id, 'investigation-'.$locked->id,
                        (float) $locked->amount, 'purchase_wallet'
                    ));
                    return true;
                }, 3);
    }

    private function assertGateReadyForAssignment(Order $order): void
    {
        if ($order->seller_is !== 'seller' || ! $order->seller) throw new DomainException('admin_order_gate_requires_seller_order');
        $retiredPaymentGate = $order->payment_status === 'paid' && in_array($order->commerce_flow_status, [OrderCommerceState::CUSTOMER_INSURANCE_PENDING, OrderCommerceState::CUSTOMER_INSURANCE_UNDER_REVIEW], true);
        if (!$retiredPaymentGate && ! in_array($order->commerce_flow_status, [OrderCommerceState::PENDING_ADMIN_REVIEW, OrderCommerceState::ADMIN_ASSIGNMENT_IN_PROGRESS], true)) throw new DomainException('order_is_not_waiting_for_admin_review');
        // Assignment and release both require the customer payment to be confirmed.
        if ($order->riskInvestigations()->where('status', OrderRiskInvestigation::STATUS_OPEN)->exists()) throw new DomainException('order_is_frozen_for_admin_investigation');
    }

    private function assertOrderPaymentAccepted(Order $order): void
    {
        if (app(OrderPaymentSummaryService::class)->forOrder($order)['incomplete']) throw new DomainException('purchase_payment_must_be_paid_before_admin_review');
        // Retired second invoices and deposits do not gate fulfillment.
    }

    private function schedulePurchaseRefund(Order $order, string $reason, ?int $adminId): void
    {
        if ($order->insurance) {
            $this->customerInsuranceFlow->schedulePurchaseRefundForInvestigation($order->insurance, $reason);
            return;
        }
        if ($order->order_status !== 'canceled') OrderManager::getStockUpdateOnOrderStatusChange($order, 'canceled');
        $days = max(0, min(365, (int) (\App\Models\BusinessSetting::query()->where('type', 'customer_purchase_refund_delay_days')->value('value') ?? config('order_commerce.customer_insurance.purchase_refund_delay_days', 7))));
        $refund = OrderAdminPurchaseRefund::query()->firstOrCreate(['order_id' => $order->id], [
            'customer_id' => $order->customer_id, 'amount' => $order->order_amount, 'status' => 'scheduled',
            'due_at' => now()->addDays($days), 'reason' => $reason, 'admin_id' => $adminId,
        ]);
        if ($refund->wasRecentlyCreated) app(OrderFinancialAuditService::class)->record($order, 'investigation_refund_scheduled',
            'order_admin_purchase_refunds', (int)$refund->id, ['financial_before'=>null,
                'financial_after'=>['refund_status'=>'scheduled','amount'=>(float)$refund->amount,
                    'due_at'=>$refund->due_at?->toIso8601String()]], $adminId);
        $order->forceFill(['order_status' => 'canceled', 'commerce_flow_status' => OrderCommerceState::PURCHASE_REFUND_PENDING, 'commerce_flow_status_updated_at' => now(), 'operational_blocked_by' => 'admin_investigation', 'operational_block_reason' => $reason])->save();
    }

    /** @return array<string, mixed> */
    private function decisionSnapshot(Order $order, ?SellerOrderInsurance $insurance, $shipping): array
    {
        return [
            'order_amount' => (float) $order->order_amount,
            'customer_insurance' => $order->insurance ? ['id' => $order->insurance->id, 'amount' => (float) $order->insurance->amount, 'payment_status' => $order->insurance->payment_status] : null,
            'post_purchase_invoice' => $order->postPurchaseInvoice ? [
                'id' => $order->postPurchaseInvoice->id,
                'tax_amount' => (float) $order->postPurchaseInvoice->tax_amount,
                'insurance_amount' => (float) $order->postPurchaseInvoice->insurance_amount,
                'total_amount' => (float) $order->postPurchaseInvoice->total_amount,
                'paid_amount' => (float) $order->postPurchaseInvoice->paid_amount,
                'status' => $order->postPurchaseInvoice->status,
            ] : null,
            'vendor_deposit_required' => false,
            'historical_seller_insurance' => $insurance ? ['id' => $insurance->id, 'amount' => (float) $insurance->amount, 'source' => $insurance->amount_source, 'status' => $insurance->status] : null,
            'shipping' => ['id' => $shipping->id, 'mode' => $shipping->mode, 'customer_cost' => (float) ($shipping->customer_cost ?? 0), 'seller_cost' => (float) ($shipping->seller_cost ?? 0), 'tracking_number' => $shipping->tracking_number],
        ];
    }
}

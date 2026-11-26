<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderRiskInvestigation;
use App\Models\ShippingMethod;
use App\Services\AdminOrderGateService;
use App\Services\PostPurchaseInvoiceService;
use App\Services\SellerShippingResponseService;
use App\Support\Commerce\OrderCommerceState;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminOrderGateController extends Controller
{
    public function __construct(private readonly AdminOrderGateService $service) {}

    public function index(Request $request): View
    {
        $query = Order::query()->where('payment_status', 'paid')->where(fn ($paymentReview) => $paymentReview->whereNull('customer_initial_payment_review_status')->orWhere('customer_initial_payment_review_status','approved')) ->with(['customer', 'seller.shop', 'insurance', 'sellerOrderInsurance', 'riskInvestigations'])
            ->whereIn('commerce_flow_version', [config('order_commerce.new_flow_version'), PostPurchaseInvoiceService::CONTRACT_VERSION])
            ->where(function ($gate) use ($request) {
                if (in_array($request->input('fulfillment'), ['restricted', 'pending_vendor'], true) && app(\App\Services\VendorFulfillmentEligibilityService::class)->available()) {
                    $statuses = $request->input('fulfillment') === 'pending_vendor' ? ['pending_vendor'] : ['locked', 'pending_vendor'];
                    $gate->whereExists(fn ($requests) => $requests->selectRaw('1')->from('vendor_fulfillment_requests as r')
                        ->whereColumn('r.order_id', 'orders.id')->whereColumn('r.seller_id', 'orders.seller_id')->whereIn('r.status', $statuses));
                    return;
                }
                $gate->whereIn('commerce_flow_status', [OrderCommerceState::PENDING_ADMIN_REVIEW,
                    OrderCommerceState::ADMIN_ASSIGNMENT_IN_PROGRESS, OrderCommerceState::UNDER_INVESTIGATION])
                    ->orWhere(fn ($legacy) => $legacy->where('payment_status', 'paid')->whereIn('commerce_flow_status', [
                        OrderCommerceState::CUSTOMER_INSURANCE_PENDING, OrderCommerceState::CUSTOMER_INSURANCE_UNDER_REVIEW]));
            })
            ->when($request->filled('q'), function ($query) use ($request): void {
                $value = trim((string) $request->input('q'));
                $id = preg_replace('/\D+/', '', $value);
                $query->where(function ($nested) use ($value, $id): void {
                    if ($id !== '') $nested->orWhere('id', (int) $id);
                    $nested->orWhere('transaction_ref', 'like', "%{$value}%");
                });
            })
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->input('payment_status')))
            ->when($request->filled('shipping_status'), fn ($q) => $q->where('shipping_assignment_status', $request->input('shipping_status')))
            ->when($request->filled('risk_level'), fn ($q) => $q->whereHas('riskInvestigations', fn ($risk) => $risk->where('status', 'open')->where('risk_level', $request->input('risk_level'))))
            ->latest('id');

        $orders = $query->paginate(25)->withQueryString();
        $counts = [
            'waiting' => Order::query()->where('payment_status', 'paid')->where(fn ($paymentReview) => $paymentReview->whereNull('customer_initial_payment_review_status')->orWhere('customer_initial_payment_review_status','approved')) ->whereIn('commerce_flow_version', [config('order_commerce.new_flow_version'), PostPurchaseInvoiceService::CONTRACT_VERSION])->where(fn ($gate) => $gate->where('commerce_flow_status', OrderCommerceState::PENDING_ADMIN_REVIEW)
                ->orWhere(fn ($legacy) => $legacy->where('payment_status', 'paid')->whereIn('commerce_flow_status', [
                    OrderCommerceState::CUSTOMER_INSURANCE_PENDING, OrderCommerceState::CUSTOMER_INSURANCE_UNDER_REVIEW])))->count(),
            'assignment' => Order::query()->where('payment_status', 'paid')->where(fn ($paymentReview) => $paymentReview->whereNull('customer_initial_payment_review_status')->orWhere('customer_initial_payment_review_status','approved')) ->whereIn('commerce_flow_version', [config('order_commerce.new_flow_version'), PostPurchaseInvoiceService::CONTRACT_VERSION])->where('commerce_flow_status', OrderCommerceState::ADMIN_ASSIGNMENT_IN_PROGRESS)->count(),
            'investigations' => OrderRiskInvestigation::query()->where('status', 'open')->count(),
        ];
        return view('admin-views.order.admin-gate.index', compact('orders', 'counts'));
    }

    public function show(int $id): View
    {
        $order = Order::query()->with([
            'customer', 'seller.shop', 'insurance', 'sellerOrderInsurance.decisions',
            'shippingDecisions', 'adminGateDecisions.admin', 'riskInvestigations.messages', 'orderDetails', 'postPurchaseInvoice',
        ])->findOrFail($id);
        $suggestion = $this->service->sellerInsuranceSuggestion($order);
        $shippingMethods = ShippingMethod::query()->where('creator_type', 'admin')->where('status', 1)->orderBy('title')->get();
         $pricing = app(\App\Services\OrderVendorPricingService::class)->summary($order, null, true);
        $approvedPricing = \App\Models\OrderVendorPricing::where('order_id', $id)->first();
        return view('admin-views.order.admin-gate.show', compact('order', 'suggestion', 'shippingMethods', 'pricing', 'approvedPricing'));
    }

    public function approveAndRelease(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'review_version' => ['required', 'string', 'size:64'],
            'shipping_seller_entitlement' => ['required', 'numeric', 'min:0'],
            'vendor_order_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'vendor_pricing_mode' => ['nullable', 'in:amount,percent'],
            'company_commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'accessible_procurement_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'accessible_shipping_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'shipping_expected_delivery_date' => ['required', 'date'],
            'shipping_settlement_due_at' => ['required', 'date'],
            'sales_settlement_due_at' => ['nullable', 'date'],
            'shipping_instructions' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.vendor_unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.approved_line_procurement' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.shipping_customer_cost' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.shipping_vendor_cost' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.expected_delivery_at' => ['required', 'date', 'after_or_equal:today'],
            'items.*.vendor_payment_due_at' => ['required', 'date', 'after_or_equal:today'],
        ]);
        // With per-product dates the vendor still gets one date each for the order: the latest ones typed.
        if ($request->boolean('custom_line_dates')) {
            $latest = fn (string $field) => collect($data['items'])->pluck($field)
                ->map(fn ($value) => \Carbon\Carbon::parse($value)->format('Y-m-d'))->max();
            $data['shipping_expected_delivery_date'] = $latest('expected_delivery_at');
            $data['shipping_settlement_due_at'] = $latest('vendor_payment_due_at');
            unset($data['sales_settlement_due_at']);
        }
        try {
            $this->service->approveAndRelease(Order::findOrFail($id), $data, (int) auth('admin')->id());
            ToastMagic::success('تم اعتماد الطلب وإرساله إلى التاجر.');
            return redirect()->route('admin.orders.details', [$id]);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (\DomainException $exception) {
            return back()->withInput()->withErrors(['approval' => translate($exception->getMessage())]);
        }
    }

    /**
     * Short path from the order page: the admin enters only the vendor's due amount,
     * shipping due and delivery date; other values take the order's saved defaults.
     */
    public function quickRelease(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate([
            'vendor_order_amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'shipping_seller_entitlement' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'delivery_date' => ['nullable', 'date', 'after_or_equal:today'],
            'payout_date' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        try {
            $order = Order::findOrFail($id);
            $this->releasePart($order, (float) $input['vendor_order_amount'], (float) $input['shipping_seller_entitlement'], $input['delivery_date'] ?? null, $input['payout_date'] ?? null);
            ToastMagic::success('تم إرسال طلب #'.$order->id.' إلى التاجر.');
        } catch (\DomainException $exception) {
            return back()->withErrors(['quick_release_'.$id => translate($exception->getMessage())]);
        }
        return back();
    }

    /** "إتمام الطلب": send every vendor part of the customer's checkout with the confirmed values. */
    public function completeCheckout(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate([
            'parts' => ['required', 'array', 'min:1'],
            'parts.*.vendor_order_amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'parts.*.shipping_seller_entitlement' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'parts.*.delivery_date' => ['required', 'date', 'after_or_equal:today'],
            'parts.*.payout_date' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $order = Order::findOrFail($id);
        $parts = app(\App\Services\CustomerOrderGroupService::class)->siblings($order)->keyBy('id');
        $sent = 0;
        $errors = [];
        foreach ($input['parts'] as $partId => $values) {
            $part = $parts->get((int) $partId);
            if (!$part || $part->admin_order_review_status === 'approved') continue;
            try {
                $this->releasePart($part, (float) $values['vendor_order_amount'], (float) $values['shipping_seller_entitlement'], $values['delivery_date'], $values['payout_date'] ?? null);
                $sent++;
            } catch (\DomainException $exception) {
                $errors['quick_release_'.$part->id] = translate($exception->getMessage());
            }
        }
        if ($sent) ToastMagic::success($sent > 1 ? 'تم إتمام الطلب وإرسال '.$sent.' أجزاء إلى التجار.' : 'تم إتمام الطلب وإرساله إلى التاجر.');
        return $errors ? back()->withInput()->withErrors($errors) : back();
    }

    private function releasePart(Order $order, float $vendorAmount, float $shippingDue, ?string $deliveryDate, ?string $payoutDate = null): void
    {
        if ($order->payment_status !== 'paid') throw new \DomainException('اعتمد دفع الطلب أولًا ثم أرسله للتاجر.');
        $pricing = app(\App\Services\OrderVendorPricingService::class)->summary($order, null, true);
        $today = now()->startOfDay();
        $date = function ($value) use ($today) {
            $parsed = $value ? \Carbon\Carbon::parse($value)->startOfDay() : null;
            return ($parsed && $parsed->gte($today) ? $parsed : $today->copy()->addDays(7))->format('Y-m-d');
        };
        $delivery = $date($deliveryDate ?: ($order->expected_delivery_date ?: $order->shipping_eta_to));
        // Vendor payout date: typed by the admin, or delivery + the settlement hold (working days, max 15).
        $payout = $payoutDate
            ? \Carbon\Carbon::parse($payoutDate)->format('Y-m-d')
            : app(\App\Services\SellerSettlementService::class)->calculateDueAt(\Carbon\Carbon::parse($delivery))->format('Y-m-d');
        if ($payout < $delivery) throw new \DomainException('تاريخ سداد المستحقات لازم يكون بعد موعد التسليم أو في نفس اليوم.');
        $items = [];
        foreach (array_values($pricing['lines']) as $index => $line) {
            $items[$line['line_id']] = [
                'vendor_unit_price' => $line['vendor_unit_price'] ?? $line['selling_unit_price'],
                'shipping_customer_cost' => $index === 0 ? (float) $order->shipping_cost : 0,
                'shipping_vendor_cost' => $index === 0 ? $shippingDue : 0,
                'expected_delivery_at' => $delivery,
                'vendor_payment_due_at' => $payout,
            ];
        }
        $this->service->approveAndRelease($order, [
            'review_version' => $this->service->reviewVersion($order),
            'vendor_order_amount' => $vendorAmount,
            'vendor_pricing_mode' => 'amount',
            'shipping_seller_entitlement' => $shippingDue,
            'shipping_expected_delivery_date' => $delivery,
            // The admin's payout date applies to the goods and the shipping dues; the date
            // saved at checkout (from the settings) must never override it.
            'shipping_settlement_due_at' => $payout,
            'sales_settlement_due_at' => $payout,
            'items' => $items,
        ], (int) auth('admin')->id());
    }

    public function approveVendorPrice(int $id): RedirectResponse
    {
        try {
            app(\App\Services\OrderVendorPricingService::class)->approve(Order::findOrFail($id), (int) auth('admin')->id());
            ToastMagic::success('تم اعتماد سعر التاجر دون تغيير مبلغ العميل.');
        } catch (\DomainException $exception) {
            ToastMagic::error($exception->getMessage());
        }
        return back();
    }

    public function saveAssignment(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'shipping_mode' => ['required', 'in:admin_shipping,seller_shipping'],
            'shipping_method_id' => ['nullable', 'integer'],
            'shipping_customer_cost' => ['nullable', 'numeric', 'min:0'],
            'shipping_seller_cost' => ['nullable', 'numeric', 'min:0'],
            'shipping_seller_entitlement' => ['nullable', 'numeric', 'min:0'],
            'shipping_service_name' => ['nullable', 'string', 'max:255'],
            'shipping_tracking_number' => ['nullable', 'string', 'max:255'],
            'shipping_expected_delivery_date' => ['nullable', 'date'],
            'shipping_instructions' => ['nullable', 'string', 'max:5000'],
        ]);
        try {
            $this->service->saveAssignment(Order::query()->findOrFail($id), $data, auth('admin')->id());
            ToastMagic::success(translate('admin_order_assignment_saved'));
        } catch (\Throwable $exception) {
            ToastMagic::error(translate($exception->getMessage()));
        }
        return back();
    }

    public function release(Request $request, int $id): RedirectResponse
    {
        $allocation = $request->validate([
            'accessible_procurement_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'accessible_shipping_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ]);
        try {
            $this->service->releaseToSeller(Order::query()->findOrFail($id), 'اعتماد الإدارة وإرسال الطلب إلى التاجر', auth('admin')->id(), $allocation);
            ToastMagic::success(translate('order_released_to_seller_successfully'));
        } catch (\Throwable $exception) {
            ToastMagic::error(translate($exception->getMessage()));
        }
        return back();
    }

    public function openInvestigation(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'risk_level' => ['required', 'in:low,medium,high,critical'],
            'reason' => ['required', 'string', 'max:5000'],
            'evidence' => ['nullable', 'array'],
        ]);
        try {
            $this->service->openInvestigation(Order::query()->findOrFail($id), $data, auth('admin')->id());
            ToastMagic::success(translate('order_investigation_opened'));
        } catch (\Throwable $exception) { ToastMagic::error(translate($exception->getMessage())); }
        return back();
    }

    public function messageInvestigation(Request $request, int $investigationId): RedirectResponse
    {
        $data = $request->validate(['recipient_type' => ['required', 'in:customer,seller'], 'message' => ['required', 'string', 'max:5000']]);
        try {
            $this->service->sendInvestigationMessage(OrderRiskInvestigation::query()->findOrFail($investigationId), $data['recipient_type'], $data['message'], auth('admin')->id());
            ToastMagic::success(translate('investigation_message_sent'));
        } catch (\Throwable $exception) { ToastMagic::error(translate($exception->getMessage())); }
        return back();
    }

    public function contactSeller(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:5000']]);

        try {
            app(SellerShippingResponseService::class)->sendFollowUp(
                Order::query()->findOrFail($id),
                $data['message'],
                auth('admin')->id(),
            );
            ToastMagic::success(translate('seller_shipping_follow_up_sent'));
        } catch (\Throwable $exception) {
            ToastMagic::error(translate($exception->getMessage()));
        }

        return back();
    }

    public function resolveInvestigation(Request $request, int $investigationId): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:resume,cancel_and_refund,confiscate_customer_and_refund,confiscate_seller_and_resume,confiscate_both_and_refund'],
            'note' => ['required', 'string', 'max:5000'],
        ]);
        try {
            $this->service->resolveInvestigation(OrderRiskInvestigation::query()->findOrFail($investigationId), $data['action'], $data['note'], auth('admin')->id());
            ToastMagic::success(translate('order_investigation_resolved'));
        } catch (\Throwable $exception) { ToastMagic::error(translate($exception->getMessage())); }
        return back();
    }
}

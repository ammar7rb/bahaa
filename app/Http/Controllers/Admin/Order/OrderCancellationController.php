<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderWorkItem;
use App\Services\OrderCancellationSettlementService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderCancellationController extends Controller
{
    /** Vendor debts (cancellation fees included) live on the vendor accounts debts page. */
    public function sellerDebts(Request $request): RedirectResponse
    {
        $data = $request->validate(['seller_id' => 'nullable|integer|min:1']);
        return redirect()->route('admin.vendors.accounts.index', array_filter(['page' => 'debts', 'seller_id' => $data['seller_id'] ?? null]));
    }

    public function index(Request $request): View
    {
        $data = $request->validate(['q' => 'nullable|string|max:100']);
        $items = OrderWorkItem::query()->where('status', 'canceled')
            ->with(['order.customer', 'line', 'seller.shop', 'events'])
            ->when($data['q'] ?? null, fn ($query, $term) => $query->where('order_id', ctype_digit($term) ? (int) $term : 0))
            ->latest('id')->paginate(25)->withQueryString();
        $settlements = DB::table('order_cancellation_settlements')
            ->whereIn('order_id', $items->getCollection()->pluck('order_id'))
            ->get()->keyBy('operation_key');
        $cancellationEvents = \App\Models\OrderLogisticsEvent::query()
            ->whereIn('order_id', $items->getCollection()->pluck('order_id'))
            ->where('order_status', 'canceled')->orderByDesc('id')->get()->groupBy('order_id');
        $vendorCases = $this->vendorCases($items->getCollection()->pluck('order_detail_id')->all());
        return view('admin-views.order.center.cancellations', compact('items', 'settlements', 'cancellationEvents', 'vendorCases'));
    }

    public function refundCustomer(Request $request, Order $order, OrderCancellationSettlementService $service): RedirectResponse
    {
        $data = $request->validate([
            'refund_amount' => 'required|numeric|gt:0|max:10000000',
            'fee_amount' => 'required|numeric|min:0|max:10000000',
            'discount_amount' => 'required|numeric|min:0|max:10000000',
            'credit_expires_on' => 'required|date|after:today',
            'reason' => 'required|string|max:2000',
        ]);
        $service->refundCustomer($order->id, (float) $data['refund_amount'], (float) $data['fee_amount'],
            (float) $data['discount_amount'], Carbon::parse($data['credit_expires_on'])->endOfDay(),
            $data['reason'], (int) auth('admin')->id());
        return back()->with('success', 'تم رد المبلغ وتسجيل الرسوم وتاريخ انتهاء الرصيد.');
    }

    /** The vendor canceled: give the customer the full paid amount back (no fee), after the admin confirms. */
    public function refundVendorCancellation(Order $order, OrderCancellationSettlementService $service): RedirectResponse
    {
        $amount = (float) ($order->init_order_amount ?: $order->order_amount);
        if ((float) $order->paid_amount > 0) $amount = min($amount, (float) $order->paid_amount);
        try {
            $service->refundCustomer($order->id, round($amount, 2), 0, 0, now()->addDay()->endOfDay(),
                'إلغاء من التاجر — رد المبلغ للعميل بقرار الإدارة', (int) auth('admin')->id(), true);
        } catch (\Illuminate\Validation\ValidationException|\DomainException $exception) {
            return back()->withErrors(['cancellation' => $exception instanceof \Illuminate\Validation\ValidationException
                ? collect($exception->errors())->flatten()->first() : $exception->getMessage()]);
        }
        return back()->with('success', 'تم رد المبلغ لرصيد مشتريات العميل.');
    }

    /** Confirms a vendor cancellation. The fee is never typed by the admin: it is the fixed
     *  cancellation-penalty already assessed when the vendor canceled after accepting (0 before acceptance). */
    public function chargeSeller(OrderWorkItem $item, OrderCancellationSettlementService $service): RedirectResponse
    {
        $case = $this->vendorCases([$item->order_detail_id])->get($item->order_detail_id);
        abort_unless($case && $case['status'] === 'canceled', 404);
        $service->chargeSeller($item->id, (float) $case['fee'], $case['reason'] ?: 'إلغاء من التاجر', (int) auth('admin')->id());
        return back()->with('success', $case['fee'] > 0 ? 'تم تأكيد الإلغاء وتسجيل رسوم الإلغاء الثابتة على التاجر.' : 'تم تأكيد الإلغاء بدون رسوم.');
    }

    private function vendorCases(array $orderDetailIds): \Illuminate\Support\Collection
    {
        return app(\App\Services\OrderCancellationCaseService::class)->vendorCases($orderDetailIds);
    }
}

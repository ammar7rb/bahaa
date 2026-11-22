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

    /** Confirms a vendor cancellation. The fee is never typed by the admin: it is the fixed
     *  cancellation-penalty already assessed when the vendor canceled after accepting (0 before acceptance). */
    public function chargeSeller(OrderWorkItem $item, OrderCancellationSettlementService $service): RedirectResponse
    {
        $case = $this->vendorCases([$item->order_detail_id])->get($item->order_detail_id);
        abort_unless($case && $case['status'] === 'canceled', 404);
        $service->chargeSeller($item->id, (float) $case['fee'], $case['reason'] ?: 'إلغاء من التاجر', (int) auth('admin')->id());
        return back()->with('success', $case['fee'] > 0 ? 'تم تأكيد الإلغاء وتسجيل رسوم الإلغاء الثابتة على التاجر.' : 'تم تأكيد الإلغاء بدون رسوم.');
    }

    /**
     * Vendor-side cancellation per order line: canceled after acceptance (fixed fee from the
     * cancellation-penalty settings, assessed automatically) or refused before acceptance (no fee).
     */
    private function vendorCases(array $orderDetailIds): \Illuminate\Support\Collection
    {
        if (!$orderDetailIds || !\Illuminate\Support\Facades\Schema::hasTable('vendor_fulfillment_request_items')) return collect();
        $rows = DB::table('vendor_fulfillment_request_items as mapping')
            ->join('vendor_fulfillment_requests as request', 'request.id', '=', 'mapping.request_id')
            ->leftJoin('vendor_debt_charges as charge', 'charge.id', '=', 'request.penalty_charge_id')
            ->whereIn('mapping.order_detail_id', $orderDetailIds)
            ->whereIn('request.status', ['canceled', 'rejected'])
            ->orderByDesc('request.id')
            ->get(['mapping.order_detail_id', 'request.id as request_id', 'request.status', 'request.accepted_at',
                'request.canceled_at', 'request.rejected_at', 'request.decision_reason', 'charge.amount as fee_amount']);
        $events = DB::table('vendor_fulfillment_events')->whereIn('request_id', $rows->pluck('request_id'))
            ->where('event_type', 'canceled')->orderByDesc('id')->get()->keyBy('request_id');
        return $rows->unique('order_detail_id')->filter(function ($row) use ($events) {
            if ($row->status === 'rejected') return true;
            $event = $events->get($row->request_id);
            return $event && (json_decode((string) $event->metadata, true)['actor'] ?? null) === 'seller';
        })->mapWithKeys(fn ($row) => [$row->order_detail_id => [
            'status' => $row->status,
            'after_acceptance' => $row->status === 'canceled' && $row->accepted_at !== null,
            'fee' => $row->status === 'canceled' && $row->accepted_at !== null ? round((float) ($row->fee_amount ?? 0), 2) : 0.0,
            'reason' => $row->decision_reason,
            'at' => $row->canceled_at ?? $row->rejected_at,
        ]]);
    }
}

<?php

namespace App\Services;

use App\Models\OrderWorkItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who stopped an order product and when: the vendor (before / after accepting), the customer, the admin, or delivery. */
class OrderCancellationCaseService
{
    /**
     * Vendor-side cancellation per order line: canceled after acceptance (fixed fee from the
     * cancellation-penalty settings, assessed automatically) or refused before acceptance (no fee).
     */
    public function vendorCases(array $orderDetailIds): Collection
    {
        if (!$orderDetailIds || !Schema::hasTable('vendor_fulfillment_request_items')) return collect();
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

    /**
     * One short label per stopped product, keyed by work item id.
     * @param Collection<int, OrderWorkItem> $items items with their `order` loaded
     */
    public function labels(Collection $items): Collection
    {
        $stopped = $items->filter(fn (OrderWorkItem $item) => in_array($item->status, ['rejected', 'canceled'], true)
            || in_array($item->order?->order_status, ['canceled', 'returned', 'failed'], true));
        if ($stopped->isEmpty()) return collect();
        $vendor = $this->vendorCases($stopped->pluck('order_detail_id')->all());
        $actors = Schema::hasTable('order_logistics_events') ? DB::table('order_logistics_events')
            ->whereIn('order_id', $stopped->pluck('order_id')->unique()->all())->where('order_status', 'canceled')
            ->orderByDesc('id')->get(['order_id', 'actor_type'])->unique('order_id')->pluck('actor_type', 'order_id') : collect();
        return $stopped->mapWithKeys(function (OrderWorkItem $item) use ($vendor, $actors) {
            $case = $vendor->get($item->order_detail_id);
            $label = match (true) {
                $case && $case['status'] === 'rejected', $item->status === 'rejected' => 'رفضه التاجر قبل القبول',
                $case && $case['after_acceptance'] => 'ألغاه التاجر بعد القبول',
                $item->order?->order_status === 'returned' => 'مرتجع',
                $item->order?->order_status === 'failed' => 'تعذّر التسليم',
                ($actors->get($item->order_id)) === 'customer' => 'ألغاه العميل',
                ($actors->get($item->order_id)) === 'admin' => 'ألغته الإدارة',
                (bool) $case => 'ألغاه التاجر',
                default => 'ملغي',
            };
            return [$item->id => $label];
        });
    }
}

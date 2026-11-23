<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderWorkItem;
use App\Services\CustomerOrderGroupService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderCenterController extends Controller
{
    /**
     * One row per customer order (checkout). A checkout split between vendors appears once;
     * it is listed in a queue when any of its product parts belongs to that queue.
     */
    public function index(Request $request): View
    {
        $request->validate(['q' => ['nullable','string','max:255'], 'seller_id' => ['nullable','integer','min:1'],
            'from' => ['nullable','date'], 'to' => ['nullable','date','after_or_equal:from']]);
        $queue = \App\Support\OrderCenterFilters::normalize(is_string($request->query('queue')) ? $request->query('queue') : null);
        $groups = app(CustomerOrderGroupService::class);
        $key = $groups->keySql();

        $matching = OrderWorkItem::query()->whereHas('order')->whereHas('line');
        $this->applyQueue($matching, $queue);
        $this->applyFilters($matching, $request);

        $page = DB::table('orders')->whereIn('orders.id', $matching->select('order_work_items.order_id'))
            ->selectRaw("{$key} as group_key, MAX(orders.id) as last_id")
            ->groupByRaw($key)->orderByDesc('last_id')
            ->paginate(20)->withQueryString();

        $keys = collect($page->items())->pluck('group_key')->map(fn ($k) => (string) $k);
        $orders = $keys->isEmpty() ? collect() : Order::query()
            ->with(['customer', 'seller.shop', 'details.productAllStatus', 'workItems.order'])
            ->where(fn ($q) => $q->whereIn('order_group_id', $keys->reject(fn ($k) => str_starts_with($k, 'single-'))->values()->all() ?: ['__none__'])
                ->orWhereIn('id', $keys->filter(fn ($k) => str_starts_with($k, 'single-'))->map(fn ($k) => (int) substr($k, 7))->values()->all() ?: [0]))
            ->orderBy('id')->get();
        $byKey = $orders->groupBy(fn (Order $order) => $groups->key($order));
        $page->setCollection($keys->map(function (string $groupKey) use ($byKey, $groups) {
            $parts = $byKey->get($groupKey, collect())
                // Never merge two customers that happen to share a legacy group id.
                ->groupBy('customer_id')->sortByDesc(fn ($g) => $g->max('id'))->first() ?? collect();
            return $parts->isEmpty() ? null : $this->presentGroup($parts->values(), $groups);
        })->filter()->values());
        // Stopped products say who stopped them (customer, admin, vendor before/after accepting, delivery).
        $stopLabels = app(\App\Services\OrderCancellationCaseService::class)->labels($page->getCollection()->flatMap(fn ($row) => $row->items));
        $page->getCollection()->each(function ($row) use ($stopLabels): void {
            $row->decisions = $row->decisions->map(function ($decision) use ($stopLabels) {
                if ($stopLabels->has($decision->id)) $decision->label = $stopLabels->get($decision->id);
                return $decision;
            });
        });

        $counts = [];
        foreach (array_keys(\App\Support\OrderCenterFilters::OPTIONS) as $option) {
            $countQuery = OrderWorkItem::query()->whereHas('order')->whereHas('line');
            $this->applyQueue($countQuery, $option);
            $counts[$option] = (int) DB::table('orders')->whereIn('orders.id', $countQuery->select('order_work_items.order_id'))
                ->selectRaw("COUNT(DISTINCT {$key}) as c")->value('c');
        }

        return view('admin-views.order.center.index', ['orders' => $page, 'counts' => $counts, 'queue' => $queue]);
    }

    private function applyFilters(Builder $query, Request $request): void
    {
        if ($request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $query->where(function (Builder $search) use ($term): void {
                $id = preg_replace('/\D+/', '', \App\Support\OrderItemCode::stripFromSearch($term));
                if ($id !== '') $search->orWhere('order_work_items.order_id', (int) $id)->orWhere('order_detail_id', (int) $id);
                $search->orWhereHas('order', fn (Builder $order) => $order
                    ->where('transaction_ref', 'like', "%{$term}%")
                    ->orWhere('order_group_id', 'like', "%{$term}%")
                    ->orWhereHas('customer', fn (Builder $customer) => $customer
                        ->where('f_name', 'like', "%{$term}%")->orWhere('l_name', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%"))
                    ->orWhereHas('seller.shop', fn (Builder $shop) => $shop->where('name', 'like', "%{$term}%")));
                $search->orWhereHas('line', fn (Builder $line) => $line->where('product_details', 'like', "%{$term}%"));
            });
        }
        if ($request->filled('from')) $query->whereDate('order_work_items.created_at', '>=', $request->date('from')->toDateString());
        if ($request->filled('to')) $query->whereDate('order_work_items.created_at', '<=', $request->date('to')->toDateString());
        if ($request->filled('seller_id') && ctype_digit((string) $request->query('seller_id'))) $query->where('order_work_items.seller_id', (int) $request->query('seller_id'));
    }

    /** Everything a row needs: the checkout's lead number, products, totals, stage and vendor deadline. */
    private function presentGroup(Collection $parts, CustomerOrderGroupService $groups): object
    {
        $lead = $parts->first();
        $items = $parts->flatMap->workItems;
        $statuses = $items->map(fn (OrderWorkItem $item) => $item->status === 'sent_to_vendor' && $item->vendor_response_due_at?->isPast() ? 'overdue' : $item->status);
        $orderStatus = $groups->status($parts);
        $stage = match (true) {
            $statuses->contains('awaiting_admin') => 'awaiting_admin',
            $statuses->contains('overdue') => 'overdue',
            $statuses->contains('sent_to_vendor') => 'sent_to_vendor',
            $parts->every(fn ($p) => in_array($p->order_status, ['canceled', 'failed', 'returned'], true)) || ($statuses->isNotEmpty() && $statuses->every(fn ($s) => in_array($s, ['rejected', 'canceled'], true))) => 'stopped',
            $statuses->isNotEmpty() && $statuses->every(fn ($s) => $s === 'completed') => 'completed',
            default => 'active',
        };
        $stopReason = $statuses->first(fn ($s) => in_array($s, ['rejected', 'canceled'], true))
            ?? $parts->pluck('order_status')->first(fn ($s) => in_array($s, ['canceled', 'failed', 'returned'], true));
        $due = $items->filter(fn ($i) => $i->status === 'sent_to_vendor' && $i->vendor_response_due_at)->min('vendor_response_due_at');
        $vendors = $parts->filter(fn ($p) => $p->seller_is === 'seller')->map(fn ($p) => $p->seller)->filter()->unique('id')->values();
        $customer = $lead->customer;
        $lineById = $parts->flatMap->details->keyBy('id');
        $decisionLabels = ['awaiting_admin' => 'بانتظار مراجعة الإدارة', 'sent_to_vendor' => 'بانتظار رد التاجر', 'overdue' => 'معلق: لم يرد التاجر خلال 24 ساعة',
            'accepted' => 'قبله التاجر', 'rejected' => 'رفضه التاجر', 'canceled' => 'ملغي', 'completed' => 'مكتمل'];
        // Each product with its vendor and that vendor's decision, so a partly accepted / suspended / canceled order is visible.
        $stateList = $statuses->values();
        $codes = \App\Support\OrderItemCode::forParts($parts);
        $decisions = $items->values()->map(function (OrderWorkItem $item, int $index) use ($stateList, $lineById, $parts, $decisionLabels, $codes) {
            $line = $lineById->get($item->order_detail_id);
            $part = $parts->firstWhere('id', $item->order_id);
            $state = $stateList[$index];
            if (in_array($part?->order_status, ['canceled', 'returned', 'failed'], true) && $state !== 'completed') $state = 'canceled';
            return (object) [
                'id' => $item->id, 'code' => $codes->get((int) $item->order_detail_id), 'state' => $state, 'label' => $decisionLabels[$state] ?? $state,
                'name' => $line?->productAllStatus?->name ?? (json_decode($line?->getRawOriginal('product_details') ?? '{}', true)['name'] ?? 'منتج'),
                'vendor' => $part?->seller_is === 'seller' ? ($part->seller?->shop?->name ?? 'تاجر #'.$part->seller_id) : translate('inhouse'),
                'vendor_id' => $part?->seller_is === 'seller' ? (int) $part->seller_id : null,
                'part_id' => (int) $item->order_id, 'part_lines' => $part?->details->count() ?? 1,
                'can_cancel' => $part && !in_array($part->order_status, ['canceled', 'returned', 'failed', 'delivered'], true)
                    && in_array($item->status, ['awaiting_admin', 'sent_to_vendor', 'accepted', 'overdue', 'rejected'], true),
                'can_reassign' => $part?->seller_is === 'seller' && in_array($item->status, ['sent_to_vendor', 'accepted', 'overdue', 'rejected'], true)
                    && !in_array($part->order_status, ['canceled', 'returned', 'failed', 'delivered', 'out_for_delivery'], true),
            ];
        });
        $guest = (bool) $lead->is_guest || ($customer && $customer->onboarding_journey === 'checkout_first'
            && (string) $customer->first_checkout_operation_id !== '' && (string) $customer->first_checkout_operation_id === (string) $lead->customer_checkout_operation_id);

        return (object) [
            'lead' => $lead, 'parts' => $parts, 'items' => $items, 'stage' => $stage, 'order_status' => $orderStatus,
            'stop_reason' => $stopReason, 'due' => $due, 'decisions' => $decisions, 'codes' => $codes, 'vendors' => $vendors, 'guest' => $guest,
            'lines' => $parts->flatMap->details, 'total' => (float) $parts->sum('order_amount'),
            'shipping' => (float) $parts->sum('shipping_cost'),
            'paid' => $parts->every(fn ($p) => $p->payment_status === 'paid'),
            'payment_rejected' => $parts->contains(fn ($p) => $p->activation_status === 'offline_payment_rejected'),
            'completed_at' => $stage === 'completed' ? $items->max('updated_at') : null,
        ];
    }

    private function applyQueue(Builder $query, string $queue): void
    {
        match ($queue) {
            // Active = waiting for the admin review: registered customers and guests (old guest checkouts and accounts created at checkout).
            'awaiting_admin' => $query->where('status', 'awaiting_admin')
                ->whereHas('order', fn (Builder $order) => $order->whereNotIn('order_status', ['canceled', 'returned', 'failed'])),
            // Sent: the vendor has the order and still has time (24h) to accept or refuse.
            'sent_to_vendor' => $query->where('status', 'sent_to_vendor')
                ->where(fn (Builder $q) => $q->whereNull('vendor_response_due_at')->orWhere('vendor_response_due_at', '>=', now()))
                ->whereHas('order', fn (Builder $order) => $order->whereNotIn('order_status', ['canceled', 'returned', 'failed'])),
            'accepted' => $query->where('status', 'accepted')
                ->whereHas('order', fn (Builder $order) => $order->whereNotIn('order_status', ['returned', 'failed', 'canceled', 'delivered'])),
            // Suspended: 24 hours passed with no decision from the vendor.
            'overdue' => $query->where(fn (Builder $q) => $q->where('status', 'overdue')->orWhere(fn (Builder $sent) => $sent->where('status', 'sent_to_vendor')
                    ->whereNotNull('vendor_response_due_at')->where('vendor_response_due_at', '<', now())))
                ->whereHas('order', fn (Builder $order) => $order->whereNotIn('order_status', ['canceled', 'returned', 'failed'])),
            // Canceled by the customer, the admin or the vendor (before or after accepting), or returned / failed delivery.
            'canceled' => $query->where(fn (Builder $q) => $q->whereIn('status', ['rejected', 'canceled'])
                ->orWhereHas('order', fn (Builder $order) => $order->whereIn('order_status', ['canceled', 'returned', 'failed']))),
            'completed' => $query->where('status', 'completed'),
            default => null,
        };
    }
}

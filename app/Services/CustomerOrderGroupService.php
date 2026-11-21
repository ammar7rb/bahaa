<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One checkout creates one internal order per vendor (they share order_group_id)
 * so every vendor can fulfil and be settled on its own. Customers and payment
 * reviewers must still see that checkout as ONE order.
 */
class CustomerOrderGroupService
{
    public const LEGACY_GROUP = 'def-order-group';

    private const STAGE_RANK = ['pending' => 1, 'confirmed' => 2, 'processing' => 3, 'out_for_delivery' => 4, 'delivered' => 5];

    public function key(object $order): string
    {
        $group = (string) ($order->order_group_id ?? '');
        return $group !== '' && $group !== self::LEGACY_GROUP ? $group : 'single-'.$order->id;
    }

    /** Orders of the same checkout for the same customer, oldest first. */
    public function siblings(Order $order, array $with = []): Collection
    {
        $group = (string) $order->order_group_id;
        if ($group === '' || $group === self::LEGACY_GROUP) {
            return collect([$order->loadMissing($with)]);
        }
        return Order::query()->with($with)
            ->where('order_group_id', $group)
            ->where('customer_id', $order->customer_id)
            ->where('is_guest', $order->is_guest)
            ->orderBy('id')->get();
    }

    /** SQL expression that maps an order row to its checkout group. */
    public function keySql(): string
    {
        $single = DB::connection()->getDriverName() === 'sqlite' ? "('single-' || orders.id)" : "CONCAT('single-', orders.id)";
        return "CASE WHEN orders.order_group_id IS NULL OR orders.order_group_id = '' OR orders.order_group_id = '".self::LEGACY_GROUP."' THEN {$single} ELSE orders.order_group_id END";
    }

    /**
     * Paginate one customer's order query by checkout. Each item is an object with
     * key, lead (oldest order = the number the customer sees) and orders (all of them).
     */
    public function paginate(Builder $filtered, int $customerId, string $direction, int $perPage, array $with = [], ?int $page = null): LengthAwarePaginator
    {
        $key = $this->keySql();
        $page = (clone $filtered)->toBase()
            ->selectRaw("{$key} as group_key, MAX(orders.id) as last_id")
            ->groupByRaw($key)
            ->orderBy('last_id', $direction === 'asc' ? 'asc' : 'desc')
            ->paginate($perPage, ['*'], 'page', $page)->withQueryString();

        $keys = collect($page->items())->pluck('group_key')->map(fn ($k) => (string) $k);
        $groupIds = $keys->reject(fn ($k) => str_starts_with($k, 'single-'))->values()->all();
        $singleIds = $keys->filter(fn ($k) => str_starts_with($k, 'single-'))->map(fn ($k) => (int) substr($k, 7))->values()->all();

        $orders = $keys->isEmpty() ? collect() : Order::query()->with($with)
            ->where('customer_id', $customerId)->where('is_guest', 0)
            ->where(fn ($q) => $q->whereIn('order_group_id', $groupIds ?: ['__none__'])->orWhereIn('id', $singleIds ?: [0]))
            ->orderBy('id')->get();
        $byKey = $orders->groupBy(fn (Order $order) => $this->key($order));

        $page->setCollection($keys->map(function (string $groupKey) use ($byKey) {
            $members = $byKey->get($groupKey, collect())->values();
            return (object) ['key' => $groupKey, 'lead' => $members->first(), 'orders' => $members];
        })->filter(fn ($group) => $group->lead)->values());
        return $page;
    }

    /**
     * Present a checkout as its lead order for API clients: the lead keeps its id, and
     * amounts, status and lines cover every vendor part. Response-only; never saved.
     */
    public function presentAsOne(Order $lead, Collection $orders): Order
    {
        if ($orders->count() > 1) {
            foreach (['order_amount', 'shipping_cost', 'discount_amount', 'extra_discount', 'total_tax_amount', 'refer_and_earn_discount'] as $field) {
                $lead->setAttribute($field, round($orders->sum(fn (Order $o) => (float) $o->getAttribute($field)), 3));
            }
            $lead->setAttribute('order_status', $this->status($orders));
            if ($lead->relationLoaded('details')) {
                $lead->setRelation('details', $orders->flatMap(fn (Order $o) => $o->relationLoaded('details') ? $o->details : collect())->values());
            }
        }
        $lead->setAttribute('group_order_ids', $orders->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
        $lead->setAttribute('shipment_count', $orders->count());
        return $lead;
    }

    /** Earliest stage among still-active orders, so the checkout never looks further along than it is. */
    public function status(Collection $orders): string
    {
        $active = $orders->reject(fn (Order $o) => in_array($o->order_status, ['canceled', 'failed', 'returned'], true));
        if ($active->isEmpty()) {
            return (string) $orders->first()?->order_status;
        }
        return (string) $active->sortBy(fn (Order $o) => self::STAGE_RANK[$o->order_status] ?? 0)->first()->order_status;
    }
}

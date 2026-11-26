<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
            $members = $this->forCustomer($byKey->get($groupKey, collect())->values());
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
        $lead->setAttribute('shipment_count', $this->customerShipments($orders)->count());
        return $lead;
    }

    /**
     * What the customer sees of a checkout. A vendor's cancellation or a redirect to another vendor is handled
     * by the administration and never shows: a vendor-canceled part (not refunded) looks like it is being
     * prepared, a part redirected to a new vendor looks like the same part, and a part whose products all
     * moved to another vendor is no separate shipment. Only in-memory attributes change; nothing is saved.
     */
    public function forCustomer(Collection $orders, bool $withForced = true): Collection
    {
        $ids = $orders->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (!$ids) return $orders;
        $refunded = Schema::hasTable('order_cancellation_settlements')
            ? DB::table('order_cancellation_settlements')->whereIn('operation_key', array_map(fn ($id) => 'customer:'.$id, $ids))
                ->pluck('order_id')->map(fn ($id) => (int) $id)->all() : [];
        $targets = Schema::hasTable('order_reassignment_transfers')
            ? DB::table('order_reassignment_transfers')->whereIn('target_order_id', $ids)->pluck('target_order_id')->map(fn ($id) => (int) $id)->all() : [];
        $communication = app(CustomerCommunicationService::class);
        foreach ($orders as $part) {
            $hidden = in_array((int) $part->id, $refunded, true) ? false
                : ($part->order_status === 'canceled' && $this->vendorStopped($part, $communication));
            if ($hidden || (in_array((int) $part->id, $targets, true) && in_array($part->order_status, ['pending', 'confirmed'], true))) {
                $part->setAttribute('order_status', 'processing');
                if ($part->relationLoaded('details')) {
                    $part->details->each(fn ($line) => $line->delivery_status === 'canceled' ? $line->setAttribute('delivery_status', 'pending') : null);
                }
            }
            $part->setAttribute('customer_moved_away', $this->movedAway($part));
        }
        // A status the administration forced from shipment tracking wins over the vendor's progress.
        return $withForced ? app(CustomerStatusOverrideService::class)->apply($orders) : $orders;
    }

    /** The parts the customer sees as shipments: a part whose products all moved to another vendor is not one. */
    public function customerShipments(Collection $orders): Collection
    {
        $shown = $orders->reject(fn (Order $part) => (bool) ($part->customer_moved_away ?? $this->movedAway($part)))->values();
        return $shown->isEmpty() ? $orders : $shown;
    }

    public function movedAway(Order $part): bool
    {
        if (!Schema::hasTable('order_reassignment_transfers')
            || !DB::table('order_reassignment_transfers')->where('source_order_id', $part->id)->exists()) return false;
        return $part->relationLoaded('details') ? $part->details->isEmpty() : !$part->details()->exists();
    }

    private function vendorStopped(Order $part, CustomerCommunicationService $communication): bool
    {
        if ($communication->canceledByVendor($part)) return true;
        if (!Schema::hasTable('vendor_fulfillment_requests')) return false;
        // A rejection or cancellation recorded on the vendor's fulfilment request.
        return DB::table('vendor_fulfillment_requests')->where('order_id', $part->id)->whereIn('status', ['rejected', 'canceled'])->exists()
            && !(Schema::hasTable('order_logistics_events') && in_array(DB::table('order_logistics_events')->where('order_id', $part->id)
                ->where('order_status', 'canceled')->orderByDesc('id')->value('actor_type'), ['customer', 'admin'], true));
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

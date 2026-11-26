<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The shipment tracking table: one row per customer order, with its real and customer-visible status. */
class ShipmentTrackingBoardService
{
    /** Same ladder as CustomerOrderGroupService::status(): the earliest active part wins; closed ones rank last. */
    private const RANKS = ['pending' => 1, 'confirmed' => 2, 'processing' => 3, 'out_for_delivery' => 4,
        'delivered' => 5, 'returned' => 6, 'failed' => 7, 'canceled' => 8];

    public function __construct(
        private readonly CustomerOrderGroupService $groups,
        private readonly CustomerStatusOverrideService $overrides,
    ) {
    }

    /** @return array{shipments: LengthAwarePaginator, counts: array<string, int>, forcedCount: int} */
    public function paginate(string $search, string $tab, bool $forcedOnly, int $perPage): array
    {
        $key = $this->groups->keySql();
        $forced = $this->overrides->effective();
        $forcedKeys = $forced
            ? Order::query()->whereIn('id', array_keys($forced))->get(['id', 'order_group_id'])
                ->map(fn (Order $order) => $this->groups->key($order))->unique()->values()->all()
            : [];

        $base = Order::query()->toBase();
        if ($search !== '') {
            $like = '%'.$search.'%';
            $matches = Order::query()->where(fn ($query) => $query
                ->where('id', ltrim($search, '#'))
                ->orWhere('shipment_reference', 'like', $like)
                ->orWhere('third_party_delivery_tracking_id', 'like', $like)
                ->orWhereHas('customer', fn ($customer) => $customer->where('phone', 'like', $like)
                    ->orWhere('f_name', 'like', $like)->orWhere('l_name', 'like', $like)))
                ->get(['id', 'order_group_id'])->map(fn (Order $order) => $this->groups->key($order))->unique()->values()->all();
            $base->whereIn(DB::raw($key), $matches ?: ['__none__']);
        }
        if ($forcedOnly) $base->whereIn(DB::raw($key), $forcedKeys ?: ['__none__']);

        // The tabs follow what the customer sees: a forced status replaces the real one.
        $cases = '';
        foreach (collect($forced)->groupBy(fn (array $row) => $row['status'], true) as $status => $rows) {
            $ids = implode(',', array_map('intval', $rows->keys()->all()));
            $cases .= " WHEN orders.id IN ({$ids}) THEN ".self::RANKS[$status];
        }
        foreach (self::RANKS as $status => $rank) {
            $cases .= " WHEN orders.order_status = '{$status}' THEN {$rank}";
        }
        $grouped = $base->selectRaw("{$key} as group_key, MAX(orders.id) as last_id, MIN(CASE{$cases} ELSE 1 END) as stage")
            ->groupByRaw($key);

        $byRank = DB::query()->fromSub(clone $grouped, 'board')->selectRaw('stage, COUNT(*) as total')->groupBy('stage')->pluck('total', 'stage');
        $counts = ['all' => (int) $byRank->sum(), 'closed' => 0];
        foreach (self::RANKS as $status => $rank) {
            if ($rank <= 5) $counts[$status] = (int) ($byRank[$rank] ?? 0);
            else $counts['closed'] += (int) ($byRank[$rank] ?? 0);
        }

        $page = DB::query()->fromSub($grouped, 'board')
            ->when($tab === 'closed', fn ($query) => $query->where('stage', '>', 5))
            ->when(isset(self::RANKS[$tab]), fn ($query) => $query->where('stage', self::RANKS[$tab]))
            ->orderByDesc('last_id')->paginate($perPage)->withQueryString();

        $page->setCollection($this->rows(collect($page->items())->map(fn ($item) => (string) $item->group_key)->all(), $forced));

        return ['shipments' => $page, 'counts' => $counts, 'forcedCount' => count($forcedKeys)];
    }

    private function rows(array $keys, array $forced): Collection
    {
        if (!$keys) return collect();
        $singles = collect($keys)->filter(fn ($key) => str_starts_with($key, 'single-'))->map(fn ($key) => (int) substr($key, 7))->all();
        $grouped = collect($keys)->reject(fn ($key) => str_starts_with($key, 'single-'))->all();
        $orders = Order::query()->with(['customer:id,f_name,l_name,phone', 'details', 'seller.shop'])
            ->where(fn ($query) => $query->whereIn('order_group_id', $grouped ?: ['__none__'])->orWhereIn('id', $singles ?: [0]))
            ->orderBy('id')->get()->groupBy(fn (Order $order) => $this->groups->key($order));

        return collect($keys)->map(function (string $key) use ($orders, $forced) {
            $parts = $orders->get($key);
            if (!$parts) return null;
            // Keep the real statuses before the customer presentation changes them in memory.
            $real = $parts->mapWithKeys(fn (Order $part) => [(int) $part->id => (string) $part->order_status])->all();
            $visible = $this->groups->customerShipments($this->groups->forCustomer($parts))->values();
            $active = $visible->filter(fn (Order $part) => isset($forced[(int) $part->id]));

            return (object) [
                'lead' => $parts->first(),
                'parts' => $visible,
                'realStatuses' => $real,
                'shownStatus' => $this->groups->status($visible),
                'forcedAt' => $active->map(fn (Order $part) => $forced[(int) $part->id]['at'])->max(),
                'isForced' => $active->isNotEmpty(),
                'canChange' => $active->isNotEmpty() || $visible->contains(fn (Order $part) => !$part->customer_moved_away
                    && !in_array($part->order_status, CustomerStatusOverrideService::FINAL, true)),
            ];
        })->filter()->values();
    }
}

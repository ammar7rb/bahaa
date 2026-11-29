<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderLogisticsEvent;
use App\Traits\PushNotificationTrait;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The administration can force the status the customer sees for an order.
 * Only the presentation changes: the real order status, the vendor's execution,
 * stock and money are never touched. The choice is kept in the logistics ledger
 * (no schema change) and ends by itself once the order is really delivered or closed.
 */
class CustomerStatusOverrideService
{
    use PushNotificationTrait;

    public const EVENT = 'customer_status_override';

    /** Statuses the administration may show, in delivery order. */
    public const STATUSES = [
        'pending' => 'قيد المراجعة',
        'confirmed' => 'تم تأكيد الطلب',
        'processing' => 'جاري التجهيز',
        'out_for_delivery' => 'جاري الشحن',
        'delivered' => 'تم التسليم',
    ];

    /** A real status in this list always wins over a forced one. */
    public const FINAL = ['delivered', 'canceled', 'returned', 'failed'];

    /** @return array<int, array{status: string, at: mixed}> forced status per order id */
    public function activeFor(array $orderIds): array
    {
        if (!$orderIds || !$this->available()) return [];
        return $this->read(OrderLogisticsEvent::query()->whereIn('order_id', $orderIds));
    }

    /** @return array<int, array{status: string, at: mixed}> every forced status still in effect */
    public function allActive(): array
    {
        return $this->available() ? $this->read(OrderLogisticsEvent::query()) : [];
    }

    /**
     * Forced statuses still in effect. A part its vendor canceled still looks open to the
     * customer, so "closed" is judged on what the customer would see without the forced value.
     *
     * @return array<int, array{status: string, at: mixed}>
     */
    public function effective(?array $orderIds = null): array
    {
        $active = $orderIds === null ? $this->allActive() : $this->activeFor($orderIds);
        if (!$active) return [];
        $natural = app(CustomerOrderGroupService::class)->forCustomer(
            Order::query()->whereIn('id', array_keys($active))->get(), withForced: false);
        $open = $natural->reject(fn (Order $order) => in_array($order->order_status, self::FINAL, true))
            ->map(fn (Order $order) => (int) $order->id)->all();
        return array_intersect_key($active, array_flip($open));
    }

    /** Shows the forced status on already loaded orders. Presentation only. */
    public function apply(Collection $orders): Collection
    {
        $active = $this->activeFor($orders->map(fn ($order) => (int) $order->id)->all());
        foreach ($orders as $order) {
            $forced = $active[(int) $order->id] ?? null;
            if (!$forced || in_array($order->order_status, self::FINAL, true)) continue;
            $order->setAttribute('order_status', $forced['status']);
            // Never dirty: a later save() of this model must not write the forced value.
            $order->syncOriginalAttribute('order_status');
        }
        return $orders;
    }

    /**
     * Forces (or, with null, releases) the status of the whole checkout as the
     * customer sees it, then tells the customer once.
     *
     * @return string the status the customer sees now
     */
    public function change(Order $order, ?string $status, int $adminId, ?string $note = null): string
    {
        if ($status !== null && !isset(self::STATUSES[$status])) throw new DomainException('الحالة المختارة غير متاحة.');
        if (!$this->available()) throw new DomainException('سجل الشحن غير متاح على قاعدة البيانات.');
        $groups = app(CustomerOrderGroupService::class);

        [$lead, $shown, $eventId] = DB::transaction(function () use ($order, $status, $adminId, $note, $groups) {
            Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $ids = $groups->siblings(Order::query()->findOrFail($order->id))->pluck('id')->all();
            $load = fn () => Order::query()->with('details')->whereIn('id', $ids)->orderBy('id')->get();

            // What the customer would see without any forced status.
            $natural = $groups->forCustomer($load(), withForced: false)->keyBy('id');
            $current = $groups->forCustomer($load())->keyBy('id');
            $active = $this->activeFor($ids);
            $targets = $natural->filter(function (Order $part) use ($status, $current, $active) {
                if ($part->customer_moved_away || in_array($part->order_status, self::FINAL, true)) return false;
                return $status === null ? isset($active[(int) $part->id]) : $current[$part->id]->order_status !== $status;
            });
            if ($targets->isEmpty()) {
                throw new DomainException($status === null
                    ? 'الطلب ماشي على الحالة التلقائية بالفعل.'
                    : 'العميل شايف الحالة دي بالفعل، أو الطلب اتقفل ومينفعش تغيّرها.');
            }

            $eventId = null;
            foreach ($targets as $part) {
                $visible = $status ?? $part->order_status;
                $real = Order::query()->findOrFail($part->id);
                app(OrderLogisticsService::class)->record($real, self::EVENT, 'admin', $adminId, $note, $real->shipping_responsible_party, [
                    // The visible value, never the hidden real one: a vendor cancellation stays hidden.
                    'order_status' => $visible,
                    'previous_order_status' => $current[$part->id]->order_status,
                    'metadata' => ['customer_status' => $status, 'order_status' => $real->order_status],
                ]);
                $eventId = (int) OrderLogisticsEvent::query()->where('order_id', $part->id)->max('id');
            }

            $after = $groups->forCustomer($load());
            return [$after->first(), $groups->status($groups->customerShipments($after)), $eventId];
        });

        $this->tellCustomer($lead, $shown, (int) $eventId);
        return $shown;
    }

    private function tellCustomer(Order $lead, string $status, int $eventId): void
    {
        if ($lead->is_guest || !$lead->customer_id) return;
        // The customer reads the approved stage names (CustomerOrderStage), whatever the admin list calls them.
        $text = 'حالة طلبك: '.\App\Support\CustomerOrderStage::label(\App\Support\CustomerOrderStage::fromStatus($status), 'ar');
        try {
            app(CustomerCommunicationService::class)->recordForcedStatus((int) $lead->customer_id, (int) $lead->id, $eventId, $text);
            $customer = $lead->customer()->first();
            if ($customer?->cm_firebase_token) {
                $this->sendPushNotificationToDevice($customer->cm_firebase_token, [
                    'title' => 'تحديث الطلب #'.$lead->id, 'description' => $text, 'order_id' => $lead->id,
                    'order_details_id' => '', 'image' => '', 'type' => 'order', 'message_key' => $status,
                ]);
            }
        } catch (\Throwable $exception) {
            // The status is already saved; a notification failure must not undo it.
            report($exception);
        }
    }

    private function read($query): array
    {
        $latest = [];
        foreach ($query->where('event_type', self::EVENT)->orderBy('id')->get(['order_id', 'metadata', 'created_at']) as $event) {
            $metadata = is_array($event->metadata) ? $event->metadata : (json_decode((string) $event->metadata, true) ?: []);
            $latest[(int) $event->order_id] = ['status' => $metadata['customer_status'] ?? null, 'at' => $event->created_at];
        }
        return array_filter($latest, fn (array $row) => isset(self::STATUSES[$row['status'] ?? '']));
    }

    private function available(): bool
    {
        return Schema::hasTable('order_logistics_events')
            && Schema::hasColumn('order_logistics_events', 'event_type')
            && Schema::hasColumn('order_logistics_events', 'metadata');
    }
}

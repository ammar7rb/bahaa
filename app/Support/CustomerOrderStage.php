<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The order stages the customer sees, in one place for the website and the app.
 * Owner's decision (2026-11-29): «قيد المراجعة ← جاري التجهيز ← جاهز للشحن ← في الطريق للتسليم ← تم التسليم».
 *
 * The stage comes from the status the customer is shown (after CustomerOrderGroupService::forCustomer and
 * CustomerStatusOverrideService::apply). «جاهز للشحن» is a processing order whose vendor parts are all ready.
 */
final class CustomerOrderStage
{
    public const STEPS = ['review', 'preparing', 'ready', 'on_the_way', 'delivered'];

    private const LABELS = [
        'ar' => [
            'review' => 'قيد المراجعة', 'preparing' => 'جاري التجهيز', 'ready' => 'جاهز للشحن',
            'on_the_way' => 'في الطريق للتسليم', 'delivered' => 'تم التسليم',
            'canceled' => 'ملغي', 'returned' => 'تم الإرجاع', 'failed' => 'تعذر التسليم',
        ],
        'en' => [
            'review' => 'Under review', 'preparing' => 'Being prepared', 'ready' => 'Ready to ship',
            'on_the_way' => 'On the way', 'delivered' => 'Delivered',
            'canceled' => 'Canceled', 'returned' => 'Returned', 'failed' => 'Delivery failed',
        ],
    ];

    public static function fromStatus(?string $status, bool $readyToShip = false): string
    {
        return match ($status) {
            'pending', 'confirmed' => 'review',
            'processing' => $readyToShip ? 'ready' : 'preparing',
            'out_for_delivery' => 'on_the_way',
            'delivered' => 'delivered',
            'canceled', 'returned', 'failed' => $status,
            default => 'review',
        };
    }

    public static function label(string $stage, ?string $locale = null): string
    {
        $locale = strtolower($locale ?? app()->getLocale());
        $locale = $locale === 'sa' || str_starts_with($locale, 'ar') ? 'ar' : 'en';

        return self::LABELS[$locale][$stage] ?? self::LABELS[$locale]['review'];
    }

    /** The five steps with where the order stands; empty for a canceled, returned or failed order. */
    public static function steps(string $stage, ?string $locale = null): array
    {
        $position = array_search($stage, self::STEPS, true);
        if ($position === false) return [];

        return array_map(fn (string $key, int $index) => [
            'key' => $key,
            'label' => self::label($key, $locale),
            'done' => $index < $position || $key === 'delivered' && $stage === 'delivered',
            'current' => $index === $position,
        ], self::STEPS, array_keys(self::STEPS));
    }

    /**
     * The stage of a checkout (or one shipment) the website shows: pass the parts and the status already
     * worked out for the customer (CustomerOrderGroupService::status).
     *
     * @return array{stage: string, label: string, steps: array}
     */
    public static function ofGroup(iterable $orders, ?string $status, ?string $locale = null): array
    {
        $ids = collect($orders)->map(fn ($order) => (int) data_get($order, 'id'))->filter()->values()->all();
        $stage = self::fromStatus($status, $status === 'processing' && self::partsReady($ids));

        return ['stage' => $stage, 'label' => self::label($stage, $locale), 'steps' => self::steps($stage, $locale)];
    }

    /** Adds customer_status, customer_status_label and tracking_steps to an order shown to its customer. */
    public static function attach(Model $order, ?string $locale = null): Model
    {
        $ids = $order->getAttribute('group_order_ids') ?: [(int) $order->getKey()];
        $stage = self::fromStatus($order->getAttribute('order_status'),
            $order->getAttribute('order_status') === 'processing' && self::partsReady($ids));
        $order->setAttribute('customer_status', $stage);
        $order->setAttribute('customer_status_label', self::label($stage, $locale));
        $order->setAttribute('tracking_steps', self::steps($stage, $locale));

        return $order;
    }

    /** True when every vendor part of the checkout reached «ready» or later (VendorFulfillmentDecisionService). */
    private static function partsReady(array $orderIds): bool
    {
        if (!$orderIds || !Schema::hasTable('vendor_fulfillment_requests')) return false;
        $parts = DB::table('vendor_fulfillment_requests')->whereIn('order_id', $orderIds)
            ->whereNotIn('status', ['rejected', 'canceled', 'reassigned'])->pluck('status');

        return $parts->isNotEmpty() && $parts->every(fn ($status) => in_array($status, ['ready', 'shipping', 'delivered'], true));
    }
}

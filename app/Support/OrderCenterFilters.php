<?php

namespace App\Support;

class OrderCenterFilters
{
    /**
     * Admin order center groups, in the order the business follows an order:
     * review (registered + guest checkouts) → sent → accepted / suspended (no answer in 24h) → canceled / completed.
     */
    public const OPTIONS = [
        'all' => ['كل الطلبات', 'fi-rr-shopping-cart'],
        'awaiting_admin' => ['طلبات نشطة', 'fi-rr-search'],
        'sent_to_vendor' => ['طلبات مرسلة', 'fi-rr-paper-plane'],
        'accepted' => ['طلبات مقبولة', 'fi-rr-check'],
        'overdue' => ['طلبات معلقة', 'fi-rr-hourglass-end'],
        'canceled' => ['طلبات ملغاة', 'fi-rr-cross-circle'],
        'completed' => ['مكتملة', 'fi-rr-check-circle'],
    ];

    public static function normalize(mixed $queue): string
    {
        if (!is_string($queue)) return 'all';
        $queue = ['guests'=>'awaiting_admin','waiting_vendor'=>'sent_to_vendor','active'=>'accepted',
            'processing'=>'accepted','out_for_delivery'=>'accepted','stopped'=>'canceled','rejected'=>'canceled',
            'returned'=>'canceled','failed'=>'canceled','history'=>'completed'][$queue] ?? $queue;
        return array_key_exists($queue, self::OPTIONS) ? $queue : 'all';
    }
}

<?php

namespace App\Listeners;

use App\Events\OrderStatusEvent;
use App\Traits\PushNotificationTrait;

class OrderStatusListener
{
    use PushNotificationTrait;

    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(OrderStatusEvent $event): void
    {
        if ($event->type === 'customer') {
            $communication = app(\App\Services\CustomerCommunicationService::class);
            // No in-app notice and no push when the vendor canceled: the administration handles it silently.
            if ($event->key === 'canceled' && $communication->canceledByVendor($event->order)) return;
            $communication->recordOrderStatus($event->order);
        }
        $this->sendNotification($event);
    }

    private function sendNotification(OrderStatusEvent $event): void
    {
        $key = $event->key;
        $type = $event->type;
        $order = $event->order;
        $this->sendOrderNotification(key: $key, type: $type, order: $order);
    }
}

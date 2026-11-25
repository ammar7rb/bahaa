<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\CustomerCommunicationService;

class NotificationCenterController extends Controller
{
    public function index(CustomerCommunicationService $service)
    {
        $customerId = (int) auth('customer')->id();
        abort_unless($customerId, 401);
        $page = $service->notifications($customerId)->paginate(20);
        // Opening the list reads what is on it: the badge goes down, and the
        // ones that were new keep a "جديد" mark on this visit only.
        $newIds = $service->markNotificationsSeen($customerId, $page->pluck('id')->all());
        $notifications = $page->through(fn ($notice) => $service->notificationItem($notice, $customerId)
            + ['is_new' => in_array((int) $notice->id, $newIds, true)]);
        return view('customer-account.notifications', compact('notifications'));
    }

    /** One notification in full; opening it marks it seen. */
    public function show(int $notification, CustomerCommunicationService $service)
    {
        $customerId = (int) auth('customer')->id();
        abort_unless($customerId, 401);
        $notice = $service->notifications($customerId)->whereKey($notification)->firstOrFail();
        $service->markNotificationsSeen($customerId, [$notice->id]);
        $item = $service->notificationItem($notice, $customerId);
        return view('customer-account.notification-show', compact('item'));
    }
}

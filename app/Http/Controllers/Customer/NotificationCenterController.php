<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\CustomerCommunicationService;

class NotificationCenterController extends Controller
{
    public function index(CustomerCommunicationService $service)
    {
        $customerId = auth('customer')->id();
        abort_unless($customerId, 401);
        $notifications = $service->notifications((int) $customerId)->paginate(20)
            ->through(fn ($notice) => $service->notificationItem($notice, (int) $customerId));
        return view('customer-account.notifications', compact('notifications'));
    }
}

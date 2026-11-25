<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\NotificationSeen;
use Carbon\Carbon;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function list(Request $request): array
    {
        // "Seen" is per customer: one customer opening a shared notice does not read it for others.
        $customerId = (int) auth('api')->id();
        $seenByMe = fn ($query) => $query->where('user_id', $customerId);
        $notification_data = Notification::active()->forCustomer($customerId)->where(['sent_to' => 'customer']);
        $notification = (clone $notification_data)->with(['notificationSeenBy' => $seenByMe])
            ->latest()->paginate($request['limit'], ['*'], 'page', $request['offset']);

        return [
            'total_size' => $notification->total(),
            'limit' => (int)$request['limit'],
            'offset' => (int)$request['offset'],
            'new_notification' => (clone $notification_data)->whereDoesntHave('notificationSeenBy', $seenByMe)->count(),
            'notification' => $notification->items()
        ];
    }

    public function notification_seen(Request $request): array
    {
        $user = $request->user();
        Notification::active()->forCustomer($user->id)->where('sent_to','customer')->findOrFail($request->id);
        NotificationSeen::updateOrInsert(['user_id' => $user->id, 'notification_id' => $request->id], [
            'created_at' => Carbon::now(),
        ]);

        $notification_count = Notification::active()
            ->forCustomer($user->id)
            ->where('sent_to', 'customer')
            ->whereDoesntHave('notificationSeenBy', fn ($query) => $query->where('user_id', $user->id))
            ->count();

        return [
            'notification_count' => $notification_count,
        ];
    }
}

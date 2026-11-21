<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Services\CustomerOrderGroupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderCancellationRequestController extends Controller
{
    private const CANCELLABLE = ['pending', 'confirmed', 'processing', 'out_for_delivery'];

    public function store(Request $request, ?int $id = null)
    {
        $api = $request->is('api/*');
        $customerId = $api ? $request->user('api')->id : auth('customer')->id();
        $orderId = $id ?? $request->validate(['order_id' => 'required|integer|min:1'])['order_id'];

        DB::transaction(function () use ($customerId, $orderId) {
            $order = Order::where('customer_id', $customerId)->where('is_guest', 0)->findOrFail($orderId);
            // A checkout split between vendors is one order for the customer: cancel all of it.
            $ids = app(CustomerOrderGroupService::class)->siblings($order)->pluck('id');
            $orders = Order::whereIn('id', $ids)->where('customer_id', $customerId)->orderBy('id')->lockForUpdate()->get();
            if ($orders->contains(fn (Order $o) => $o->customer_cancel_request_status === 'pending')
                && $orders->every(fn (Order $o) => $o->customer_cancel_request_status === 'pending' || !in_array($o->order_status, self::CANCELLABLE, true))) {
                return;
            }
            $eligible = $orders->filter(fn (Order $o) => !$o->customer_cancel_request_status && in_array($o->order_status, self::CANCELLABLE, true));
            if ($eligible->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'لا يمكن إلغاء هذا الطلب حاليًا.']);
            }

            $number = $orders->first()->id;
            $related = $eligible->pluck('id')->map(fn ($id) => '#'.$id)->implode('، ');
            SupportTicket::create([
                'customer_id' => $customerId,
                'subject' => 'إلغاء الطلب #'.$number,
                'description' => 'طلب العميل إلغاء الطلب #'.$number.($eligible->count() > 1 ? ' بكل شحناته ('.$related.')' : '').'. راجع تفاصيل الطلب لاتخاذ القرار.',
                'type' => 'problem_report',
                'priority' => 'normal',
                'status' => 'open',
                'attachment' => [],
            ]);
            Order::whereIn('id', $eligible->pluck('id'))->update(['customer_cancel_request_status' => 'pending']);
        });

        $message = 'تم إرسال طلب إلغاء الطلب إلى الإدارة للمراجعة.';
        return $api ? response()->json(['message' => $message]) : back()->with('customer_cancel_message', $message);
    }
}

@php
    $cancelOrders = $groupOrders ?? collect([$order]);
    $cancelActive = $cancelOrders->filter(fn ($o) => in_array($o->order_status, ['pending', 'confirmed', 'processing', 'out_for_delivery'], true));
    $cancelPending = $cancelActive->isNotEmpty() && $cancelActive->every(fn ($o) => $o->customer_cancel_request_status === 'pending');
    $cancelRejected = $cancelActive->contains(fn ($o) => $o->customer_cancel_request_status === 'rejected');
    $cancelForPackage = (bool) ($state['can_cancel_for_package'] ?? false);
@endphp
@if($cancelActive->isNotEmpty())
    @if($cancelPending)
        <p class="customer-order-cancel-note" role="status">طلب الإلغاء قيد مراجعة الإدارة.</p>
    @elseif($cancelRejected && !$cancelActive->contains(fn ($o) => !$o->customer_cancel_request_status))
        <p class="customer-order-cancel-note">تم رفض طلب الإلغاء. يجري استكمال الطلب.</p>
    @else
        <form class="customer-order-cancel" method="post"
              action="{{ $cancelForPackage ? route('customer.order.package-cancellation', $order->id) : route('customer.order.cancellation', $order->id) }}"
              onsubmit="return confirm('{{ $cancelForPackage ? 'تأكيد إلغاء الطلب بالكامل وطلب رد المبلغ؟' : 'تأكيد إلغاء الطلب بالكامل؟' }}')">
            @csrf
            <button class="btn btn-outline-danger" type="submit">إلغاء الطلب</button>
        </form>
    @endif
@endif

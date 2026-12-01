@php
    $cancelOrders = $groupOrders ?? collect([$order]);
    $cancelActive = $cancelOrders->filter(fn ($o) => in_array($o->order_status, ['pending', 'confirmed', 'processing', 'out_for_delivery'], true));
    $cancelPending = $cancelActive->isNotEmpty() && $cancelActive->every(fn ($o) => $o->customer_cancel_request_status === 'pending');
    $cancelRejected = $cancelActive->contains(fn ($o) => $o->customer_cancel_request_status === 'rejected');
    $cancelForPackage = (bool) ($state['can_cancel_for_package'] ?? false);
    // Products already delivered (or closed) are not part of the cancel request.
    $cancelDone = $cancelOrders->filter(fn ($o) => !in_array($o->order_status, ['pending', 'confirmed', 'processing', 'out_for_delivery'], true));
    $cancelDoneNames = $cancelDone->flatMap(fn ($o) => $o->details)->map(fn ($line) => $line->productAllStatus?->name ?? (json_decode($line->product_details ?? '{}', true)['name'] ?? 'منتج'))->implode('، ');
    $cancelPartial = $cancelDone->isNotEmpty() && $cancelActive->isNotEmpty();
@endphp
@if($cancelActive->isNotEmpty())
    @if($cancelPending)
        <p class="customer-order-cancel-note" role="status">{{ $cancelDone->isNotEmpty() ? 'طلب إلغاء المنتجات اللي لسه ما اتسلمتش قيد مراجعة الإدارة.' : orderUiText('customer.order_cancel_pending') }}</p>
    @elseif($cancelRejected && !$cancelActive->contains(fn ($o) => !$o->customer_cancel_request_status))
        <p class="customer-order-cancel-note">{{ orderUiText('customer.order_cancel_rejected') }}</p>
    @else
        <form class="customer-order-cancel" method="post"
              action="{{ $cancelForPackage ? route('customer.order.package-cancellation', $order->id) : route('customer.order.cancellation', $order->id) }}"
              onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ $cancelPartial ? 'جزء من الطلب ('.$cancelDoneNames.') تم تسليمه ومش هيتلغي. هيتبعت طلب إلغاء لباقي المنتجات للإدارة. متأكد؟' : ($cancelForPackage ? 'تأكيد إلغاء الطلب بالكامل وطلب رد المبلغ؟' : 'تأكيد إلغاء الطلب بالكامل؟') }}">
            @csrf
            <button class="btn btn-outline-danger" type="submit">{{ $cancelPartial ? 'إلغاء باقي المنتجات' : 'إلغاء الطلب' }}</button>
            @if($cancelPartial)<small class="d-block text-muted mt-1">{{ $cancelDoneNames }} تم تسليمه، والإلغاء هيكون للمنتجات اللي لسه ما وصلتش.</small>@endif
        </form>
    @endif
@endif

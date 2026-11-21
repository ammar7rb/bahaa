@php
    $paymentPresentation = $paymentPresentation ?? app(\App\Services\OrderPaymentSummaryService::class)->forCustomerDetails($order);
    $paymentState = $paymentPresentation['status'];
    $paymentTone = match ($paymentState) {
        'paid', 'refunded', 'partially_refunded' => 'good',
        'payment_rejected' => 'danger',
        default => 'waiting',
    };
@endphp
<section class="care-order-summary" aria-labelledby="care-order-title">
    <header class="care-order-summary__head">
        <div>
            <time datetime="{{ $order->created_at?->toIso8601String() }}">{{ $order->created_at?->format('Y/m/d') }}</time>
            <h1 id="care-order-title" aria-label="{{ orderUiText('order_number', ['id' => $order->id]) }}">{{ orderUiText('order_number_label') }} <bdi dir="ltr">#{{ $order->id }}</bdi></h1>
        </div>
        <div class="care-order-summary__amount">
            <span>{{ orderUiText('order_total') }}</span>
            <strong><bdi>{{ formatOrderMoney($order->order_amount) }}</bdi></strong>
        </div>
    </header>
    <dl class="care-order-summary__facts">
        <div><dt>{{ orderUiText('order_status') }}</dt><dd>{{ orderUiLabel('states', $order->order_status) }}</dd></div>
        <div><dt>{{ orderUiText('payment_status') }}</dt><dd><span class="care-order-summary__status care-order-summary__status--{{ $paymentTone }}">{{ orderUiLabel('states', $paymentState) }}</span></dd></div>
        <div><dt>{{ orderUiText('payment_method') }}</dt><dd>{{ customerOrderPaymentMethod($order) }}</dd></div>
        @if($paymentPresentation['refunded_amount'] > 0)
            <div><dt>{{ orderUiText('refund_amount') }}</dt><dd><bdi>{{ formatOrderMoney($paymentPresentation['refunded_amount']) }}</bdi></dd></div>
        @endif
    </dl>
</section>

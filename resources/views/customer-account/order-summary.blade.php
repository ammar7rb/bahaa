{{-- Every order tab (details, tracking, vendor, reviews, delivery) renders this summary; compute the payment view when the tab controller did not pass it. --}}
@php($paymentPresentation = $paymentPresentation ?? app(\App\Services\OrderPaymentSummaryService::class)->forCustomerDetails($order))
<section class="customer-order-overview border rounded-3 p-3 p-lg-4 mb-3 bg-light" aria-labelledby="customer-order-overview">
    <h1 id="customer-order-overview" class="h4 fw-bold mb-3">{{ orderUiText('order_number', ['id' => $order->id]) }}</h1>
    <dl class="row g-3 mb-0">
        <div class="col-6 col-md"><dt>{{ orderUiText('order_status') }}</dt><dd class="mb-0 fw-semibold">{{ \App\Support\CustomerOrderStage::ofGroup([$order], $order->order_status)['label'] }}</dd></div>
        <div class="col-6 col-md"><dt>{{ orderUiText('payment_status') }}</dt><dd class="mb-0"><span class="badge text-wrap {{ in_array($paymentPresentation['status'], ['paid','refunded','partially_refunded'], true) ? 'badge-success' : 'badge-warning' }}">{{ orderUiLabel('states', $paymentPresentation['status']) }}</span></dd></div>
        <div class="col-6 col-md"><dt>{{ orderUiText('payment_method') }}</dt><dd class="mb-0 fw-semibold">{{ customerOrderPaymentMethod($order) }}</dd></div>
        <div class="col-6 col-md"><dt>{{ orderUiText('order_total') }}</dt><dd class="mb-0 fw-semibold"><bdi>{{ formatOrderMoney($order->order_amount) }}</bdi></dd></div>
        @if($paymentPresentation['refunded_amount'] > 0)
            <div class="col-6 col-md"><dt>{{ orderUiText('refund_amount') }}</dt><dd class="mb-0 fw-semibold"><bdi>{{ formatOrderMoney($paymentPresentation['refunded_amount']) }}</bdi></dd></div>
        @endif
    </dl>
</section>

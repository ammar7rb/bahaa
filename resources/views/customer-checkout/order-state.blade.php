@if($order->order_status === 'delivered')
    <div class="alert alert-success" role="status" dir="auto">{{ orderUiLabel('states', 'delivered') }}</div>
@endif
@if($order->customer_checkout_operation_id && in_array($order->order_status, ['pending','confirmed','processing'], true))
    @php($purchaseState = app(\App\Services\CustomerPurchaseEligibilityService::class)->orderPayload($order))
    @if($purchaseState['stage'] !== 'payment_under_review')
    <div class="alert {{ $purchaseState['stage'] === 'ready_for_fulfillment' ? 'alert-success' : 'alert-warning' }} d-flex flex-wrap justify-content-between align-items-center gap-2" dir="auto" role="status">
        <span class="d-inline-flex align-items-center gap-2">@if(str_starts_with((string) $purchaseState['stage'], 'waiting_for'))<i class="bi bi-exclamation-triangle-fill text-warning" aria-hidden="true"></i>@endif{{ orderUiLabel('checkout_stages', $purchaseState['stage']) }}</span>
        @include('customer-checkout.next-action')
        @if(($purchaseState['can_cancel_for_package'] ?? false) && !($hideLegacyCancel ?? false))
            <form method="post" action="{{ route('customer.order.package-cancellation', $order->id) }}" data-confirm="{{ orderUiText('confirm_cancel_and_refund') }}" onsubmit="return confirm(this.dataset.confirm)">@csrf<button class="btn btn-outline-danger" type="submit">{{ orderUiText('cancel_and_refund') }}</button></form>
        @endif
    </div>
    @endif
@endif
@if(!($hideLegacyCancel ?? false) && $order->payment_status === 'paid' && in_array($order->order_status, ['pending','confirmed','processing'], true) && !$order->shipment_reference && !$order->third_party_delivery_tracking_id && $order->customer_cancel_request_status !== 'pending' && !($purchaseState['can_cancel_for_package'] ?? false))
    <form method="post" action="{{ route('customer.order.paid-cancellation', $order->id) }}" class="card p-3 mb-3" dir="auto" data-confirm="{{ orderUiText('confirm_cancel_review') }}" onsubmit="return confirm(this.dataset.confirm)">
        @csrf
        <label for="paid-cancel-reason-{{ $order->id }}">{{ orderUiText('cancel_reason') }}</label>
        <textarea id="paid-cancel-reason-{{ $order->id }}" name="reason" class="form-control mb-2" required minlength="5" maxlength="2000">{{ old('reason') }}</textarea>
        @error('reason')<div class="text-danger">{{ $message }}</div>@enderror
        <button class="btn btn-outline-danger" type="submit">{{ orderUiText('cancel_review') }}</button>
    </form>
@endif

@if($order->customer_checkout_operation_id && $order->payment_status !== 'paid' && $order->activation_status === 'offline_payment_rejected' && !in_array($order->order_status, ['canceled','failed','returned','delivered'], true))
    <section class="card p-3 mb-3" dir="auto">
        <h3 class="h5">{{ orderUiText('retry_title') }}</h3>
        <p>{{ orderUiText('retry_description') }}</p>
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <form method="post" enctype="multipart/form-data" action="{{ route('customer.order.payment-retry', $order->id) }}" data-checkout-onboarding-form>
            @csrf<input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="transfer_schema" value="sender_v2">
            <label for="retry-amount-{{ $order->id }}">{{ orderUiText('order_total') }}</label><input id="retry-amount-{{ $order->id }}" class="form-control fs-16 mb-3" readonly value="{{ webCurrencyConverter($order->order_amount) }}">
            <label for="retry-phone-{{ $order->id }}">{{ orderUiText('payment_fields.sender_phone') }}</label><input id="retry-phone-{{ $order->id }}" class="form-control fs-16 mb-3" name="sender_phone" type="tel" dir="ltr" required maxlength="40" value="{{ old('sender_phone') }}">
            <label for="retry-name-{{ $order->id }}">{{ orderUiText('payment_fields.sender_name') }} <span class="text-muted">(اختياري)</span></label><input id="retry-name-{{ $order->id }}" class="form-control fs-16 mb-3" name="sender_name" maxlength="150" value="{{ old('sender_name') }}">
            <label for="retry-proof-{{ $order->id }}">{{ orderUiText('payment_fields.payment_screenshot') }}</label><input class="form-control fs-16 mb-3" type="file" id="retry-proof-{{ $order->id }}" name="payment_proof" required accept="image/jpeg,image/png,image/webp">
            <button class="btn btn-primary" type="submit" data-loading-label="{{ orderUiText('retry_sending') }}">{{ orderUiText('retry_submit') }}</button>
            <p class="small mt-2 mb-0" data-checkout-form-status role="status" aria-live="polite"></p>
        </form>
    </section>
@endif
@if(session('payment_retry_message'))<div class="alert alert-success" role="status">{{ session('payment_retry_message') }}</div>@endif
@once
@push('script')<script src="{{ asset('assets/front-end/js/checkout-onboarding.js') }}" defer></script>@endpush
@endonce

@if(session('customer_cancel_message'))<div class="alert alert-success" role="status">{{ session('customer_cancel_message') }}</div>@endif
@if($order->order_status === 'canceled' && $order->customer_cancel_request_status === 'pending' && !$order->customer_checkout_operation_id)
    <div class="alert alert-info" dir="auto" role="status">{{ orderUiText('cancel_waiting') }}</div>
@endif
@if($order->customer_checkout_operation_id && $order->order_status === 'canceled')
    @php($refundState = app(\App\Services\CustomerPurchaseEligibilityService::class)->orderPayload($order)['package_refund'] ?? null)
    @if($refundState)<div class="alert alert-info">{{ $refundState['status'] === 'completed' ? orderUiLabel('states', 'refunded') : orderUiText('refund_waiting') }}</div>@endif
@endif

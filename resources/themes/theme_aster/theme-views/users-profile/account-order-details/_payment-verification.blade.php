@php
    $paymentInfo = (array) $order->offlinePayments?->payment_info;
    $receiptUrl = customerOrderPaymentProof($paymentInfo) ? route('customer.order.payment-proof', $order->id) : null;
    $icons = ['sender_phone' => 'telephone', 'sender_wallet_or_phone' => 'telephone', 'sender_identifier' => 'person-badge',
        'sender_name' => 'person', 'payment_reference' => 'hash', 'transfer_reference' => 'hash',
        'submitted_amount' => 'cash-coin', 'transferred_amount' => 'cash-coin', 'order_total' => 'bag', 'shipping_cost' => 'truck'];
    $fields = array_intersect_key(orderPaymentDisplayFields($paymentInfo), $icons);
@endphp
<div class="modal fade" id="verificationModal" tabindex="-1" aria-labelledby="care-payment-title">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content care-payment">
            <div class="modal-header care-payment__head">
                <div>
                    <h2 id="care-payment-title"><i class="bi bi-receipt" aria-hidden="true"></i> {{ orderUiText('payment_confirmation') }}</h2>
                    <span>{{ orderUiText('order_number', ['id' => $order->id]) }}</span>
                </div>
                <button class="btn-close m-0" type="button" data-bs-dismiss="modal" aria-label="{{ orderUiText('close_dialog') }}"></button>
            </div>
            <div class="modal-body care-payment__body">
                <dl class="care-payment__facts">
                    <div><dt><i class="bi bi-credit-card" aria-hidden="true"></i> {{ orderUiText('payment_method') }}</dt><dd>{{ customerOrderPaymentMethod($order) }}</dd></div>
                    @foreach($fields as $key => $value)
                        <div><dt><i class="bi bi-{{ $icons[$key] }}" aria-hidden="true"></i> {{ orderUiLabel('payment_fields', $key) }}</dt><dd><bdi>{{ orderPaymentFieldValue($key, $value) }}</bdi></dd></div>
                    @endforeach
                    @if($order->payment_note)
                        <div><dt><i class="bi bi-chat-left-text" aria-hidden="true"></i> {{ orderUiText('payment_note') }}</dt><dd>{{ $order->payment_note }}</dd></div>
                    @endif
                </dl>
                @if($receiptUrl)
                    <figure class="care-payment__receipt">
                        <figcaption><i class="bi bi-image" aria-hidden="true"></i> {{ orderUiText('receipt_image') }}</figcaption>
                        <a href="{{ $receiptUrl }}" target="_blank" rel="noopener">
                            <img src="{{ $receiptUrl }}" alt="{{ orderUiText('receipt_image') }}" loading="lazy">
                            <span>{{ orderUiText('open_receipt') }}</span>
                        </a>
                    </figure>
                @endif
            </div>
        </div>
    </div>
</div>

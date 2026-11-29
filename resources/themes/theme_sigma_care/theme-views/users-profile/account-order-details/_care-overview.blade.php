@php
    $paymentPresentation = $paymentPresentation ?? app(\App\Services\OrderPaymentSummaryService::class)->forCustomerDetails($order);
    $paymentState = $paymentPresentation['status'];
    $paymentTone = match ($paymentState) {
        'paid', 'refunded', 'partially_refunded' => 'good',
        'payment_rejected' => 'danger',
        default => 'waiting',
    };
    $orderGroup = $orderGroup ?? collect([$order]);
    $groupLead = $orderGroup->first() ?? $order;
    $groupTotal = $orderGroup->sum(fn ($member) => (float) $member->order_amount);
    $groupStatus = app(\App\Services\CustomerOrderGroupService::class)->status($orderGroup);
    // A part whose products moved to another vendor is not a separate shipment for the customer.
    $shipments = app(\App\Services\CustomerOrderGroupService::class)->customerShipments($orderGroup);
@endphp
<section class="care-order-summary" aria-labelledby="care-order-title">
    <header class="care-order-summary__head">
        <div>
            <time datetime="{{ $groupLead->created_at?->toIso8601String() }}">{{ $groupLead->created_at?->format('Y/m/d') }}</time>
            <h1 id="care-order-title" aria-label="{{ orderUiText('order_number', ['id' => $groupLead->id]) }}">{{ orderUiText('order_number_label') }} <bdi dir="ltr">#{{ $groupLead->id }}</bdi></h1>
        </div>
        <div class="care-order-summary__amount">
            <span>{{ orderUiText('order_total') }}</span>
            <strong><bdi>{{ formatOrderMoney($groupTotal) }}</bdi></strong>
        </div>
    </header>
    <dl class="care-order-summary__facts">
        <div><dt>{{ orderUiText('order_status') }}</dt><dd>{{ \App\Support\CustomerOrderStage::ofGroup($shipments, $groupStatus)['label'] }}</dd></div>
        <div><dt>{{ orderUiText('payment_status') }}</dt><dd><span class="care-order-summary__status care-order-summary__status--{{ $paymentTone }}">{{ orderUiLabel('states', $paymentState) }}</span></dd></div>
        <div><dt>{{ orderUiText('payment_method') }}</dt><dd>{{ customerOrderPaymentMethod($order) }}</dd></div>
        @if($paymentPresentation['refunded_amount'] > 0)
            <div><dt>{{ orderUiText('refund_amount') }}</dt><dd><bdi>{{ formatOrderMoney($paymentPresentation['refunded_amount']) }}</bdi></dd></div>
        @endif
    </dl>
    @if($shipments->count() > 1)
        <div class="care-order-shipments">
            <h2>شحنات الطلب</h2>
            <p>يُجهَّز طلبك من أكثر من تاجر، لذلك يصلك على {{ $shipments->count() }} شحنات. اختر شحنة لعرض تفاصيلها وتتبعها.</p>
            <ul>
                @foreach($shipments as $part)
                    <li @class(['is-current' => (int) $part->id === (int) $order->id])>
                        <a href="{{ route('account-order-details', ['id' => $part->id]) }}" @if((int) $part->id === (int) $order->id) aria-current="page" @endif>
                            <strong>شحنة {{ $loop->iteration }}</strong>
                            <span>{{ $part->details->map(fn ($line) => $line->productAllStatus?->name ?? (json_decode($line->product_details ?? '{}', true)['name'] ?? 'منتج'))->take(2)->implode('، ') }}@if($part->details->count() > 2) و{{ $part->details->count() - 2 }} أخرى@endif</span>
                            <small>{{ \App\Support\CustomerOrderStage::ofGroup([$part], $part->order_status)['label'] }}</small>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
        <style>
            .care-order-shipments{margin-top:18px;padding-top:16px;border-top:1px solid #e3eaf4}
            .care-order-shipments h2{font-size:16px;font-weight:700;margin:0 0 4px}
            .care-order-shipments p{font-size:13px;color:#52627a;margin:0 0 12px}
            .care-order-shipments ul{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px}
            .care-order-shipments a{display:flex;flex-direction:column;gap:4px;padding:12px 14px;border:1px solid #dce4f0;border-radius:14px;color:#172942;text-decoration:none;transition:border-color .16s}
            .care-order-shipments a:hover{border-color:#1a428a}
            .care-order-shipments li.is-current a{border-color:#1a428a;background:#eef4fd}
            .care-order-shipments span{font-size:13px;overflow-wrap:anywhere}
            .care-order-shipments small{font-size:12px;color:#52627a}
        </style>
    @endif
</section>

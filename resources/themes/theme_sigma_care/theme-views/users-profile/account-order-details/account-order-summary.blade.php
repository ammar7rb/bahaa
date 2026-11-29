@extends('theme-views.layouts.app')
@section('title', translate('order_Details').' | '.$web_config['company_name'].' '.translate('ecommerce'))
@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/front-end/css/payment.css') }}">
@endpush
@section('content')
@php
    // One customer order = every vendor part of the checkout.
    $odParts = ($orderGroup ?? collect([$order]))->map(fn ($part) => (int) $part->id === (int) $order->id ? $order : $part->loadMissing(['details.productAllStatus', 'details.refundRequest']));
    $odSummaries = $odParts->map(fn ($part) => \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $part));
    $odSum = fn ($key) => (float) $odSummaries->sum(fn ($row) => (float) ($row[$key] ?? 0));
    $odLines = $odParts->flatMap(fn ($part) => $part->details->map(fn ($line) => [$part, $line]));
    $odAddress = (array) (is_string($order->shipping_address_data) ? json_decode($order->shipping_address_data, true) : (json_decode(json_encode($order->shipping_address_data), true) ?? []));
    $odAddressFields = ['state' => 'المحافظة', 'city' => 'المدينة', 'district' => 'الحي', 'area' => 'المنطقة', 'street' => 'الشارع', 'building_number' => 'رقم العقار', 'floor' => 'الدور', 'unit_number' => 'الشقة', 'landmark' => 'علامة مميزة', 'zip' => 'الرمز البريدي'];
    $odMoney = fn ($amount) => webCurrencyConverter(amount: $amount);
@endphp
<main class="main-content d-flex flex-column gap-3 py-3 mb-5">
    <div class="container">
        <div class="row g-3">
            @include('theme-views.partials._profile-aside')
            <div class="col-lg-9 od-page" dir="rtl">
                @include('theme-views.users-profile.account-order-details._care-overview')
                @include('customer-checkout.order-state', ['hideLegacyCancel' => true])
                <div class="od-cancel">@include('customer-checkout.cancellation-request', ['groupOrders' => $odParts, 'state' => []])</div>
                @include('theme-views.users-profile.account-order-details._order-details-head', ['order' => $order])
                @if($order->order_status === 'delivered' && $order->customer_delivery_confirmation_status === 'pending')
                    <div class="alert alert-info d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>{{ translate('customer_receipt_confirmation_notice') }}</span>
                        <form method="post" action="{{ route('account-order-confirm-receipt', $order->id) }}">@csrf<button type="submit" class="btn btn-primary">{{ translate('confirm_receipt') }}</button></form>
                    </div>
                @endif
                @include('theme-views.layouts.partials.modal._refund-request-list-modal')

                <section class="od-card" aria-labelledby="od-products">
                    <h2 id="od-products" class="od-title">منتجات الطلب <span>{{ $odLines->sum(fn ($pair) => (int) $pair[1]->qty) }} قطعة</span></h2>
                    <ul class="od-lines">
                        @foreach($odLines as [$part, $line])
                            @php
                                $product = $line->productAllStatus;
                                $snapshot = json_decode($line->product_details ?? '{}', true) ?: [];
                                $name = $product?->name ?? ($snapshot['name'] ?? 'منتج');
                                $slug = $product?->slug ?? ($snapshot['slug'] ?? null);
                                $lineTotal = ((float) $line->price * (int) $line->qty) - (float) $line->discount;
                                $refundLabel = [1 => 'refund_pending', 2 => 'refund_approved', 3 => 'refund_rejected', 4 => 'refunded'][(int) $line->refund_request] ?? null;
                            @endphp
                            <li class="od-line">
                                <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'product') }}" alt="" width="72" height="72" loading="lazy">
                                <div class="od-line__main">
                                    @if($slug)<a href="{{ route('product', [$slug]) }}">{{ $name }}</a>@else<strong>{{ $name }}</strong>@endif
                                    <span>{{ $line->qty }} × <bdi>{{ $odMoney($line->price) }}</bdi>@if($line->variant) · {{ $line->variant }}@endif</span>
                                    @if((float) $line->discount > 0)<span class="od-line__discount">خصم <bdi>{{ $odMoney($line->discount) }}</bdi></span>@endif
                                    @if($refundLabel)<span class="od-pill">{{ orderUiLabel('states', $refundLabel) }}</span>@endif
                                    @if($odParts->count() > 1)
                                        <span class="od-pill od-pill--{{ $part->order_status === 'delivered' ? 'good' : (in_array($part->order_status, ['canceled', 'failed', 'returned'], true) ? 'danger' : 'waiting') }}">{{ \App\Support\CustomerOrderStage::ofGroup([$part], $part->order_status ?: 'pending')['label'] }}@if($part->customer_cancel_request_status === 'pending') · طلب إلغاء قيد المراجعة@endif</span>
                                    @endif
                                </div>
                                <strong class="od-line__total"><bdi>{{ $odMoney($lineTotal) }}</bdi></strong>
                                @if($part->payment_status === 'paid' && $line->product?->product_type === 'digital' && ($line->product->digital_product_type === 'ready_product' || $line->digital_file_after_sell))
                                    <a href="javascript:" class="od-download digital-product-download" data-action="{{ route('digital-product-download', $line->id) }}" aria-label="تحميل الملف"><i class="bi bi-download" aria-hidden="true"></i></a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>

                <div class="od-grid">
                    <section class="od-card" aria-labelledby="od-address">
                        <h2 id="od-address" class="od-title"><i class="bi bi-geo-alt" aria-hidden="true"></i> عنوان الشحن</h2>
                        @if($odAddress)
                            <dl class="od-address">
                                @if(!empty($odAddress['contact_person_name']))<div><dt>{{ translate('name') }}</dt><dd>{{ $odAddress['contact_person_name'] }}</dd></div>@endif
                                @if(!empty($odAddress['phone']))<div><dt>{{ translate('phone') }}</dt><dd><bdi>{{ $odAddress['phone'] }}</bdi></dd></div>@endif
                                @foreach($odAddressFields as $key => $label)
                                    @if(!empty($odAddress[$key]) && is_scalar($odAddress[$key]))<div><dt>{{ $label }}</dt><dd>{{ $odAddress[$key] }}</dd></div>@endif
                                @endforeach
                                @if(!empty($odAddress['address']))<div><dt>{{ translate('address') }}</dt><dd>{{ $odAddress['address'] }}</dd></div>@endif
                            </dl>
                        @else
                            <p class="od-muted">لا يوجد عنوان شحن لهذا الطلب.</p>
                        @endif
                    </section>

                    <section class="od-card" aria-labelledby="od-bill">
                        <h2 id="od-bill" class="od-title"><i class="bi bi-receipt" aria-hidden="true"></i> الحساب</h2>
                        <dl class="od-bill">
                            <div><dt>المنتجات ({{ (int) $odSum('totalItemQuantity') }})</dt><dd><bdi>{{ $odMoney($odSum('itemPrice')) }}</bdi></dd></div>
                            @if($odSum('itemDiscount') > 0)<div><dt>خصم المنتجات</dt><dd>- <bdi>{{ $odMoney($odSum('itemDiscount')) }}</bdi></dd></div>@endif
                            @if($odSum('extraDiscount') > 0)<div><dt>{{ translate('extra_discount') }}</dt><dd>- <bdi>{{ $odMoney($odSum('extraDiscount')) }}</bdi></dd></div>@endif
                            @if($odSum('couponDiscount') > 0)<div><dt>{{ translate('coupon_discount') }}</dt><dd>- <bdi>{{ $odMoney($odSum('couponDiscount')) }}</bdi></dd></div>@endif
                            @if($odSum('referAndEarnDiscount') > 0)<div><dt>{{ translate('referral_discount') }}</dt><dd>- <bdi>{{ $odMoney($odSum('referAndEarnDiscount')) }}</bdi></dd></div>@endif
                            @if($odSum('taxTotal') > 0)<div><dt>{{ translate('tax_fee') }}</dt><dd><bdi>{{ $odMoney($odSum('taxTotal')) }}</bdi></dd></div>@endif
                            <div><dt>الشحن</dt><dd>{{ $odSum('shippingTotal') > 0 ? $odMoney($odSum('shippingTotal')) : 'مجاني' }}</dd></div>
                            <div class="od-bill__total"><dt>الإجمالي</dt><dd><bdi>{{ $odMoney($odSum('totalAmount')) }}</bdi></dd></div>
                        </dl>
                    </section>
                </div>

                <section class="od-card" aria-label="تتبع الطلب">
                    @foreach($odParts as $part)
                        @include('theme-views.users-profile.account-order-details._vendor-tracking', ['order' => $part])
                    @endforeach
                </section>
            </div>
        </div>
    </div>
</main>
<style>
.od-page .od-card{margin-bottom:16px;padding:20px 22px;border:1px solid #dce4ef;border-radius:20px;background:#fff}
.od-page .od-title{display:flex;align-items:center;gap:8px;margin:0 0 14px;font-size:17px;font-weight:800;color:#172942}
.od-page .od-title span{margin-inline-start:auto;font-size:13px;font-weight:600;color:#53657d}
.od-page .od-lines{list-style:none;margin:0;padding:0;display:grid;gap:12px}
.od-page .od-line{display:grid;grid-template-columns:72px minmax(0,1fr) auto auto;gap:14px;align-items:center;padding-bottom:12px;border-bottom:1px solid #edf1f7}
.od-page .od-line:last-child{border-bottom:0;padding-bottom:0}
.od-page .od-line img{width:72px;height:72px;object-fit:contain;border:1px solid #edf0f5;border-radius:14px;background:#fff}
.od-page .od-line__main{display:flex;flex-direction:column;gap:4px;min-width:0}
.od-page .od-line__main a,.od-page .od-line__main strong{font-size:15px;font-weight:700;color:#172942;overflow-wrap:anywhere;text-decoration:none}
.od-page .od-line__main a:hover{color:#1a428a}
.od-page .od-line__main span{font-size:13px;color:#53657d}
.od-page .od-line__discount{color:#16653c!important}
.od-page .od-pill{align-self:flex-start;padding:2px 10px;border-radius:50px;background:#edf3fc;color:#254f8e!important;font-weight:700}
.od-page .od-pill--good{background:#e3f5ea;color:#17633d!important}.od-page .od-pill--danger{background:#fdeceb;color:#b42318!important}.od-page .od-pill--waiting{background:#fff4e0;color:#8a5300!important}
.od-page .od-cancel:empty{display:none}.od-page .od-cancel{margin:0 0 4px}.od-page .od-cancel .customer-order-cancel{display:flex;flex-wrap:wrap;align-items:center;gap:10px}.od-page .od-cancel .customer-order-cancel small{flex-basis:100%}.od-page .od-cancel .customer-order-cancel-note{margin:0;padding:12px 14px;border-radius:14px;background:#fff4e0;color:#8a5300;font-weight:700}
.od-page .od-line__total{font-size:16px;font-weight:800;color:#173556;font-variant-numeric:tabular-nums}
.od-page .od-download{display:grid;place-items:center;width:38px;height:38px;border-radius:10px;background:#edf3fc;color:#1a428a}
.od-page .od-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:16px}
.od-page .od-grid .od-card{margin-bottom:0}
.od-page .od-grid{margin-bottom:16px}
.od-page .od-address,.od-page .od-bill{margin:0;display:grid;gap:10px}
.od-page .od-address>div,.od-page .od-bill>div{display:flex;justify-content:space-between;gap:12px;font-size:14px}
.od-page .od-address dt,.od-page .od-bill dt{font-weight:500;color:#53657d}
.od-page .od-address dd,.od-page .od-bill dd{margin:0;font-weight:700;color:#172942;text-align:end;overflow-wrap:anywhere}
.od-page .od-bill__total{margin-top:4px;padding-top:12px;border-top:1px solid #e3eaf4}
.od-page .od-bill__total dt{font-size:16px;font-weight:800;color:#172942}
.od-page .od-bill__total dd{font-size:20px;font-weight:800;color:#173556}
.od-page .od-muted{color:#53657d;margin:0}
@media(max-width:575px){.od-page .od-card{padding:16px}.od-page .od-line{grid-template-columns:56px minmax(0,1fr) auto}.od-page .od-line img{width:56px;height:56px}.od-page .od-download{grid-column:2}}
</style>
<span class="get-payment-method-list" data-action="{{ route('pay-offline-method-list') }}"></span>
@endsection
@push('script')
    <script src="{{ theme_asset('assets/js/spartan-multi-image-picker.js') }}"></script>
    <script src="{{ theme_asset('assets/js/order-summary.js') }}"></script>
    <script src="{{ theme_asset('assets/js/payment-page.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/front-end/js/payment.js') }}"></script>
@endpush

@extends('layouts.admin.app')

@section('title', translate('order_Details'))

@section('content')
@php
    $osParts = app(\App\Services\CustomerOrderGroupService::class)->siblings($order, ['seller.shop', 'customer', 'shipping']);
    $osLead = $osParts->first() ?? $order;
    $osCustomer = $osLead->customer;
    $osCustomerPackage = $osCustomer ? app(\App\Services\AdminDashboardSummary::class)->subscriptions('customer')->where('customer_id', $osCustomer->id)->exists() : null;
    $osAddress = (array) ($osLead->shipping_address_data ?? []);
    $osAccess = app(\App\Services\VendorAdvertisingAccessService::class);
    $osVendors = $osParts->filter(fn ($part) => $part->seller_is === 'seller' && $part->seller)->unique('seller_id');
    $osPromise = $osLead->shipping_promise_key ?: null;
    $osShippingName = match (true) {
        $osPromise !== null && str_contains($osPromise, 'sigma') => getWebConfig('customer_shipping_sigma_title') ?: 'شحن سيجما',
        $osPromise !== null && str_contains($osPromise, 'normal') => getWebConfig('customer_shipping_normal_title') ?: 'شحن عادي',
        default => $osLead->shipping?->title ?: ($osLead->shipping_type ? translate($osLead->shipping_type) : '—'),
    };
    $osEta = $osLead->shipping_eta_from || $osLead->shipping_eta_to
        ? collect([$osLead->shipping_eta_from, $osLead->shipping_eta_to])->filter()->map(fn ($d) => \Carbon\Carbon::parse($d)->format('Y/m/d'))->unique()->implode(' – ')
        : null;
@endphp
<div class="content container-fluid os-page" dir="rtl">
    <div class="os-top">
        <h1 class="os-h1">{{ translate('order_Details') }}</h1>
        <div class="os-top-actions">
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.orders.generate-invoice', [$osLead->id]) }}" target="_blank" rel="noopener"><i class="fi fi-rr-document" aria-hidden="true"></i> الفاتورة</a>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.orders.details', ['id' => $order->id, 'full' => 1]) }}" title="كل الإجراءات اليدوية والسجل">الصفحة التفصيلية</a>
            <a href="{{ $previousOrder ? route('admin.orders.details', [$previousOrder['id']]) : 'javascript:' }}" class="btn btn-sm btn-outline-secondary {{ $previousOrder ? '' : 'disabled' }}" aria-label="الطلب السابق"><i class="fi fi-sr-angle-right" aria-hidden="true"></i></a>
            <a href="{{ $nextOrder ? route('admin.orders.details', [$nextOrder['id']]) : 'javascript:' }}" class="btn btn-sm btn-outline-secondary {{ $nextOrder ? '' : 'disabled' }}" aria-label="الطلب التالي"><i class="fi fi-sr-angle-left" aria-hidden="true"></i></a>
        </div>
    </div>

    @include('admin-views.order.partials._cancel-request-alert')
    {{-- A failure in the products panel is logged and never breaks the page. --}}
    {!! rescue(fn () => view('admin-views.order.partials._checkout-overview', ['order' => $order, 'errors' => $errors ?? new \Illuminate\Support\ViewErrorBag])->render(), '<div class="alert alert-warning">تعذر عرض منتجات الطلب. افتح الصفحة التفصيلية.</div>', true) !!}
    @include('admin-views.order.partials._delivery-proof-review')

    <div class="os-grid">
        <section class="card os-card" aria-labelledby="os-customer">
            <h2 id="os-customer"><i class="fi fi-rr-user" aria-hidden="true"></i> العميل</h2>
            @if($osCustomer)
                <a class="os-strong" href="{{ route('admin.customer.view', ['user_id' => $osCustomer->id]) }}">{{ trim($osCustomer->f_name.' '.$osCustomer->l_name) ?: 'عميل #'.$osCustomer->id }}</a>
                <div class="os-muted"><bdi>{{ $osCustomer->phone }}</bdi></div>
                @if($osCustomer->email)<div class="os-muted"><bdi>{{ $osCustomer->email }}</bdi></div>@endif
                <div class="co-tags mt-2">
                    @if($osCustomerPackage)<span class="co-tag is-good">مشترك في باقة</span>@else<span class="co-tag is-bad"><i class="fi fi-rr-triangle-warning" aria-hidden="true"></i> العميل ليس مشتركًا في باقة</span>@endif
                    @if($osCustomer->onboarding_journey === 'checkout_first')<span class="co-tag is-guest">حساب زائر</span>@endif
                </div>
            @else
                <span class="os-muted">{{ translate('guest_customer') }}</span>
            @endif
        </section>

        <section class="card os-card" aria-labelledby="os-address">
            <h2 id="os-address"><i class="fi fi-rr-marker" aria-hidden="true"></i> عنوان الشحن</h2>
            @if($osAddress)
                @if(!empty($osAddress['contact_person_name']))<div class="os-strong">{{ $osAddress['contact_person_name'] }}</div>@endif
                @if(!empty($osAddress['phone']))<div class="os-muted"><bdi>{{ $osAddress['phone'] }}</bdi></div>@endif
                <p class="mb-1 mt-1">{{ $osAddress['address'] ?? '—' }}</p>
                <dl class="os-address">
                    @foreach(['state' => 'المحافظة', 'city' => 'المدينة', 'district' => 'الحي', 'area' => 'المنطقة', 'street' => 'الشارع', 'building_number' => 'رقم العقار', 'floor' => 'الدور', 'unit_number' => 'الشقة', 'landmark' => 'علامة مميزة', 'address_type' => 'نوع العنوان', 'zip' => 'الرمز البريدي', 'country' => 'الدولة'] as $osKey => $osLabel)
                        @if(!empty($osAddress[$osKey]) && is_scalar($osAddress[$osKey]))<div><dt>{{ $osLabel }}</dt><dd>{{ $osKey === 'address_type' ? translate($osAddress[$osKey]) : $osAddress[$osKey] }}</dd></div>@endif
                    @endforeach
                </dl>
                @if(!empty($osAddress['latitude']) && !empty($osAddress['longitude']))<a target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ urlencode($osAddress['latitude'].','.$osAddress['longitude']) }}">{{ translate('view_on_map') }}</a>@endif
            @else
                <span class="os-muted">لا يوجد عنوان شحن.</span>
            @endif
        </section>

        <section class="card os-card" aria-labelledby="os-shipping">
            <h2 id="os-shipping"><i class="fi fi-rr-truck-side" aria-hidden="true"></i> نوع الشحن</h2>
            <div class="os-strong">{{ $osShippingName }}</div>
            <div class="os-muted">تكلفة الشحن على العميل: <bdi>{{ webCurrencyConverter((float) $osParts->sum('shipping_cost')) }}</bdi></div>
            @if($osEta)<div class="os-muted">موعد الوصول المتوقع: <bdi>{{ $osEta }}</bdi></div>@endif
        </section>

        <section class="card os-card" aria-labelledby="os-vendors">
            <h2 id="os-vendors"><i class="fi fi-rr-shop" aria-hidden="true"></i> {{ $osVendors->count() > 1 ? 'التجار' : 'التاجر' }}</h2>
            @forelse($osVendors as $part)
                <div class="os-vendor">
                    <a class="os-strong" href="{{ route('admin.vendors.view', ['id' => $part->seller_id]) }}">{{ $part->seller->shop?->name ?? $part->seller->f_name }}</a>
                    <div class="os-muted"><bdi>{{ $part->seller->phone }}</bdi></div>
                    @if($osAccess->requiresSubscription((int) $part->seller_id))<span class="co-tag is-bad">غير مشترك في باقة</span>@else<span class="co-tag is-good">مشترك في باقة</span>@endif
                </div>
            @empty
                <span class="os-muted">{{ translate('inhouse') }}</span>
            @endforelse
        </section>
    </div>
</div>
@endsection

@push('css_or_js')
<style>
.os-page .os-top{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:16px}
.os-page .os-h1{font-size:20px;font-weight:800;margin:0}
.os-page .os-top-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.os-page .os-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:12px}
.os-page .os-card{padding:16px;margin:0}
.os-page .os-card h2{display:flex;align-items:center;gap:8px;font-size:15px;font-weight:800;margin:0 0 10px}
.os-page .os-strong{font-weight:700}
.os-page .os-muted{color:var(--bs-secondary-color,#5b6b80);font-size:13px}
.os-page .os-address{display:grid;grid-template-columns:auto 1fr;gap:4px 12px;margin:6px 0;font-size:13px}.os-page .os-address div{display:contents}.os-page .os-address dt{color:var(--bs-secondary-color,#5b6b80);font-weight:600}.os-page .os-address dd{margin:0}
.os-page .os-vendor{display:flex;flex-direction:column;gap:3px;align-items:flex-start}
.os-page .os-vendor+.os-vendor{margin-top:10px;padding-top:10px;border-top:1px solid var(--bs-border-color,#e3eaf4)}
</style>
@endpush

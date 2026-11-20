@extends('layouts.vendor.app')
@section('title', translate('dashboard'))
@section('content')
@php
    $account = $sellerOverview['account_overview'];
    $package = $account['subscription'];
    $capacity = $account['capacity'];
    $seller = auth('seller')->user();
@endphp
<div class="content container-fluid vendor-dashboard sigma-dashboard">
    @include('vendor-views.dashboard.partials._welcome-banner')
    <div class="sigma-dashboard-intro">
        <div><h1>{{ translate('dashboard') }}</h1><p>{{ translate('vendor_workspace_intro') }}</p></div>
    </div>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }} <a href="{{ route('vendor.balance.payments') }}">إضافة رصيد</a></div>@endif
    <div class="sigma-dashboard-main">
        <section class="sigma-panel sigma-wallet" aria-labelledby="sigma-wallet-title">
            <div class="sigma-panel-heading"><div><h2 id="sigma-wallet-title">{{ translate('finance_my_wallet') }}</h2><p>{{ translate('sigma_sales_available') }}</p></div><span class="sigma-icon">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'wallet'])</span></div>
            <a class="sigma-balance" href="{{ route('vendor.balance.index') }}"><span>{{ translate('sigma_sales_balance') }}</span><strong><bdi>{{ webCurrencyConverter(amount: $account['balances']['available']) }}</bdi></strong><small>{{ translate('available_balance') }}</small></a>
            <div class="sigma-balance is-payments"><span>{{ translate('payments_balance') }}</span><strong><bdi>{{ webCurrencyConverter(amount: $account['balances']['operating']) }}</bdi></strong><small>{{ translate('operating_purpose_hint') }}</small><a class="sigma-outline-action sigma-balance-add" href="{{ route('vendor.balance.payments') }}">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'add']) إضافة رصيد</a></div>
            <div class="sigma-wallet-actions"><a href="{{ route('vendor.balance.index') }}">{{ translate('finance_my_wallet') }} @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'arrow-left'])</a></div>
        </section>
        <section class="sigma-panel sigma-package" aria-labelledby="sigma-package-title">
            <div class="sigma-panel-heading"><div><h2 id="sigma-package-title">{{ translate('phase5_current_package') }}</h2><p>{{ translate('vendor_subscriptions') }}</p></div><span class="sigma-icon">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'marketing'])</span></div>
            @php($packageExpired = $package['status'] === 'expired')
            <div class="sigma-package-name {{ $packageExpired ? 'is-expired' : '' }}"><strong>{{ $package['package_name'] ?: translate('phase5_no_package') }}</strong><span class="sigma-package-status {{ $package['active'] ? 'is-active' : '' }} {{ $packageExpired ? 'is-expired' : '' }}">@if($packageExpired)<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/></svg>@endif{{ translate('phase5_status_'.$package['status']) }}</span></div>
            @if($packageExpired)<p class="sigma-package-warning" role="alert">انتهت باقتك. جدّد الاشتراك لتستمر إعلاناتك وتستقبل تفاصيل الطلبات.</p>@endif
            <div class="sigma-package-actions">
                <a class="sigma-text-link" href="{{ route('vendor.packages.index') }}">{{ translate('sigma_manage_subscription') }} @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'arrow-left'])</a>
                @if(isset($renewalPrice))
                    <form method="post" action="{{ route('vendor.packages.pay') }}" data-confirm="تجديد باقة {{ $package['package_name'] }} مقابل {{ webCurrencyConverter(amount: $renewalPrice) }} من رصيد المدفوعات؟" onsubmit="return confirm(this.dataset.confirm);">@csrf
                        <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="package_id" value="{{ $package['package_id'] }}"><input type="hidden" name="payment_method" value="operating_balance">
                        <input type="hidden" name="expected_package_price" value="{{ number_format((float) $renewalPrice, 2, '.', '') }}">
                        <input type="hidden" name="dashboard_renewal" value="1">
                        <button class="btn btn--primary sigma-renew-button">تجديد</button>
                    </form>
                @else
                    <a class="btn btn--primary sigma-renew-button" href="{{ route('vendor.packages.index') }}">اشترك الآن</a>
                @endif
            </div>
        </section>
    </div>
    <a class="sigma-offer" href="{{ route('vendor.packages.index') }}"><span class="sigma-icon">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'marketing'])</span><span><strong>{{ translate('sigma_explore_packages') }}</strong><small>{{ translate('sigma_packages_hint') }}</small></span><span class="sigma-offer-link">{{ translate('sigma_explore_packages') }} @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'arrow-left'])</span></a>
    <section class="sigma-shortcuts" aria-label="{{ translate('vendor_account_summary') }}">
        <a class="sigma-shortcut" href="{{ route('vendor.products.list', ['type'=>'all']) }}"><span class="sigma-icon">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'marketing'])</span><h2>{{ translate('sigma_active_ads') }}</h2><strong>{{ $activeAdvertisementCount }}</strong><span class="sigma-shortcut-link">{{ translate('sigma_view_ads') }} @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'arrow-left'])</span></a>
        <a class="sigma-shortcut" href="{{ route('vendor.orders.list', ['status'=>'all']) }}"><span class="sigma-icon">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'orders'])</span><h2>{{ translate('orders') }}</h2><strong>{{ $sellerOverview['sales']['received_orders_count'] }}</strong><span class="sigma-shortcut-link">{{ translate('view_orders') }} @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'arrow-left'])</span></a>
        <a class="sigma-shortcut" href="{{ route('vendor.products.list', ['type'=>'all']) }}"><span class="sigma-icon">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'view'])</span><h2>عدد المشاهدات</h2><strong>{{ number_format($activeProductVisits + $activeProductViewAdditions) }}</strong><span class="sigma-shortcut-link">{{ translate('sigma_view_products') }} @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'arrow-left'])</span></a>
        <a class="sigma-shortcut" href="{{ route('vendor.products.add') }}"><span class="sigma-icon">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'add'])</span><h2>{{ translate('add_product') }}</h2><p>{{ translate('sigma_add_product_hint') }}</p><span class="sigma-shortcut-link">{{ translate('add_product') }} @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'arrow-left'])</span></a>
        <a class="sigma-shortcut sigma-support" href="{{ route('vendor.messages') }}"><span class="sigma-icon">@include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'messages'])</span><h2>{{ translate('sigma_technical_support') }}</h2><p>{{ translate('sigma_support_description') }}</p><span class="sigma-shortcut-link">{{ translate('sigma_contact_support') }} @include('layouts.vendor.partials.v2._workspace-icon', ['icon'=>'arrow-left'])</span></a>
    </section>
</div>
@endsection

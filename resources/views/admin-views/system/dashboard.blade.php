@extends('layouts.admin.app')
@section('title', translate('dashboard'))
@section('content')
@php
    $charts = $charts ?? [];
    $dashboardData = [
        'charts' => $charts,
        'text' => [
            'statuses' => collect($charts['orders_status'] ?? [])->keys()->mapWithKeys(fn ($status) => [$status => translate($status)])->all(),
            'orders' => translate('summary_orders'),
            'customers' => translate('summary_customers'),
            'vendors' => translate('summary_vendors'),
            'visits' => translate('chart_visits_label'),
            'empty' => translate('chart_no_data'),
            'total' => translate('chart_total'),
            'shortcut_added' => translate('shortcuts_added'),
            'shortcut_limit' => translate('shortcuts_limit'),
            'shortcut_none_found' => translate('shortcuts_none_found'),
        ],
        'locale' => app()->getLocale(),
        'adminId' => auth('admin')->id(),
        'summaryUrl' => route('admin.dashboard.summary-cards'),
    ];
@endphp
<div class="admin-dashboard"><div class="admin-page-heading"><h1>{{ translate('dashboard') }}</h1></div>
@if($summaryError ?? false)
<div class="alert alert-warning" role="alert">{{ translate('workspace_search_error') }} <a href="{{ route('admin.dashboard.index') }}">{{ translate('phase5_retry') }}</a></div>
@endif
<div class="admin-summary-grid">
@foreach($cards as [$key, $label, $icon, $value, $url, $definition])
@if($value !== null)
<a href="{{ $url }}" class="admin-summary-card" data-summary-kind="{{ $key }}"><span class="admin-summary-icon"><i class="fi fi-rr-{{ $icon }}" aria-hidden="true"></i></span><span class="admin-summary-copy"><span>{{ translate($label) }}</span><strong @if(is_numeric($value)) data-count="{{ (int) $value }}" @endif>{{ is_numeric($value) ? number_format($value) : $value }}</strong><small>{{ translate($definition) }}</small></span></a>
@else
<div class="admin-summary-card is-restricted"><span class="admin-summary-icon"><i class="fi fi-rr-lock" aria-hidden="true"></i></span><span class="admin-summary-copy"><span>{{ translate($label) }}</span><small>{{ translate('workspace_access_restricted') }}</small></span></div>
@endif
@endforeach
</div>

<section class="admin-shortcuts" data-admin-shortcuts aria-labelledby="admin-shortcuts-title">
    <div class="admin-section-head">
        <h2 id="admin-shortcuts-title">{{ translate('shortcuts_heading') }}</h2>
        <button type="button" class="admin-shortcuts-add" data-shortcuts-open><i class="fi fi-rr-plus" aria-hidden="true"></i> {{ translate('shortcuts_add') }}</button>
    </div>
    <ul class="admin-shortcuts-list" data-shortcuts-list></ul>
    <p class="admin-shortcuts-empty" data-shortcuts-empty hidden>{{ translate('shortcuts_empty') }}</p>
    <dialog class="admin-shortcuts-dialog" data-shortcuts-dialog aria-labelledby="admin-shortcuts-dialog-title">
        <form method="dialog" class="admin-shortcuts-dialog-head">
            <h3 id="admin-shortcuts-dialog-title">{{ translate('shortcuts_add') }}</h3>
            <button type="submit" class="admin-shortcuts-close" aria-label="{{ translate('close') }}">&times;</button>
        </form>
        <label class="visually-hidden" for="admin-shortcuts-search">{{ translate('shortcuts_search') }}</label>
        <input type="search" id="admin-shortcuts-search" class="admin-shortcuts-search" data-shortcuts-search placeholder="{{ translate('shortcuts_search') }}…" autocomplete="off">
        <div class="admin-shortcuts-options" data-shortcuts-options role="list"></div>
    </dialog>
</section>

@if(count($charts))
<section class="admin-charts" aria-labelledby="admin-charts-title">
    <div class="admin-section-head"><h2 id="admin-charts-title">{{ translate('chart_heading') }}</h2></div>
    <div class="admin-charts-grid">
        @if(isset($charts['orders_daily']))
        <article class="admin-chart-card is-wide" data-chart="line" data-chart-key="orders_daily" data-series-label="{{ translate('summary_orders') }}">
            <header><h3>{{ translate('chart_orders_daily') }}</h3><strong class="admin-chart-total" data-chart-total>{{ number_format(array_sum($charts['orders_daily']['values'])) }}</strong></header>
            <div class="admin-chart-body" data-chart-body role="img" aria-label="{{ translate('chart_orders_daily') }}"></div>
        </article>
        @endif
        @if(isset($charts['orders_status']))
        <article class="admin-chart-card" data-chart="donut" data-chart-key="orders_status">
            <header><h3>{{ translate('chart_orders_status') }}</h3><strong class="admin-chart-total">{{ number_format(array_sum($charts['orders_status'])) }}</strong></header>
            <div class="admin-chart-body" data-chart-body role="img" aria-label="{{ translate('chart_orders_status') }}"></div>
        </article>
        @endif
        @if(isset($charts['growth']))
        <article class="admin-chart-card is-wide" data-chart="bars" data-chart-key="growth">
            <header><h3>{{ translate('chart_growth') }}</h3></header>
            <div class="admin-chart-body" data-chart-body role="img" aria-label="{{ translate('chart_growth') }}"></div>
        </article>
        @endif
        @if(isset($charts['visits']))
        <article class="admin-chart-card" data-chart="line" data-chart-key="visits" data-series-label="{{ translate('chart_visits_label') }}">
            <header><h3>{{ translate('chart_visits') }}</h3><strong class="admin-chart-total">{{ number_format(array_sum($charts['visits']['values'])) }}</strong></header>
            <div class="admin-chart-body" data-chart-body role="img" aria-label="{{ translate('chart_visits') }}"></div>
        </article>
        @endif
    </div>
</section>
@endif
<script type="application/json" id="admin-dashboard-data">{!! json_encode($dashboardData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
</div>
@endsection
@push('script')
<script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin-dashboard.js') }}?v=20261122"></script>
@endpush

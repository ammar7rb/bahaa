@if(!request()->is('vendor', 'vendor/*', 'seller', 'seller/*') && !request()->routeIs('vendor.*', 'seller.*'))
@php
    $limitService = app(\App\Services\CustomerMonthlyAllowanceService::class);
    $limitCustomer = auth('customer')->user();
    $limitState = $limitCustomer ? app(\App\Services\CustomerPurchaseEligibilityService::class)->status($limitCustomer) : null;
    $limitCart = \App\Utils\CartManager::getCartListQuery(type:'checked');
    $limitAmount = app(\App\Services\CustomerPurchaseLimitService::class)->getCartProductTotal($limitCart);
    $limitProvisional = !$limitCustomer || ($limitState['is_urgent_account'] ?? false);
    $limitSummary = $limitService->enabled() ? $limitService->summary((int)($limitCustomer?->id ?? 0), $limitAmount, $limitProvisional) : null;
    $limitCartItems = collect($limitCart)->map(fn($item) => ['id'=>$item->id, 'price'=>max(0,(float)$item->price-(float)$item->discount), 'quantity'=>(int)$item->quantity])->values();
    $limitRatio = $limitSummary && $limitSummary['granted_limit'] > 0 ? $limitSummary['projected_remaining'] / $limitSummary['granted_limit'] : 0;
    $limitPercent = max(0, min(100, $limitRatio * 100));
    $creditLabels = collect([
        'insufficient', 'available_status', 'reduced_status', 'low_status', 'available',
        'advice', 'renew_or_upgrade', 'return_to_cart',
    ])->mapWithKeys(fn ($key) => [$key => orderUiText('customer.credit_'.$key)])->all();
    $creditLabels['upgrade'] = orderUiText('customer.wallet_entry_upgrade');
    $creditLabels['currency'] = orderUiText('customer.currency_egp');
@endphp
@if($limitSummary && $limitSummary['show_credit_indicator'] && (($limitVariant ?? 'cart') !== 'browsing' || $limitSummary['has_active_package']))
<section class="purchasing-limit-strip credit-indicator credit-indicator--{{ $limitVariant ?? 'cart' }}" dir="{{ in_array(app()->getLocale(), ['ar', 'sa'], true) ? 'rtl' : 'ltr' }}" data-purchasing-limit data-labels="{{ json_encode($creditLabels) }}" data-tone="{{ $limitSummary['indicator'] }}" @if($limitProvisional) data-provisional @endif
    data-granted="{{ $limitSummary['granted_limit'] }}" data-available="{{ $limitSummary['available_limit'] }}"
    data-cart="{{ $limitAmount }}" data-reserved="{{ $limitSummary['cart_reserved_amount'] }}" data-items='@json($limitCartItems)'>
    <div class="credit-indicator-heading"><h3>{{ orderUiText('customer.credit_indicator') }}</h3><span>{{ $limitSummary['provisional'] ? orderUiText('customer.credit_first_order') : $limitSummary['package_name'] }}</span></div>
    <div class="credit-indicator-values"><div><span>{{ orderUiText('customer.credit_available') }}</span><strong><bdi data-limit-available>{{ number_format($limitSummary['available_limit'],2) }}</bdi> <small>{{ orderUiText('customer.currency_egp') }}</small></strong></div><div class="credit-indicator-remaining"><span>{{ orderUiText('customer.credit_remaining') }}</span><strong><bdi data-limit-projected>{{ number_format($limitSummary['projected_remaining'],2) }}</bdi> <small>{{ orderUiText('customer.currency_egp') }}</small></strong></div></div>
    <div class="credit-indicator-track" role="progressbar" aria-label="{{ orderUiText('customer.credit_remaining') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $limitPercent }}"><span data-limit-progress style="width:{{ $limitPercent }}%"></span></div>
    <div class="credit-indicator-footer"><p data-limit-status role="status" aria-live="polite">{{ $limitSummary['projected_remaining'] < 0 ? $creditLabels['insufficient'] : ($limitRatio > .5 ? $creditLabels['available_status'] : ($limitRatio > .1 ? $creditLabels['reduced_status'] : $creditLabels['low_status'])) }}</p><a href="{{ route('customer.subscription.index') }}{{ $limitSummary['has_active_package'] ? '#renew-current-limit' : '#monthly-plans' }}">{{ $limitSummary['has_active_package'] ? orderUiText('customer.credit_renew_or_upgrade') : orderUiText('customer.credit_choose_package') }} <span aria-hidden="true">←</span></a></div>
    {{-- The status line already says the limit is not enough; the button only opens the options. --}}
    <button type="button" class="credit-indicator-help" data-limit-help @if($limitSummary['projected_remaining'] >= 0) hidden @endif>{{ orderUiText('customer.credit_show_options') }}</button>
    @if(($limitVariant ?? 'cart') === 'cart')<small class="credit-indicator-explanation">{{ orderUiText('customer.credit_explanation') }}</small>@endif
</section>
@endif

@endif

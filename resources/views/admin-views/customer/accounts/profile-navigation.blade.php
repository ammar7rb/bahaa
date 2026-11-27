@if(isset($customer) && $customer)
@php
    $navCurrent = $navCurrent ?? ($page ?? 'orders');
    $navFinance = \App\Services\CustomerAccountAccess::allows('financial_view');
    $navTabs = ['list' => ['الحساب', 'fi-rr-user'], 'orders' => ['الطلبات والعناوين', 'fi-rr-shopping-cart']]
        + ($navFinance ? ['payments' => ['المحفظة والشحن', 'fi-rr-wallet'], 'debts' => ['الديون', 'fi-rr-receipt'], 'subscriptions' => ['الاشتراكات', 'fi-rr-calendar']] : []);
@endphp
@once
<style>
.ca-profile-navigation{position:sticky;top:0;z-index:20;display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:0 0 18px;padding:6px;border:1px solid var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff)}
.ca-profile-navigation a{display:inline-flex;align-items:center;gap:8px;min-height:40px;padding:8px 14px;border-radius:10px;color:var(--v2-fg,#33475f);font-weight:600;text-decoration:none}
.ca-profile-navigation a:hover{background:var(--v2-primary-soft,#eef3fb);color:var(--v2-primary,#1a428a)}
.ca-profile-navigation a[aria-current="page"],.ca-profile-navigation a[aria-current="page"]:hover{background:var(--v2-primary,#1a428a);color:#fff!important}
.ca-profile-navigation a:focus-visible{outline:2px solid var(--v2-primary,#1a428a);outline-offset:2px}
.ca-profile-navigation .ca-nav-back{margin-inline-start:auto;color:var(--v2-fg-dim,#5a6b82);font-weight:500}
@media(max-width:575px){.ca-profile-navigation{position:static}.ca-profile-navigation a{flex:1 1 45%;justify-content:center;font-size:13px}.ca-profile-navigation .ca-nav-back{flex-basis:100%}}
</style>
@endonce
<nav class="ca-profile-navigation" aria-label="أقسام ملف العميل">
@foreach($navTabs as $destination => [$label, $icon])
<a @if($navCurrent === $destination) aria-current="page" @endif href="{{ $destination === 'orders' ? route('admin.customer.view', $customer->id) : route('admin.customer.accounts.index', ['page' => $destination, 'customer_id' => $customer->id]) }}"><i class="fi {{ $icon }}" aria-hidden="true"></i>{{ $label }}</a>
@endforeach
<a class="ca-nav-back" href="{{ route('admin.customer.accounts.index', ['page' => 'list']) }}"><i class="fi fi-rr-arrow-small-right" aria-hidden="true"></i>كل العملاء</a>
</nav>
@endif

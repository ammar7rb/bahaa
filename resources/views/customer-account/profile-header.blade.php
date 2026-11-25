@php
    // Every customer dashboard page carries the messages / notifications bar.
    $inboxBarPages = ['user-profile', 'user-account', 'account-address*', 'account-oder', 'account-order*', 'customer/tracking*', 'wallet*',
        'customer/subscription*', 'account-settings', 'customer/account-deletion*', 'account-notifications', 'account-messages', 'account-tickets', 'support-ticket*'];
    $inboxBarShow = auth('customer')->check() && request()->is(...$inboxBarPages);
@endphp
@if($inboxBarShow)
<link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-profile-communication.css') }}?v=20261106">
<link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-inbox-bar.css') }}?v=20261122">
<header class="container customer-profile-header cib-bar" data-customer-communication data-feed-url="{{ route('customer.communication.index') }}">
    <nav class="customer-profile-actions cib-actions" aria-label="الرسائل والإشعارات">
        @foreach([['messages', 'message', 'رسائل الإدارة', 'customer.messages.index', 'cib-pill--messages'], ['notifications', 'bell', 'الإشعارات', 'customer.notifications.index', 'cib-pill--notices']] as [$type, $icon, $label, $route, $tone])
        <details class="customer-communication-preview cib-pill {{ $tone }}" data-communication-type="{{ $type }}">
            <summary aria-label="{{ $label }}" title="{{ $label }}">@include('customer-subscription.icon', ['name' => $icon])<span class="customer-communication-label">{{ $label }}</span><span class="cib-count" data-communication-unread hidden></span><span data-communication-total hidden></span></summary>
            <section class="customer-preview-panel cib-panel" aria-label="{{ $label }}">
                <div class="cib-panel__head"><strong>{{ $label }}</strong><small data-communication-unread-text></small></div>
                <div data-preview-items aria-live="polite"><p>{{ translate('loading') }}…</p></div>
                <a class="customer-view-all cib-panel__all" href="{{ route($route) }}">عرض الكل</a>
            </section>
        </details>
        @endforeach
    </nav>
    <div class="cib-toast" data-communication-toast role="status" aria-live="polite" hidden>
        <span class="cib-toast__icon" aria-hidden="true">@include('customer-subscription.icon', ['name' => 'bell'])</span>
        <div><strong data-toast-title></strong><span data-toast-body></span></div>
        <a class="cib-toast__open" data-toast-link href="#">فتح</a>
        <button type="button" class="cib-toast__close" data-toast-close aria-label="إغلاق">&times;</button>
    </div>
</header>
@push('script')<script src="{{ asset('assets/front-end/js/customer-profile-communication.js') }}?v=20261125" defer></script>@endpush
@endif

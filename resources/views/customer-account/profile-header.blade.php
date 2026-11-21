@if(auth('customer')->check() && request()->is('user-profile', 'user-account', 'account-notifications', 'account-messages', 'account-tickets', 'support-ticket*'))
<link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-profile-communication.css') }}?v=20261106">
<header class="container customer-profile-header" style="justify-content:flex-end" data-customer-communication data-feed-url="{{ route('customer.communication.index') }}">
    <nav class="customer-profile-actions" aria-label="{{ translate('messages') }} / {{ translate('notifications') }}">
        @foreach([['messages','message','الرسائل','Messages','customer.messages.index'],['notifications','bell','الإشعارات','Notifications','customer.notifications.index']] as [$type,$icon,$ar,$en,$route])
        @php($label = getLanguageCode(country_code:getDefaultLanguage()) === 'ar' ? $ar : $en)
        <details class="customer-communication-preview" data-communication-type="{{ $type }}">
            <summary aria-label="{{ $label }}" title="{{ $label }}">@include('customer-subscription.icon',['name'=>$icon])<span class="customer-communication-label">{{ $label }}</span><span data-communication-total hidden></span></summary>
            <section class="customer-preview-panel" aria-label="{{ $label }}">
                <strong>{{ $label }}</strong>
                <div data-preview-items aria-live="polite"><p>{{ translate('loading') }}…</p></div>
                <a class="customer-view-all" href="{{ route($route) }}">{{ getLanguageCode(country_code:getDefaultLanguage()) === 'ar' ? 'عرض الكل' : 'View all' }}</a>
            </section>
        </details>
        @endforeach
    </nav>
</header>
@push('script')<script src="{{ asset('assets/front-end/js/customer-profile-communication.js') }}?v=20261121" defer></script>@endpush
@endif

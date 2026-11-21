@php
    $customer_info = auth('customer')->user();
    $asideMenu = [
        ['user-profile', 'user-profile|user-account|account-address*', 'bi-person', 'الملف الشخصي'],
        ['account-oder', 'account-oder|account-order*|customer/tracking*', 'bi-box-seam', 'الطلبات'],
        ['wallet', 'wallet*', 'bi-wallet2', 'المحفظة'],
        ['customer.subscription.index', 'customer/subscription*', 'bi-calendar-check', 'الاشتراكات'],
        ['customer.settings', 'account-settings|customer/account-deletion*', 'bi-gear', 'الإعدادات'],
        ['customer.messages.index', 'account-messages|account-tickets|support-ticket*', 'bi-headset', 'الدعم الفني'],
    ];
@endphp
@once
    @push('css_or_js')<link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-dashboard.css') }}?v=20261122">@endpush
@endonce
<div class="col-lg-3 cd-aside">
    <div class="card profile-sidebar-sticky cd-aside__card">
        <div class="cd-aside__head">
            <button type="button" class="d-lg-none cd-aside__toggle profile-menu-toggle" aria-label="القائمة"><i class="bi bi-list" aria-hidden="true"></i></button>
            <div class="cd-aside__avatar">
                <img class="img-fit dark-support" src="{{ getStorageImages(path: $customer_info->image_full_url, type:'avatar') }}" alt="">
            </div>
            <div class="cd-aside__who">
                <h5 class="cd-aside__name">{{ $customer_info->f_name }} {{ $customer_info->l_name }}</h5>
                <div class="cd-aside__tags">
                    <bdi class="cd-aside__ref" dir="ltr">{{ $customer_info->administrative_reference }}</bdi>
                    <span class="cd-aside__status" data-account-status="{{ $customer_info->is_active ? 'active' : 'suspended' }}">{{ $customer_info->is_active ? 'نشط' : 'معلق' }}</span>
                </div>
                <small class="cd-aside__joined">عضو منذ <bdi>{{ date('Y/m/d', strtotime($customer_info->created_at)) }}</bdi></small>
            </div>
        </div>
        <div class="profile-menu-aside cd-aside__menu">
            <div class="profile-menu-aside-close d-lg-none">
                <i class="bi bi-x-lg text-primary"></i>
            </div>
            <ul class="list-unstyled profile-menu mb-0">
                @foreach($asideMenu as [$menuRoute, $patterns, $icon, $label])
                    @php
                        $asideActive = request()->is(...explode('|', $patterns));
                    @endphp
                    <li @class(['active' => $asideActive])><a href="{{ route($menuRoute) }}" @if($asideActive) aria-current="page" @endif><i class="bi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span></a></li>
                @endforeach
                <li class="cd-aside__logout"><a href="{{ route('customer.auth.logout') }}"><i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>تسجيل الخروج</span></a></li>
            </ul>
        </div>
        <div class="aside-overlay"></div>
    </div>
</div>

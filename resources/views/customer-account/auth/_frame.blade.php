@php
    $context = $context ?? 'page';
    $active = $active ?? 'login';
    $loginUrl = $context === 'checkout' ? route('customer.auth.checkout-register', ['login' => 1]) : route('customer.auth.login');
    $registerUrl = $context === 'checkout' ? route('customer.auth.checkout-register') : route('customer.auth.sign-up');
    $tabs = ['login' => ['تسجيل الدخول', $loginUrl, '#loginModal'], 'register' => ['حساب جديد', $registerUrl, '#registerModal']];
@endphp
@include('customer-account.auth._styles')
<div class="sa" dir="rtl">
    @if($context === 'modal')<button type="button" class="sa-close" data-bs-dismiss="modal" aria-label="إغلاق">&times;</button>@endif
    <div class="sa-brand"><img src="{{ getStorageImages(path: $web_config['web_logo'], type: 'logo') }}" alt="{{ $web_config['company_name'] ?? '' }}"></div>
    <nav class="sa-switch" aria-label="الحساب">
        @foreach($tabs as $key => [$label, $url, $modal])
            @if($key === $active)
                <span class="sa-tab is-active" aria-current="page">{{ $label }}</span>
            @elseif($context === 'modal')
                <button type="button" class="sa-tab" data-bs-toggle="modal" data-bs-target="{{ $modal }}">{{ $label }}</button>
            @else
                <a class="sa-tab" href="{{ $url }}">{{ $label }}</a>
            @endif
        @endforeach
    </nav>
    {{ $slot }}
</div>

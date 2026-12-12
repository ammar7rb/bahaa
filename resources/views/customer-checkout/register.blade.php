@extends(in_array(theme_root_path(), ['theme_sigma_care', 'theme_aster'], true) ? 'theme-views.layouts.app' : 'layouts.front-end.app')
@section('title', 'إنشاء حساب لإتمام الشراء | '.$web_config['company_name'])
@section('content')
<main class="main-content sa-page" dir="rtl">
    @component('customer-account.auth._frame', ['active' => 'register', 'context' => 'checkout'])
        @include('customer-account.auth._register-form', ['mode' => 'checkout', 'uid' => 'page'])
        <p class="sa-sub" style="margin:14px 0 0;text-align:center"><a class="sa-link" href="{{ route('shop-cart') }}">العودة إلى السلة</a></p>
    @endcomponent
</main>
@endsection
@push('script')<script src="{{ asset('assets/front-end/js/checkout-onboarding.js') }}" defer></script>@endpush

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ Session::get('direction') }}">

<head>
    <meta charset="utf-8">
    <meta name="_token" content="{{ csrf_token() }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <meta name="robots" content="nofollow, noindex">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no, viewport-fit=cover">

    <title>@yield('title')</title>
    <link rel="shortcut icon" href="{{ getStorageImages(path: getWebConfig(name: 'company_fav_icon'), type: 'backend-logo') }}">
    @include('layouts.vendor.partials._dark-mode-preference')

    @include("layouts.vendor.partials._style-partials")

    {!! ToastMagic::styles() !!}

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-v2.css') }}?v=20261121">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-dark-mode.css') }}?v={{ filemtime(public_path('assets/back-end/css/vendor-dark-mode.css')) }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-account.css') }}?v={{ filemtime(public_path('assets/back-end/css/vendor-account.css')) }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-avatar.css') }}?v={{ filemtime(public_path('assets/back-end/css/vendor-avatar.css')) }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-welcome.css') }}?v={{ filemtime(public_path('assets/back-end/css/vendor-welcome.css')) }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-product-form.css') }}?v={{ filemtime(public_path('assets/back-end/css/vendor-product-form.css')) }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-workspace.css') }}?v={{ filemtime(public_path('assets/back-end/css/vendor-workspace.css')) }}">
    @include('layouts.partials._unified-print-styles')

    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/sigma-motion/sigma-motion.css') }}?v={{ filemtime(public_path('assets/sigma-motion/sigma-motion.css')) }}">
    @stack('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/front-end/css/sigma-font.css') }}?v=20261121">
</head>

<body class="footer-offset {{ env('APP_MODE')=='demo'?'demo':'' }} v2-active" id="{{ env('APP_MODE')=='demo'?'demo':'' }}">

@if(env('APP_MODE')=='demo')
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TTLMKMHQ"
                      height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
@endif
<div class="row">
    <div class="col-12 position-fixed z-9999 mt-10rem">
        <div id="loading" class="d--none">
            <div id="loader"></div>
        </div>
    </div>
</div>
@include('layouts.vendor.partials.v2._body')

    <span class="d-none" id="text-validate-translate"
        data-required="{{ translate('this_field_is_required') }}"
        data-file-size-larger="{{ translate('file_size_is_larger') }}"
        data-max-limit-crossed="{{ translate('max_limit_crossed') }}"
        data-something-went-wrong="{{ translate('something_went_wrong!') }}"
        data-passwords-do-not-match="{{ translate('passwords_do_not_match') }}"
        data-valid-email="{{ translate('please_enter_a_valid_email') }}"
        data-password-validation="{{ translate('password_must_be_8+_chars_with_upper,_lower,_number_&_symbol') }}"
        data-file-type-not-allowed="{{ translate('Invalid_file_type_selected') }}"
    ></span>

    @include("layouts.vendor.partials._modals")
    @include("layouts.vendor.partials._toggle-modal")
    @include("layouts.vendor.partials._sign-out-modal")
    @include("layouts.vendor.partials._alert-message")

    @include("layouts.vendor.partials._translator-for-js")
    @include("layouts.vendor.partials._translated-message-container")
    @include("layouts.vendor.partials._script-partials")

    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor-v2.js') }}?v={{ filemtime(public_path('assets/back-end/js/vendor-v2.js')) }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor-account.js') }}?v={{ filemtime(public_path('assets/back-end/js/vendor-account.js')) }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor-workspace.js') }}?v={{ filemtime(public_path('assets/back-end/js/vendor-workspace.js')) }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/v2-pjax.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/full-page-print.js') }}?v={{ filemtime(public_path('assets/back-end/js/full-page-print.js')) }}"></script>

    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/sigma-confirm.js') }}?v={{ filemtime(public_path('assets/back-end/js/sigma-confirm.js')) }}"></script>
    @stack("script")
    @stack("script_2")
    <script src="{{ dynamicAsset(path: 'public/assets/sigma-motion/sigma-motion.js') }}?v={{ filemtime(public_path('assets/sigma-motion/sigma-motion.js')) }}" defer></script>
    <span hidden id="sv-avatar-config" data-url="{{ route('vendor.account.image') }}" data-msg-ok="{{ translate('profile_photo_updated') }}" data-msg-invalid="{{ translate('profile_photo_invalid') }}" data-msg-fail="{{ translate('profile_photo_failed') }}" data-msg-copied="{{ translate('account_id_copied') }}"></span>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor-avatar.js') }}?v={{ filemtime(public_path('assets/back-end/js/vendor-avatar.js')) }}" defer></script>

    @if(env('APP_MODE')=='demo')
        <script src="{{ dynamicAsset(path: 'public/js/demo.js')}}"></script>
    @endif

    <script>
        $('.notification-data-view').on('click',function (){
            let id= $(this).data('id');
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });
            $.post({
                url: "{{route('vendor.notification.index')}}",
                data: {
                    _token: '{{csrf_token()}}',
                    id: id,
                },
                beforeSend: function () {
                },
                success: function (data) {
                    $('.notification_data_new_badge'+id).fadeOut();
                    $('#NotificationModalContent').empty().html(data.view);
                    $('#NotificationModal').modal('show');
                    let notificationDataCount = $('.notification_data_new_count');
                    let notificationCount = parseInt(data.notification_count);
                    notificationCount === 0 ? notificationDataCount.fadeOut() : notificationDataCount.html(notificationCount);
                },
                complete: function () {
                },
            });
        })
        if (/MSIE \d|Trident.*rv:/.test(navigator.userAgent)) document.write(
            '<script src="{{ dynamicAsset(path: 'public/assets/back-end') }}/vendor/babel-polyfill/polyfill.min.js"><\/script>');
    </script>
    @if(env('APP_MODE') == 'demo')
        <script>
            'use strict'
            function checkDemoResetTime() {
                let currentMinute = new Date().getMinutes();
                if (currentMinute > 55 && currentMinute <= 60) {
                    $('#demo-reset-warning').addClass('active');
                } else {
                    $('#demo-reset-warning').removeClass('active');
                }
            }
            checkDemoResetTime();
            setInterval(checkDemoResetTime, 60000);
        </script>
    @endif
    @if(auth('seller')->check() && session()->pull('vendor_welcome'))
        @php
            $vendorWelcomeName = trim((string) (auth('seller')->user()->f_name ?? ''));
        @endphp
        @include('partials._welcome-dialog', [
            'welcomeTitle' => 'أهلاً بك'.($vendorWelcomeName !== '' ? ' يا '.$vendorWelcomeName : '').' في سيجما كير',
            'welcomeSubtitle' => 'تم إنشاء حسابك بنجاح',
            'welcomeBody' => 'أضف منتجك الأول الآن، وخلّيه قدام العملاء اللي بيدوّروا على المستلزمات والأجهزة الطبية، وابدأ تستقبل طلباتك.',
            'welcomeSteps' => [],
            'welcomeButton' => 'أضف منتجك الآن',
            'welcomeButtonUrl' => route('vendor.products.add'),
            'welcomeLater' => 'لاحقًا',
        ])
    @endif
</body>
<script src="{{ dynamicAsset(path: 'public/assets/front-end/js/egypt-phone-validation.js') }}?v=20261121" defer></script>

</html>

<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <title>نسيت كلمة السر؟ — سيجما</title>
    <link rel="icon" href="{{ getStorageImages(path: getWebConfig(name: 'company_fav_icon'), type: 'backend-logo') }}">
    <link rel="stylesheet" href="{{ asset('assets/front-end/css/sigma-font.css') }}?v=20261121">
    <link rel="stylesheet" href="{{ asset('assets/front-end/css/sigma-account-help.css') }}?v=20261125">
</head>
@php
    $logo = getStorageImages(path: getWebConfig(name: 'company_web_logo'), type: 'backend-logo');
    $type = old('type', $type);
    $loginUrls = ['customer' => route('customer.auth.login'), 'vendor' => route('vendor.auth.login')];
@endphp
<body class="ah-body">
<div class="ah-split">
    <main class="ah-panel">
        <div class="ah-card">
            <a class="ah-mobile-logo" href="{{ route('home') }}"><img src="{{ $logo }}" alt="سيجما"></a>
            <h1 class="ah-title">نسيت كلمة السر؟</h1>

            {{-- Field errors show under their field; anything else (e.g. too many tries) shows here. --}}
            @if($errors->any() && !$errors->hasAny(['name', 'phone', 'email']))<p class="ah-alert ah-alert-error" role="alert">{{ $errors->first() }}</p>@endif

            <form method="post" action="{{ route('password-help.store') }}" novalidate data-password-help>
                @csrf
                <fieldset class="ah-field" style="border:0;padding:0;margin:0 0 18px">
                    <legend class="ah-label">نوع الحساب</legend>
                    <div class="ah-seg">
                        <label><input type="radio" name="type" value="customer" @checked($type === 'customer')><span>عميل</span></label>
                        <label><input type="radio" name="type" value="vendor" @checked($type === 'vendor')><span>تاجر</span></label>
                    </div>
                </fieldset>

                <label class="ah-field">
                    <span class="ah-label">الاسم</span>
                    <input class="ah-input" name="name" value="{{ old('name') }}" maxlength="100" autocomplete="name" required @if($errors->has('name')) aria-invalid="true" @endif>
                    @error('name')<span class="ah-error">{{ $message }}</span>@enderror
                </label>

                <label class="ah-field">
                    <span class="ah-label">رقم الموبايل المسجل</span>
                    <input class="ah-input" name="phone" value="{{ old('phone') }}" inputmode="tel" maxlength="20" placeholder="01xxxxxxxxx" dir="ltr" autocomplete="tel-national" required @if($errors->has('phone')) aria-invalid="true" @endif>
                    @error('phone')<span class="ah-error" role="alert">{{ $message }}</span>@enderror
                </label>

                <label class="ah-field">
                    <span class="ah-label">البريد الإلكتروني <span class="ah-optional">(اختياري)</span></span>
                    <input class="ah-input" type="email" name="email" value="{{ old('email') }}" maxlength="191" dir="ltr" autocomplete="email" @if($errors->has('email')) aria-invalid="true" @endif>
                    @error('email')<span class="ah-error">{{ $message }}</span>@enderror
                </label>

                <div class="ah-actions">
                    <button class="ah-btn ah-btn-primary" type="submit">تواصل مع الدعم</button>
                    <a class="ah-btn ah-btn-ghost" href="{{ $loginUrls[$type] ?? $loginUrls['customer'] }}" data-login-link>العودة لتسجيل الدخول</a>
                </div>
            </form>
        </div>
    </main>

    <aside class="ah-art">
        <a class="ah-logo" href="{{ route('home') }}"><img src="{{ $logo }}" alt="سيجما"></a>
        <div class="ah-scene">
            @include('account-help._laptop')
            <img class="ah-supplies" src="{{ asset('assets/front-end/img/media/sigma-medical-registration.webp') }}" alt="أجهزة ومستلزمات طبية" width="1536" height="1024">
        </div>
        <p class="ah-slogan">تحكّم في مشترياتك بذكاء ونمِّ أعمالك</p>
    </aside>
</div>
<script>
(() => {
    const form = document.querySelector('[data-password-help]');
    const link = form.querySelector('[data-login-link]');
    const urls = @json($loginUrls);
    form.querySelectorAll('input[name="type"]').forEach(input => input.addEventListener('change', () => { link.href = urls[input.value]; }));
})();
</script>
</body>
</html>

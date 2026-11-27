<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <title>حسابك موقوف مؤقتًا — سيجما</title>
    <link rel="icon" href="{{ getStorageImages(path: getWebConfig(name: 'company_fav_icon'), type: 'backend-logo') }}">
    <link rel="stylesheet" href="{{ asset('assets/front-end/css/sigma-font.css') }}?v=20261121">
    <link rel="stylesheet" href="{{ asset('assets/front-end/css/sigma-account-help.css') }}?v=20261125">
</head>
<body class="ah-body">
<main class="ah-center">
    <section class="ah-box" aria-labelledby="suspended-title">
        <span class="ah-icon" aria-hidden="true">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/></svg>
        </span>
        <h1 class="ah-title" id="suspended-title">حسابك موقوف مؤقتًا</h1>
        <p class="ah-text">@if($audience === 'customer')الإدارة وقفت حسابك مؤقتًا، فمش هتقدر تشتري أو تستخدم السلة وحسابك لحد ما يرجع. تقدر تتصفح المنتجات عادي، وتراسل الدعم وتعرف السبب.@else الإدارة وقفت الحساب مؤقتًا. تقدر تراسل الدعم وتعرف السبب، وأول ما الحساب يرجع هتقدر تستخدمه عادي.@endif</p>
        <div class="ah-actions">
            <a class="ah-btn ah-btn-primary" href="{{ $supportUrl }}">راسل الإدارة</a>
            @if($audience === 'customer')<a class="ah-btn ah-btn-ghost" href="{{ route('home') }}">تصفح المنتجات</a>@endif
            <a class="ah-btn ah-btn-ghost" href="{{ $logoutUrl }}">تسجيل الخروج</a>
        </div>
    </section>
</main>
</body>
</html>

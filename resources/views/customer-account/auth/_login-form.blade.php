@php
    $context = $context ?? 'page';
    $rid = 'sa-login-'.$context;
    $returnUrl = $keepCustomerLoginRedirectUrl ?? (request()->routeIs('customer.auth.login') ? route('user-profile') : url()->full());
    $social = $web_config['customer_login_options']['social_login'] ?? 0;
@endphp
<h1 class="sa-title" style="font-size:24px">أهلًا بعودتك</h1>
<p class="sa-sub">سجّل دخولك واستمتع بأحدث عروض Sigma.</p>
<form action="{{ route('customer.auth.login') }}" id="customer-login-form" method="post" class="sa-form customer-centralize-login-form" autocomplete="on">
    @csrf
    <input type="hidden" name="keep_customer_login_redirect_url" value="{{ $returnUrl }}">
    <input type="hidden" name="login_type" value="manual-login">
    <div class="sa-field">
        <label for="{{ $rid }}-id">رقم الموبايل أو البريد</label>
        <div class="sa-control"><i class="bi bi-person" aria-hidden="true"></i>
            <input id="{{ $rid }}-id" name="user_identity" class="auth-email-input" type="text" autocomplete="username" inputmode="email" dir="ltr" style="text-align:right" value="{{ old('user_identity') }}" required>
        </div>
    </div>
    <div class="sa-field">
        <label for="{{ $rid }}-pw">كلمة المرور</label>
        <div class="sa-control"><i class="bi bi-lock" aria-hidden="true"></i>
            <input id="{{ $rid }}-pw" name="password" class="auth-password-input" type="password" autocomplete="current-password" required>
            <button type="button" class="sa-eye" data-sa-eye="{{ $rid }}-pw" aria-label="إظهار كلمة المرور"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
    </div>
    <div class="sa-row">
        <label class="sa-check" for="{{ $rid }}-remember"><input type="checkbox" id="{{ $rid }}-remember" name="remember" {{ old('remember') ? 'checked' : '' }}> تذكرني</label>
        <a class="sa-link" href="{{ route('password-help', ['type' => 'customer']) }}">نسيت كلمة المرور؟</a>
    </div>
    <button type="submit" id="customerLoginBtn" class="sa-submit">تسجيل الدخول</button>
</form>
@if($social && !empty($web_config['customer_social_login_options']))
    <p class="sa-or">أو</p>
    <div class="sa-social">
        @foreach($web_config['customer_social_login_options'] as $key => $enabled)
            @if($enabled && $key != 'apple')
                <a href="{{ route('customer.auth.service-login', $key) }}"><img src="{{ theme_asset('assets/img/svg/'.$key.'.svg') }}" alt="">{{ translate($key) }}</a>
            @endif
        @endforeach
    </div>
@endif
@include('customer-account.auth._scripts')

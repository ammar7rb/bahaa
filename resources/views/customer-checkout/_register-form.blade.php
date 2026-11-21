@php($rid = $rid ?? 'customer')
<form method="post" action="{{ route('customer.auth.checkout-register') }}" data-checkout-onboarding-form>
    @csrf
    <div class="form-group mb-4">
        <label for="{{ $rid }}-name">الاسم <span class="text-danger" aria-hidden="true">*</span></label>
        <input class="form-control fs-16" id="{{ $rid }}-name" name="name" autocomplete="name" maxlength="100" required value="{{ old('name') }}">
    </div>
    <div class="form-group mb-4">
        <label for="{{ $rid }}-phone">رقم الموبايل <span class="text-danger" aria-hidden="true">*</span></label>
        <input data-egypt-phone class="form-control fs-16" id="{{ $rid }}-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" required value="{{ old('phone') }}" aria-describedby="{{ $rid }}-phone-hint">
        <small class="text-muted" id="{{ $rid }}-phone-hint">رقم موبايل مصري يبدأ بـ 010 أو 011 أو 012 أو 015.</small>
    </div>
    <div class="form-group mb-4">
        <label for="{{ $rid }}-password">كلمة المرور <span class="text-danger" aria-hidden="true">*</span></label>
        <input class="form-control fs-16" id="{{ $rid }}-password" name="password" type="password" autocomplete="new-password" minlength="6" maxlength="128" required aria-describedby="{{ $rid }}-password-hint">
        <small class="text-muted" id="{{ $rid }}-password-hint">6 أحرف على الأقل. استخدمها لتسجيل الدخول لاحقًا.</small>
    </div>
    <div class="alert alert-danger d-none" role="alert" data-checkout-form-errors></div>
    <button class="btn btn-primary w-100" type="submit" data-loading-label="جارٍ إنشاء الحساب…">إنشاء الحساب واستكمال الطلب</button>
    <p class="small text-muted mt-2 mb-0" data-checkout-form-status role="status" aria-live="polite"></p>
</form>
<p class="mt-4 mb-0 checkout-login-line">رقمك مسجل بالفعل؟ <a class="checkout-login-link" href="{{ route('customer.auth.checkout-register', ['login' => 1]) }}">سجّل الدخول بحسابك</a></p>

@php
    // mode: page | modal (account sign-up) or checkout (sign-up that continues the order).
    $mode = $mode ?? 'page';
    $checkout = $mode === 'checkout';
    $rid = 'sa-reg-'.($uid ?? $mode);
@endphp
@if($checkout)
    <p class="sa-note"><i class="bi bi-bag-check" aria-hidden="true"></i> منتجاتك محفوظة في السلة</p>
@endif
<h1 class="sa-title" style="font-size:24px">أنشئ حسابك</h1>
<p class="sa-sub">{{ $checkout ? 'ثلاث بيانات وتكمل طلبك.' : 'بيانات بسيطة وتبدأ الطلب.' }}</p>
<form method="post" class="sa-form" autocomplete="on"
      @if($checkout) action="{{ route('customer.auth.checkout-register') }}" data-checkout-onboarding-form
      @else action="{{ route('customer.auth.sign-up') }}" data-sa-ajax @endif>
    @csrf
    <div class="sa-field">
        <label for="{{ $rid }}-name">الاسم</label>
        <div class="sa-control"><i class="bi bi-person" aria-hidden="true"></i>
            <input id="{{ $rid }}-name" name="{{ $checkout ? 'name' : 'f_name' }}" type="text" autocomplete="name" maxlength="100" value="{{ old($checkout ? 'name' : 'f_name') }}" required>
        </div>
    </div>
    <div class="sa-field">
        <label for="{{ $rid }}-phone">رقم الموبايل</label>
        <div class="sa-control" data-sa-phone><span class="sa-cc" aria-hidden="true">+20</span>
            <input id="{{ $rid }}-phone" name="phone" type="tel" data-egypt-phone inputmode="tel" autocomplete="tel" dir="ltr" placeholder="01xxxxxxxxx" value="{{ old('phone') }}" required aria-describedby="{{ $rid }}-phone-hint">
            <span class="sa-tick" aria-hidden="true"><i class="bi bi-check-circle-fill"></i></span>
        </div>
        <small class="sa-hint" id="{{ $rid }}-phone-hint">يبدأ بـ 010 أو 011 أو 012 أو 015</small>
    </div>
    <div class="sa-field">
        <label for="{{ $rid }}-pw">كلمة المرور</label>
        <div class="sa-control"><i class="bi bi-lock" aria-hidden="true"></i>
            <input id="{{ $rid }}-pw" name="password" type="password" autocomplete="new-password" minlength="6" maxlength="128" required data-sa-meter="{{ $rid }}-meter">
            <button type="button" class="sa-eye" data-sa-eye="{{ $rid }}-pw" aria-label="إظهار كلمة المرور"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
        <div class="sa-meter" id="{{ $rid }}-meter" data-level="0" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
        <small class="sa-hint">6 أحرف أو أرقام على الأقل</small>
    </div>
    <label class="sa-check sa-terms" for="{{ $rid }}-terms">
        <input type="checkbox" id="{{ $rid }}-terms" name="terms_accepted" value="1" required>
        <span>أوافق على <a class="sa-link" href="{{ url('/business-page/terms-and-conditions') }}" target="_blank" rel="noopener">الشروط والأحكام</a> وسياسة الخصوصية</span>
    </label>
    @if($checkout)<div class="sa-alert d-none" role="alert" data-checkout-form-errors></div>@endif
    <button class="sa-submit" id="{{ $checkout ? 'sa-checkout-submit' : 'customer-sign-up-btn' }}" type="submit" @if($checkout) data-loading-label="جارٍ إنشاء الحساب…" @endif>{{ $checkout ? 'إنشاء الحساب وإكمال الطلب' : 'إنشاء الحساب' }}</button>
    @if($checkout)<p class="sa-status" data-checkout-form-status role="status" aria-live="polite"></p>@endif
</form>
<script src="{{ dynamicAsset(path: 'public/assets/front-end/js/egypt-phone-validation.js') }}?v=20261121" defer></script>
@include('customer-account.auth._scripts')

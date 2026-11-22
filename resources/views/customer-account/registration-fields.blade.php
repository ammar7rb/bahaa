@csrf
<div class="cr-form">
    <div class="cr-field">
        <label for="registration-first-name">{{ translate('first_name') }} <span class="text-danger" aria-hidden="true">*</span></label>
        <div class="cr-input"><i class="bi bi-person" aria-hidden="true"></i>
            <input class="form-control" id="registration-first-name" name="f_name" type="text" autocomplete="given-name" maxlength="100" value="{{ old('f_name') }}" placeholder="الاسم" required>
        </div>
    </div>
    <div class="cr-field">
        <label for="registration-phone">{{ translate('phone') }} <span class="text-danger" aria-hidden="true">*</span></label>
        <div class="cr-input"><i class="bi bi-telephone" aria-hidden="true"></i>
            <input class="form-control" id="registration-phone" name="phone" type="tel" data-egypt-phone inputmode="tel" autocomplete="tel" dir="ltr" placeholder="01xxxxxxxxx" value="{{ old('phone') }}" required>
        </div>
    </div>
    <div class="cr-field">
        <label for="registration-password">{{ translate('password') }} <span class="text-danger" aria-hidden="true">*</span></label>
        <div class="cr-input"><i class="bi bi-lock" aria-hidden="true"></i>
            <input class="form-control" id="registration-password" name="password" type="password" autocomplete="new-password" minlength="6" maxlength="255" placeholder="6 أحرف على الأقل" required>
            <button type="button" class="cr-toggle" data-cr-toggle="registration-password" aria-label="إظهار كلمة المرور"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
        <small class="cr-hint">استخدم 6 أحرف أو أرقام على الأقل.</small>
    </div>
    <label class="cr-terms" for="registration-terms">
        <input type="checkbox" id="registration-terms" name="terms_accepted" value="1" required>
        <span>أوافق على <a href="{{ url('/business-page/terms-and-conditions') }}" target="_blank" rel="noopener">الشروط والأحكام</a> وسياسة الخصوصية</span>
    </label>
    <button class="btn btn-primary btn--primary cr-submit" id="customer-sign-up-btn" type="submit">{{ translate('sign_up') }}</button>
    <p class="cr-perks"><i class="bi bi-gift" aria-hidden="true"></i> سجّل الآن واستمتع بالخصومات والعروض</p>
</div>
<script>
    (function () {
        document.querySelectorAll('[data-cr-toggle]').forEach(function (button) {
            if (button.dataset.ready) return;
            button.dataset.ready = '1';
            button.addEventListener('click', function () {
                var input = document.getElementById(button.dataset.crToggle);
                if (!input) return;
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.setAttribute('aria-label', show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
                button.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            });
        });
    })();
</script>

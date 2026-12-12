@once
<script>
(function () {
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-sa-eye]');
        if (!button) return;
        var input = document.getElementById(button.dataset.saEye);
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-label', show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
        button.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
    document.addEventListener('input', function (event) {
        var input = event.target;
        if (input.matches && input.matches('[data-sa-meter]')) {
            var value = input.value, level = 0;
            if (value.length >= 6) level++;
            if (value.length >= 8 && /[A-Za-z]/.test(value) && /\d/.test(value)) level++;
            if (value.length >= 10 && /[A-Z]/.test(value) && /[a-z]/.test(value)) level++;
            if (value.length >= 12 && /[^A-Za-z0-9]/.test(value)) level++;
            var meter = document.getElementById(input.dataset.saMeter);
            if (meter) meter.dataset.level = value ? Math.max(level, 1) : 0;
        }
        var wrap = input.closest && input.closest('[data-sa-phone]');
        if (wrap) {
            var digits = input.value.replace(/\D/g, '').replace(/^20/, '0');
            var ok = /^01[0125]\d{8}$/.test(digits);
            wrap.classList.toggle('is-ok', ok);
            wrap.classList.toggle('is-bad', !ok && digits.length >= 11);
        }
    });
    // Account sign-up (page and modal): same request and responses as before, with a busy state.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.matches || !form.matches('form[data-sa-ajax]') || !window.jQuery) return;
        event.preventDefault();
        var $ = window.jQuery, button = form.querySelector('button[type="submit"]');
        var show = function (text) { window.toastr ? toastr.error(text) : alert(text); };
        $.ajax({
            type: 'POST', url: form.action, data: $(form).serialize(),
            beforeSend: function () { if (button) button.disabled = true; $('#loading').addClass('d-grid'); },
            success: function (response) {
                if (response.errors) { response.errors.forEach(function (item) { show(item.message); }); }
                else if (response.error) { show(response.error); }
                else if (response.status === 1 && window.toastr) { toastr.success(response.message); }
                if (response && response.redirect_url) window.location.href = response.redirect_url;
            },
            error: function (xhr) {
                var data = xhr.responseJSON;
                if (data && data.error) show(data.error);
                else if (data && data.errors) { $.each(data.errors, function (key, value) { show(typeof value === 'string' ? value : (value.message || value[0])); }); }
                else show('تعذر إنشاء الحساب. حدّث الصفحة وحاول مرة أخرى.');
            },
            complete: function () { if (button) button.disabled = false; $('#loading').removeClass('d-grid'); }
        });
    });
})();
</script>
@endonce

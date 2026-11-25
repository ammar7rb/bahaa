<script src="{{ dynamicAsset(path: 'public/assets/front-end/js/egypt-phone-validation.js') }}?v=20261121" defer></script>
@guest('customer')
<dialog class="checkout-register-dialog" id="checkout-register-dialog" aria-labelledby="checkout-register-dialog-title" dir="rtl">
    <div class="checkout-register-head">
        <h2 id="checkout-register-dialog-title">أنشئ حسابك، وأكمل طلبك</h2>
        <button type="button" class="checkout-register-close" data-checkout-register-close aria-label="إغلاق"><span aria-hidden="true">&times;</span></button>
    </div>
    <p class="checkout-register-sub">المنتجات التي اخترتها محفوظة في سلتك.</p>
    @include('customer-checkout._register-form', ['rid' => 'modal'])
</dialog>
<style>
.checkout-register-dialog{width:min(480px,calc(100vw - 24px));max-height:calc(100vh - 24px);padding:26px 26px 22px;border:1px solid #dce4f0;border-radius:20px;background:#fff;color:#172942;box-shadow:0 24px 64px rgba(23,41,66,.28);overflow-y:auto;font-family:inherit}
.checkout-register-dialog::backdrop{background:rgba(15,23,42,.5);backdrop-filter:blur(2px)}
.checkout-register-dialog[open]{animation:checkout-register-in .22s ease-out}
@keyframes checkout-register-in{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:none}}
.checkout-register-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:6px}
.checkout-register-head h2{margin:0;font-size:22px;font-weight:700;line-height:1.5}
.checkout-register-close{flex:0 0 auto;width:40px;height:40px;border:0;border-radius:10px;background:#f4f7fc;color:#52627a;font-size:24px;line-height:1;cursor:pointer}
.checkout-register-close:hover{background:#e6edf8;color:#172942}
.checkout-register-sub{margin:0 0 20px;color:#52627a;font-size:14px}
.checkout-register-dialog .form-group{margin-bottom:16px!important}
.checkout-register-dialog label{font-weight:600;font-size:14px;margin-bottom:6px}
.checkout-register-dialog .form-control{min-height:48px;border-radius:12px}
.checkout-login-link{color:#0b6bcb;font-weight:700;text-decoration:underline;text-underline-offset:3px}
.checkout-login-link:hover{color:#084f99}
@media(prefers-reduced-motion:reduce){.checkout-register-dialog[open]{animation:none}}
</style>
<script>
(function () {
    var dialog = document.getElementById('checkout-register-dialog');
    var cartUrl = @json(route('customer.auth.checkout-register'));
    // Used by «اشترِ الآن»: open the sign-up form (or the sign-up page without dialog support).
    window.sigmaOpenCheckoutRegister = function () {
        if (dialog && typeof dialog.showModal === 'function') {
            if (!dialog.open) dialog.showModal();
            var first = dialog.querySelector('input');
            if (first) first.focus();
            return;
        }
        window.location.assign(cartUrl);
    };
    document.addEventListener('click', function (event) {
        if (!window.location.pathname.includes('shop-cart')) return;
        var button = event.target.closest('.action-checkout-function, #proceed-to-next-action');
        if (!button || button.disabled || button.classList.contains('custom-disabled')) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (dialog && typeof dialog.showModal === 'function') {
            if (!dialog.open) dialog.showModal();
            var first = dialog.querySelector('input');
            if (first) first.focus();
        } else {
            window.location.assign(cartUrl);
        }
    }, true);
    if (!dialog) return;
    dialog.addEventListener('click', function (event) {
        if (event.target === dialog || event.target.closest('[data-checkout-register-close]')) dialog.close();
    });
    var form = dialog.querySelector('form');
    var box = dialog.querySelector('[data-checkout-form-errors]');
    var submit = form.querySelector('button[type="submit"]');
    var status = form.querySelector('[data-checkout-form-status]');
    var label = submit.textContent;
    function busy(on) {
        submit.disabled = on;
        submit.textContent = on ? submit.dataset.loadingLabel : label;
        form.setAttribute('aria-busy', on ? 'true' : 'false');
        if (status) status.textContent = on ? submit.dataset.loadingLabel : '';
    }
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        box.classList.add('d-none');
        if (!form.reportValidity()) return;
        busy(true);
        fetch(form.action, {method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (response) { return response.json().catch(function () { return {}; }).then(function (data) { return {ok: response.ok, status: response.status, data: data}; }); })
            .then(function (result) {
                if (result.ok && result.data.redirect) { window.location.assign(result.data.redirect); return; }
                var messages = [];
                if (result.data && result.data.errors) Object.keys(result.data.errors).forEach(function (key) { messages = messages.concat(result.data.errors[key]); });
                else if (result.data && result.data.message) messages.push(result.data.message);
                if (!messages.length) messages.push('تعذر إنشاء الحساب. حدّث الصفحة وحاول مرة أخرى.');
                box.innerHTML = '';
                messages.forEach(function (text) { var p = document.createElement('div'); p.textContent = text; box.appendChild(p); });
                box.classList.remove('d-none');
                busy(false);
            })
            .catch(function () {
                box.textContent = 'تعذر الاتصال. تحقق من الإنترنت وحاول مرة أخرى.';
                box.classList.remove('d-none');
                busy(false);
            });
    }, true);
})();
</script>
@endguest

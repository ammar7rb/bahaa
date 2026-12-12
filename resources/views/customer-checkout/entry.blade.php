<script src="{{ dynamicAsset(path: 'public/assets/front-end/js/egypt-phone-validation.js') }}?v=20261121" defer></script>
@guest('customer')
<dialog class="checkout-register-dialog" id="checkout-register-dialog" aria-label="إنشاء حساب لإتمام الطلب" dir="rtl">
    <button type="button" class="sa-close" data-checkout-register-close aria-label="إغلاق">&times;</button>
    @component('customer-account.auth._frame', ['active' => 'register', 'context' => 'checkout'])
        @include('customer-account.auth._register-form', ['mode' => 'checkout', 'uid' => 'dialog'])
    @endcomponent
</dialog>
<style>
.checkout-register-dialog{width:min(460px,calc(100vw - 20px));max-height:calc(100vh - 20px);padding:0;border:0;border-radius:22px;background:transparent;overflow:visible}
.checkout-register-dialog .sa{max-height:calc(100vh - 20px);overflow:auto}
.checkout-register-dialog>.sa-close{position:absolute;top:10px;inset-inline-start:10px;z-index:3}
.checkout-register-dialog::backdrop{background:rgba(15,23,42,.55);backdrop-filter:blur(2px)}
.checkout-register-dialog[open]{animation:checkout-register-in .22s ease-out}
@keyframes checkout-register-in{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:none}}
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

/* In-page confirmation for forms marked with data-confirm-message (replaces the browser's confirm box). */
(function () {
    'use strict';
    if (window.sigmaConfirmReady) return;
    window.sigmaConfirmReady = true;
    var dialog;
    function build() {
        dialog = document.createElement('dialog');
        dialog.className = 'sigma-confirm';
        dialog.setAttribute('dir', document.documentElement.getAttribute('dir') || 'rtl');
        dialog.innerHTML = '<div class="sigma-confirm__icon" aria-hidden="true">?</div><h2 class="sigma-confirm__title"></h2><p class="sigma-confirm__text"></p>' +
            '<div class="sigma-confirm__actions"><button type="button" class="btn btn-outline-secondary" data-sigma-cancel>رجوع</button><button type="button" class="btn btn-primary" data-sigma-ok>تأكيد</button></div>';
        document.body.appendChild(dialog);
        var style = document.createElement('style');
        style.textContent = '.sigma-confirm{width:min(420px,calc(100vw - 32px));padding:24px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:18px;background:var(--bs-body-bg,#fff);color:inherit;text-align:center;box-shadow:0 24px 60px rgba(15,23,42,.3)}' +
            '.sigma-confirm::backdrop{background:rgba(15,23,42,.55);backdrop-filter:blur(2px)}' +
            '.sigma-confirm__icon{display:grid;place-items:center;width:52px;height:52px;margin:0 auto 12px;border-radius:50%;background:rgba(37,99,235,.14);color:#2563eb;font-size:24px;font-weight:800}' +
            '.sigma-confirm.is-danger .sigma-confirm__icon{background:rgba(220,38,38,.14);color:#dc2626}' +
            '.sigma-confirm__title{font-size:18px;font-weight:800;margin:0 0 6px}.sigma-confirm__text{margin:0 0 20px;color:var(--bs-secondary-color,#5b6b80);font-size:14px}' +
            '.sigma-confirm__actions{display:flex;gap:10px;justify-content:center}.sigma-confirm__actions .btn{min-width:110px;min-height:42px;border-radius:12px}';
        document.head.appendChild(style);
    }
    window.sigmaConfirm = function (options) {
        if (!dialog) build();
        if (typeof dialog.showModal !== 'function') return Promise.resolve(window.confirm(options.text || options.title));
        dialog.classList.toggle('is-danger', !!options.danger);
        dialog.querySelector('.sigma-confirm__title').textContent = options.title || 'تأكيد';
        dialog.querySelector('.sigma-confirm__text').textContent = options.text || '';
        var ok = dialog.querySelector('[data-sigma-ok]');
        ok.textContent = options.okLabel || 'تأكيد';
        ok.className = 'btn ' + (options.danger ? 'btn-danger' : 'btn-primary');
        return new Promise(function (resolve) {
            function done(value) {
                dialog.removeEventListener('cancel', onCancel);
                ok.onclick = null; dialog.querySelector('[data-sigma-cancel]').onclick = null;
                dialog.close(); resolve(value);
            }
            function onCancel(event) { event.preventDefault(); done(false); }
            dialog.addEventListener('cancel', onCancel);
            ok.onclick = function () { done(true); };
            dialog.querySelector('[data-sigma-cancel]').onclick = function () { done(false); };
            dialog.showModal();
            ok.focus();
        });
    };
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.matches || !form.matches('form[data-confirm-message]') || form.dataset.sigmaConfirmed === '1') return;
        event.preventDefault();
        event.stopImmediatePropagation();
        var submitter = event.submitter;
        window.sigmaConfirm({title: form.dataset.confirmTitle, text: form.dataset.confirmMessage, okLabel: form.dataset.confirmOk, danger: form.dataset.confirmDanger === '1'})
            .then(function (yes) {
                if (!yes) return;
                form.dataset.sigmaConfirmed = '1';
                form.dispatchEvent(new CustomEvent('sigma:confirmed'));
                if (form.requestSubmit) form.requestSubmit(submitter && submitter.form === form ? submitter : undefined); else form.submit();
            });
    }, true);
})();

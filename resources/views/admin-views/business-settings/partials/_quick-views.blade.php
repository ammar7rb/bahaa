{{-- One add-views window per page. Open it from any element with data-quick-views="{id, name, actual, added}". --}}
@once
<dialog class="qv-dialog" id="quick-views-dialog" aria-labelledby="qv-title">
    <form method="post" action="{{ route('admin.settings.product-views.quick') }}" data-qv-form>
        @csrf
        <input type="hidden" name="product_id" data-qv-id>
        <header><h2 id="qv-title">إضافة مشاهدات</h2><button type="button" class="qv-close" data-qv-close aria-label="إغلاق">&times;</button></header>
        <p class="qv-name" data-qv-name></p>
        <dl class="qv-counts">
            <div><dt>زيارات حقيقية</dt><dd data-qv-actual>0</dd></div>
            <div><dt>مضافة من الإدارة</dt><dd data-qv-added>0</dd></div>
            <div class="is-total"><dt>التاجر بيشوف دلوقتي</dt><dd data-qv-total>0</dd></div>
        </dl>
        <label class="qv-amount" for="qv-amount">عدد المشاهدات اللي هتتضاف
            <input id="qv-amount" class="form-control" type="number" name="amount" min="1" max="1000000" required inputmode="numeric" placeholder="مثلًا 50">
        </label>
        <p class="qv-after" data-qv-after aria-live="polite"></p>
        <p class="qv-status" data-qv-status role="status" hidden></p>
        <footer><button type="button" class="btn btn-outline-secondary" data-qv-close>إلغاء</button><button type="submit" class="btn btn-primary" data-qv-submit>إضافة</button></footer>
    </form>
</dialog>
<style>
.qv-dialog{width:min(440px,calc(100% - 32px));padding:0;border:1px solid var(--v2-border,#dbe4f0);border-radius:16px;background:var(--v2-surface,#fff);color:var(--v2-fg,#172942)}
.qv-dialog::backdrop{background:rgb(5 12 25 / .55)}
.qv-dialog form{display:grid;gap:14px;padding:20px}
.qv-dialog header{display:flex;justify-content:space-between;align-items:center}
.qv-dialog h2{margin:0;font-size:18px;font-weight:800}
.qv-close{border:0;background:none;color:var(--v2-fg-dim,#5a6b82);font-size:24px;line-height:1;cursor:pointer}
.qv-name{margin:0;font-weight:700;color:var(--v2-fg-dim,#5a6b82)}
.qv-counts{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:0}
.qv-counts div{padding:10px;border:1px solid var(--v2-border,#dbe4f0);border-radius:12px;text-align:center}
.qv-counts dt{font-size:12px;font-weight:600;color:var(--v2-fg-dim,#5a6b82)}
.qv-counts dd{margin:4px 0 0;font-size:20px;font-weight:800;font-variant-numeric:tabular-nums}
.qv-counts .is-total{background:var(--v2-primary-soft,#eef3fb);border-color:var(--v2-primary,#1a428a)}
.qv-amount{display:grid;gap:6px;margin:0;font-weight:700}
.qv-after{margin:0;min-height:1.4em;font-size:13px;color:var(--v2-fg-dim,#5a6b82)}
.qv-status{margin:0;padding:8px 12px;border-radius:10px;background:#fdeceb;color:#a4231a;font-size:13px}
.qv-status.is-ok{background:#e1f4e8;color:#14603a}
.qv-dialog footer{display:flex;justify-content:flex-end;gap:8px}
</style>
<script>
(function () {
    var dialog = document.getElementById('quick-views-dialog');
    if (!dialog || !dialog.showModal) return;
    var form = dialog.querySelector('[data-qv-form]');
    var field = form.querySelector('[name=amount]');
    var status = form.querySelector('[data-qv-status]');
    var submit = form.querySelector('[data-qv-submit]');
    var current = null, opener = null;
    var fmt = function (n) { return new Intl.NumberFormat('en').format(n); };
    function paint() {
        form.querySelector('[data-qv-actual]').textContent = fmt(current.actual);
        form.querySelector('[data-qv-added]').textContent = fmt(current.added);
        form.querySelector('[data-qv-total]').textContent = fmt(current.actual + current.added);
        var amount = parseInt(field.value, 10);
        form.querySelector('[data-qv-after]').textContent = amount > 0 ? 'بعد الإضافة التاجر هيشوف ' + fmt(current.actual + current.added + amount) + ' مشاهدة.' : '';
    }
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-quick-views]');
        if (!trigger) return;
        event.preventDefault();
        opener = trigger;
        current = JSON.parse(trigger.dataset.quickViews);
        form.querySelector('[data-qv-id]').value = current.id;
        form.querySelector('[data-qv-name]').textContent = current.name;
        field.value = ''; status.hidden = true; submit.disabled = false;
        paint();
        dialog.showModal();
        field.focus();
    });
    dialog.querySelectorAll('[data-qv-close]').forEach(function (button) { button.addEventListener('click', function () { dialog.close(); }); });
    dialog.addEventListener('close', function () { if (opener && opener.isConnected) opener.focus(); });
    field.addEventListener('input', paint);
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        submit.disabled = true; status.hidden = true;
        try {
            var response = await fetch(form.action, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'}, body: new FormData(form)});
            var body = await response.json().catch(function () { return {}; });
            if (!response.ok) throw new Error(body.message || (body.errors && Object.values(body.errors)[0][0]) || 'تعذرت الإضافة؛ حاول تاني.');
            current.actual = body.totals.actual; current.added = body.totals.added;
            // Refresh the numbers shown on the page for this product, then close.
            document.querySelectorAll('[data-qv-product="' + current.id + '"]').forEach(function (holder) {
                ['actual', 'added', 'total'].forEach(function (key) { var cell = holder.querySelector('[data-qv-show="' + key + '"]'); if (cell) cell.textContent = fmt(body.totals[key]); });
            });
            if (opener) opener.dataset.quickViews = JSON.stringify(current);
            if (window.toastMagic) window.toastMagic.success(body.message); else if (window.toastr) window.toastr.success(body.message);
            dialog.close();
        } catch (error) {
            status.textContent = error.message; status.className = 'qv-status'; status.hidden = false; submit.disabled = false;
        }
    });
})();
</script>
@endonce

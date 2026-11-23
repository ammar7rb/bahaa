@extends('layouts.admin.app')

@section('title', 'إعادة تعيين منتج لتاجر')

@section('content')
@php($line = $workItem->line)
@php($order = $workItem->order)
@php($productName = $line ? (json_decode($line->getRawOriginal('product_details') ?? '{}', true)['name'] ?? null) : null)
<div class="content container-fluid ra-page" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start mb-3">
        <div>
            <h1 class="page-header-title mb-1">إعادة تعيين المنتج #{{ $line?->id }}</h1>
            <p class="text-muted mb-0">الطلب #{{ $order->id }} · التاجر الحالي: {{ $workItem->seller?->shop?->name ?? '#'.$workItem->seller_id }}</p>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('admin.orders.center') }}">مركز الطلبات</a>
    </div>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <div class="ra-original">
        <div>
            <span class="ra-label">المنتج الأصلي</span>
            <a href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $workItem->product_id]) }}" target="_blank" rel="noopener" class="fw-bold">{{ $productName ?? 'منتج #'.$workItem->product_id }}</a>
            <small class="text-muted">الكمية {{ $line?->qty ?? 1 }} · افتحه وراجع مواصفاته قبل الاختيار</small>
        </div>
        <span class="ra-hint">{{ $workItem->status === 'awaiting_admin' ? 'الاختيار بيتحفظ وترجع لمراجعة الطلب قبل الإرسال.' : 'المنتج هيتنقل للتاجر الجديد وترجع لمراجعة الطلب قبل الإرسال.' }}</span>
    </div>

    <section class="card ra-card" aria-labelledby="ra-candidates-title">
        <div class="card-header ra-card-head">
            <h2 class="ra-title" id="ra-candidates-title">تجار عندهم نفس المنتج</h2>
            <form method="get" class="ra-search" role="search">
                <input class="form-control" name="q" value="{{ request('q') }}" maxlength="100" placeholder="ابحث باسم التاجر" aria-label="ابحث باسم التاجر">
                <button class="btn btn-outline-primary" aria-label="بحث"><i class="fi fi-rr-search" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ra-vendors" title="كل التجار"><i class="fi fi-rr-users" aria-hidden="true"></i> كل التجار</button>
            </form>
        </div>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>التاجر</th><th>المنتج</th><th>سعر التاجر</th><th>المتاح</th><th></th></tr></thead>
            <tbody>
            @forelse($candidates as $candidate)
                <tr>
                    <td><span class="fw-semibold">{{ $candidate->seller?->shop?->name ?? '#'.$candidate->user_id }}</span>@if($candidate->same_group)<span class="co-tag is-good ms-1">نفس مجموعة المنتج</span>@endif</td>
                    <td><a href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $candidate->id]) }}" target="_blank" rel="noopener">{{ $candidate->name }}</a><div class="small text-muted"><bdi dir="ltr">{{ $candidate->public_code ?: '#'.$candidate->id }}</bdi></div></td>
                    <td><bdi>{{ webCurrencyConverter($candidate->unit_price) }}</bdi></td>
                    <td>{{ $candidate->current_stock }}</td>
                    <td class="text-end"><button type="button" class="btn btn-sm btn-primary" data-ra-redirect="{{ $candidate->id }}" data-ra-vendor="{{ $candidate->seller?->shop?->name ?? '#'.$candidate->user_id }}"><i class="fi fi-rr-paper-plane" aria-hidden="true"></i> إعادة توجيه</button></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted p-4">{{ request('q') ? 'مفيش تاجر بالاسم ده عنده نفس المنتج.' : 'مفيش تاجر تاني عنده نفس المنتج بكمية متاحة.' }} افتح «كل التجار» وشوف منتجات أي تاجر.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="card-body border-top">
            <label class="form-label" for="ra-reason">سبب إعادة التوجيه <span class="text-muted">(اختياري)</span></label>
            <textarea id="ra-reason" class="form-control" rows="2" maxlength="2000" placeholder="مثال: التاجر الأصلي رفض الطلب">{{ old('reason') }}</textarea>
        </div>
    </section>

    <form method="post" action="{{ route('admin.orders.reassignment.store', $workItem->id) }}" id="ra-form" hidden
        data-confirm-title="إعادة توجيه المنتج" data-confirm-message="هيتحول المنتج للتاجر المختار وترجع لمراجعة الطلب. متأكد إن المنتج مطابق؟" data-confirm-ok="إعادة توجيه">
        @csrf
        <input type="hidden" name="target_product_id" value="">
        <input type="hidden" name="identity_confirmed" value="1">
        <input type="hidden" name="reason" value="">
    </form>
</div>

{{-- All vendors; the eye icon shows what that vendor sells, whether it is available and its price. --}}
<div class="modal fade" id="ra-vendors" tabindex="-1" aria-labelledby="ra-vendors-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content" dir="rtl">
        <div class="modal-header">
            <h3 class="modal-title fs-5" id="ra-vendors-title" data-ra-title>كل التجار</h3>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
        </div>
        <div class="modal-body">
            <div data-ra-list>
                <input type="search" class="form-control mb-2" placeholder="ابحث باسم التاجر" aria-label="ابحث باسم التاجر" data-ra-filter>
                <ul class="ra-vendors">
                    @foreach($vendors as $vendor)
                        <li data-ra-name="{{ mb_strtolower((string) $vendor->shop?->name) }}">
                            <span><span class="fw-semibold">{{ $vendor->shop?->name }}</span> <small class="text-muted"><bdi dir="ltr">{{ \App\Services\AdministrativeReferenceService::format('seller', (int) $vendor->id) }}</bdi> · {{ $vendor->products_count }} منتج</small></span>
                            <button type="button" class="ra-icon" data-ra-open="{{ route('admin.orders.reassignment.vendor-products', [$workItem->id, $vendor->id]) }}" title="عرض منتجات التاجر" aria-label="عرض منتجات {{ $vendor->shop?->name }}"><i class="fi fi-rr-eye" aria-hidden="true"></i></button>
                        </li>
                    @endforeach
                </ul>
                <p class="text-muted text-center my-3" data-ra-empty hidden>مفيش تاجر بالاسم ده.</p>
            </div>
            <div data-ra-products hidden>
                <button type="button" class="btn btn-sm btn-outline-secondary mb-2" data-ra-back><i class="fi fi-rr-arrow-small-right" aria-hidden="true"></i> كل التجار</button>
                <p class="small text-muted mb-2">«إعادة توجيه» بيظهر للمنتج المطابق للأصلي بس. لو لقيت منتج مشابه ومش متاح، اربطه بنفس مجموعة المنتج من <a href="{{ route('admin.products.groups.index') }}" target="_blank" rel="noopener">مجموعات المنتجات</a>.</p>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                    <thead><tr><th>المنتج</th><th>السعر</th><th>المتاح</th><th>الحالة</th><th></th></tr></thead>
                    <tbody data-ra-rows></tbody>
                </table></div>
            </div>
        </div>
    </div></div>
</div>
@endsection

@push('css_or_js')
<style>
.ra-page .ra-original{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;padding:14px 16px;margin-bottom:14px;border:1px solid var(--bs-border-color,#e3eaf4);border-radius:14px;background:var(--bs-body-bg,#fff)}
.ra-page .ra-original>div{display:flex;flex-direction:column;gap:2px}
.ra-page .ra-label{font-size:12px;color:var(--bs-secondary-color,#5b6b80)}
.ra-page .ra-hint{font-size:13px;color:#2563eb;background:rgba(37,99,235,.08);padding:6px 12px;border-radius:50px}
.ra-page .ra-card{border-radius:14px;overflow:hidden}
.ra-page .ra-card-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px}
.ra-page .ra-title{font-size:16px;font-weight:800;margin:0}
.ra-page .ra-search{display:flex;gap:6px;flex:1 1 320px;max-width:520px}
.ra-page td{font-size:13px}
.ra-vendors{list-style:none;margin:0;padding:0;display:flex;flex-direction:column}
.ra-vendors li{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 4px;border-bottom:1px solid var(--bs-border-color,#eef2f7)}
.ra-icon{display:inline-grid;place-items:center;width:34px;height:34px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:10px;background:transparent;color:inherit;flex-shrink:0}
.ra-icon:hover,.ra-icon:focus-visible{border-color:#2563eb;color:#2563eb}
.co-tag{display:inline-flex;align-items:center;padding:2px 9px;border-radius:50px;font-size:11px;font-weight:700;background:rgba(100,116,139,.14);white-space:nowrap}
.co-tag.is-good{background:rgba(22,163,74,.14);color:#16a34a}.co-tag.is-bad{background:rgba(220,38,38,.14);color:#dc2626}
</style>
<script>
(function () {
    var form = document.getElementById('ra-form');
    var modal = document.getElementById('ra-vendors');
    if (!form || !modal) return;
    var list = modal.querySelector('[data-ra-list]'), pane = modal.querySelector('[data-ra-products]');
    var rows = modal.querySelector('[data-ra-rows]'), title = modal.querySelector('[data-ra-title]');

    function redirect(productId, vendor) {
        form.querySelector('[name="target_product_id"]').value = productId;
        form.querySelector('[name="reason"]').value = (document.getElementById('ra-reason') || {}).value || '';
        form.setAttribute('data-confirm-message', 'هيتحول المنتج إلى «' + vendor + '» وترجع لمراجعة سعر التاجر وسعر بيع العميل. متأكد إن المنتج مطابق؟');
        // Close the vendors window first so the confirmation dialog keeps keyboard focus.
        var open = window.bootstrap && window.bootstrap.Modal && window.bootstrap.Modal.getInstance(modal);
        if (open) open.hide();
        form.requestSubmit ? form.requestSubmit() : form.submit();
    }
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-ra-redirect]');
        if (button) redirect(button.getAttribute('data-ra-redirect'), button.getAttribute('data-ra-vendor'));
    });

    modal.querySelector('[data-ra-filter]').addEventListener('input', function () {
        var term = this.value.trim().toLowerCase(), shown = 0;
        modal.querySelectorAll('.ra-vendors li').forEach(function (item) {
            var match = !term || item.getAttribute('data-ra-name').indexOf(term) !== -1;
            item.hidden = !match; if (match) shown++;
        });
        modal.querySelector('[data-ra-empty]').hidden = shown > 0;
    });

    function cell(text, className) { var td = document.createElement('td'); td.textContent = text; if (className) td.className = className; return td; }
    function showList() { pane.hidden = true; list.hidden = false; title.textContent = 'كل التجار'; }
    modal.querySelector('[data-ra-back]').addEventListener('click', showList);
    modal.addEventListener('hidden.bs.modal', showList);

    modal.querySelectorAll('[data-ra-open]').forEach(function (button) {
        button.addEventListener('click', function () {
            list.hidden = true; pane.hidden = false; title.textContent = 'جاري التحميل…';
            rows.innerHTML = '';
            fetch(button.getAttribute('data-ra-open'), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
                .then(function (data) {
                    title.textContent = 'منتجات ' + (data.vendor.name || '') + ' · ' + data.vendor.reference;
                    if (!data.products.length) { var empty = document.createElement('tr'); empty.appendChild(cell('التاجر ده مالوش منتجات.', 'text-center text-muted p-3')).colSpan = 5; rows.appendChild(empty); return; }
                    data.products.forEach(function (product) {
                        var tr = document.createElement('tr');
                        var name = document.createElement('td'), link = document.createElement('a');
                        link.href = product.url; link.target = '_blank'; link.rel = 'noopener'; link.textContent = product.name;
                        var meta = document.createElement('div'); meta.className = 'small text-muted'; meta.textContent = product.code + (product.category ? ' · ' + product.category : '');
                        name.appendChild(link); name.appendChild(meta); tr.appendChild(name);
                        tr.appendChild(cell(product.price)); tr.appendChild(cell(String(product.stock)));
                        var state = document.createElement('td'), tag = document.createElement('span');
                        tag.className = 'co-tag ' + (product.available ? 'is-good' : 'is-bad'); tag.textContent = product.available ? 'متاح' : 'غير متاح';
                        state.appendChild(tag); tr.appendChild(state);
                        var action = document.createElement('td'); action.className = 'text-end';
                        if (product.eligible) {
                            var go = document.createElement('button'); go.type = 'button'; go.className = 'btn btn-sm btn-primary';
                            go.textContent = 'إعادة توجيه'; go.setAttribute('data-ra-redirect', product.id); go.setAttribute('data-ra-vendor', data.vendor.name || '');
                            action.appendChild(go);
                        } else { action.appendChild(Object.assign(document.createElement('small'), {className: 'text-muted', textContent: 'غير مطابق'})); }
                        tr.appendChild(action); rows.appendChild(tr);
                    });
                })
                .catch(function () { title.textContent = 'تعذّر تحميل منتجات التاجر. حاول تاني.'; });
        });
    });
})();
</script>
@endpush

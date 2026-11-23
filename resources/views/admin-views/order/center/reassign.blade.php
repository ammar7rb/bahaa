@extends('layouts.admin.app')

@section('title', 'إعادة تعيين منتج لتاجر')

@section('content')
{{-- Kept inside the content: in-panel navigation swaps #content only, not <head> styles. --}}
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
.ra-modal .modal-content{border-radius:18px;overflow:hidden}
.ra-modal-head{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:16px 20px;border-bottom:1px solid var(--bs-border-color,#eef2f7)}
.ra-modal-title{display:flex;align-items:center;gap:8px;font-size:18px;font-weight:800;margin:0}
.ra-close{display:inline-grid;place-items:center;width:36px;height:36px;padding:0;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:10px;background:transparent;color:inherit;flex-shrink:0;font-size:22px;line-height:1}
.ra-close:hover,.ra-close:focus-visible{border-color:#dc2626;color:#dc2626}
.ra-modal-search{padding:12px 20px}
.ra-vendors,.ra-products{list-style:none;margin:0;padding:0}
.ra-vendors li,.ra-products li{display:flex;align-items:center;gap:12px;padding:10px 4px;border-bottom:1px solid var(--bs-border-color,#eef2f7)}
.ra-vendors li:last-child,.ra-products li:last-child{border-bottom:0}
.ra-vendor{display:flex;flex-direction:column;align-items:flex-start;gap:3px;min-width:0;flex:1}
.ra-vendor-name{font-weight:800;color:#2563eb;overflow-wrap:anywhere}
.ra-vendor-ref{font-size:12px;font-weight:700;color:#2563eb;background:rgba(37,99,235,.1);padding:1px 8px;border-radius:50px}
.ra-modal a{text-decoration:none}
.ra-vendor-name:hover,.ra-vendor-ref:hover,.ra-product a:hover{text-decoration:underline}
.ra-count{font-size:12px;color:var(--bs-secondary-color,#5b6b80);white-space:nowrap}
.ra-icon{display:inline-grid;place-items:center;width:38px;height:38px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:10px;background:transparent;color:inherit;flex-shrink:0;cursor:pointer}
.ra-icon:hover,.ra-icon:focus-visible{border-color:#2563eb;color:#2563eb}
.ra-products li{flex-wrap:wrap}
.ra-note{flex-basis:100%;font-size:12px;color:#b98500;background:rgba(234,179,8,.14);border-radius:8px;padding:3px 10px}
.ra-product{display:flex;flex-direction:column;gap:2px;min-width:0;flex:1 1 220px}
.ra-thumb{width:56px;height:56px;object-fit:contain;border-radius:10px;border:1px solid var(--bs-border-color,#e3eaf4);background:#fff;flex-shrink:0}
.ra-product a{font-weight:700;overflow-wrap:anywhere}
.ra-product small{color:var(--bs-secondary-color,#5b6b80)}
.ra-price{font-weight:800;white-space:nowrap}
.co-tag{display:inline-flex;align-items:center;padding:2px 9px;border-radius:50px;font-size:11px;font-weight:700;background:rgba(100,116,139,.14);white-space:nowrap}
.co-tag.is-good{background:rgba(22,163,74,.14);color:#16a34a}.co-tag.is-bad{background:rgba(220,38,38,.14);color:#dc2626}
</style>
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

{{-- Window 1: all vendors. The eye icon opens window 2 with that vendor's products and prices. --}}
<div class="modal fade ra-modal" id="ra-vendors" tabindex="-1" aria-labelledby="ra-vendors-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content" dir="rtl">
        <div class="ra-modal-head">
            <h3 class="ra-modal-title" id="ra-vendors-title">كل التجار <span class="co-tag">{{ $vendors->count() }}</span></h3>
            <button type="button" class="ra-close" data-bs-dismiss="modal" aria-label="إغلاق">×</button>
        </div>
        <div class="ra-modal-search"><input type="search" class="form-control" placeholder="ابحث باسم التاجر أو رقم حسابه" aria-label="ابحث باسم التاجر" data-ra-filter></div>
        <div class="modal-body pt-0">
            <ul class="ra-vendors">
                @foreach($vendors as $vendor)
                    @php($vendorRef = \App\Services\AdministrativeReferenceService::format('seller', (int) $vendor->id))
                    @php($vendorUrl = route('admin.vendors.view', ['id' => $vendor->id]))
                    <li data-ra-name="{{ mb_strtolower((string) $vendor->shop?->name.' '.$vendorRef) }}">
                        <div class="ra-vendor">
                            <a class="ra-vendor-name" href="{{ $vendorUrl }}" target="_blank" rel="noopener">{{ $vendor->shop?->name }}</a>
                            <a class="ra-vendor-ref" href="{{ $vendorUrl }}" target="_blank" rel="noopener"><bdi dir="ltr">{{ $vendorRef }}</bdi></a>@if((int) $vendor->id === (int) $workItem->seller_id)<span class="co-tag">التاجر الحالي</span>@endif
                        </div>
                        <span class="ra-count">{{ $vendor->products_count }} منتج</span>
                        <button type="button" class="ra-icon" data-ra-open="{{ route('admin.orders.reassignment.vendor-products', [$workItem->id, $vendor->id]) }}" title="عرض منتجات التاجر" aria-label="عرض منتجات {{ $vendor->shop?->name }}"><i class="fi fi-rr-eye" aria-hidden="true"></i></button>
                    </li>
                @endforeach
            </ul>
            <p class="text-muted text-center my-4" data-ra-empty hidden>مفيش تاجر بالاسم ده.</p>
        </div>
    </div></div>
</div>

{{-- Window 2: one vendor's products. --}}
<div class="modal fade ra-modal" id="ra-products" tabindex="-1" aria-labelledby="ra-products-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content" dir="rtl">
        <div class="ra-modal-head">
            <div class="ra-vendor">
                <a class="ra-vendor-name" id="ra-products-title" href="#" target="_blank" rel="noopener" data-ra-vendor-name>…</a>
                <a class="ra-vendor-ref" href="#" target="_blank" rel="noopener" data-ra-vendor-ref></a>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-ra-back>كل التجار</button>
                <button type="button" class="ra-close" data-bs-dismiss="modal" aria-label="إغلاق">×</button>
            </div>
        </div>
        <div class="modal-body">
            <p class="text-muted text-center my-4" data-ra-status>جاري التحميل…</p>
            <ul class="ra-products" data-ra-rows></ul>
            <p class="small text-muted mt-3 mb-0">تقدر تعيد التوجيه لأي منتج حتى لو غير مطابق أو غير متاح، والنظام هيحذّرك قبل التأكيد. <b>غير متاح</b> يعني المنتج لسه ما اتعتمدش للنشر، أو مخفي أو موقوف، أو الكمية أقل من المطلوب، والسبب مكتوب تحت المنتج.</p>
        </div>
    </div></div>
</div>
@endsection


{{-- Runs at the end of <body>, after the windows and Bootstrap exist. --}}
@push('script')
<script>
(function () {
    var form = document.getElementById('ra-form');
    var vendorsModal = document.getElementById('ra-vendors'), productsModal = document.getElementById('ra-products');
    if (!form || !vendorsModal || !productsModal || !window.bootstrap) return;
    var vendors = bootstrap.Modal.getOrCreateInstance(vendorsModal), products = bootstrap.Modal.getOrCreateInstance(productsModal);
    var rows = productsModal.querySelector('[data-ra-rows]'), status = productsModal.querySelector('[data-ra-status]');
    var vendorName = productsModal.querySelector('[data-ra-vendor-name]'), vendorRef = productsModal.querySelector('[data-ra-vendor-ref]');

    function el(tag, className, text) { var node = document.createElement(tag); if (className) node.className = className; if (text !== undefined) node.textContent = text; return node; }

    function redirect(productId, vendor, warning) {
        form.querySelector('[name="target_product_id"]').value = productId;
        form.querySelector('[name="reason"]').value = (document.getElementById('ra-reason') || {}).value || '';
        form.setAttribute('data-confirm-message', 'هيتحول المنتج إلى «' + vendor + '» وترجع لمراجعة سعر التاجر وسعر بيع العميل.'
            + (warning ? ' تنبيه: ' + warning + '. القرار قرارك كإدارة، متأكد؟' : ' متأكد إن المنتج مطابق؟'));
        // Close any window first so the confirmation dialog keeps keyboard focus.
        vendors.hide(); products.hide();
        form.requestSubmit ? form.requestSubmit() : form.submit();
    }
    [document.querySelector('.ra-page'), productsModal].forEach(function (root) {
        if (root) root.addEventListener('click', function (event) {
            var button = event.target.closest('[data-ra-redirect]');
            if (button) redirect(button.getAttribute('data-ra-redirect'), button.getAttribute('data-ra-vendor'), button.getAttribute('data-ra-warn'));
        });
    });

    vendorsModal.querySelector('[data-ra-filter]').addEventListener('input', function () {
        var term = this.value.trim().toLowerCase(), shown = 0;
        vendorsModal.querySelectorAll('.ra-vendors li').forEach(function (item) {
            var match = !term || item.getAttribute('data-ra-name').indexOf(term) !== -1;
            item.hidden = !match; if (match) shown++;
        });
        vendorsModal.querySelector('[data-ra-empty]').hidden = shown > 0;
    });

    productsModal.querySelector('[data-ra-back]').addEventListener('click', function () {
        productsModal.addEventListener('hidden.bs.modal', function () { vendors.show(); }, {once: true});
        products.hide();
    });

    function render(data) {
        vendorName.textContent = data.vendor.name || ''; vendorName.href = data.vendor.url;
        vendorRef.textContent = data.vendor.reference; vendorRef.href = data.vendor.url;
        status.hidden = data.products.length > 0; status.textContent = 'التاجر ده مالوش منتجات.';
        data.products.forEach(function (product) {
            var li = el('li'), info = el('div', 'ra-product'), link = el('a', '', product.name);
            var thumb = el('img', 'ra-thumb'); thumb.src = product.image; thumb.alt = ''; thumb.loading = 'lazy'; thumb.width = 56; thumb.height = 56;
            li.appendChild(thumb);
            link.href = product.url; link.target = '_blank'; link.rel = 'noopener';
            info.appendChild(link);
            info.appendChild(el('small', '', product.code + (product.category ? ' · ' + product.category : '') + ' · المتاح ' + product.stock));
            li.appendChild(info);
            li.appendChild(el('span', 'ra-price', product.price));
            var tag = el('span', 'co-tag ' + (product.available ? 'is-good' : 'is-bad'), product.available ? 'متاح' : 'غير متاح');
            if (product.reason) tag.title = product.reason;
            li.appendChild(tag);
            // The admin can redirect to any product; a mismatch or unavailability only adds a warning to the confirmation.
            var warnings = [];
            if (!product.eligible) warnings.push('المنتج غير مطابق للأصلي');
            if (product.reason) warnings.push('المنتج غير متاح (' + product.reason + ')');
            var go = el('button', 'btn btn-sm ' + (warnings.length ? 'btn-outline-warning' : 'btn-primary'), 'إعادة توجيه'); go.type = 'button';
            go.setAttribute('data-ra-redirect', product.id); go.setAttribute('data-ra-vendor', data.vendor.name || '');
            if (warnings.length) go.setAttribute('data-ra-warn', warnings.join(' و'));
            li.appendChild(go);
            if (warnings.length) li.appendChild(el('div', 'ra-note', warnings.join(' · ')));
            rows.appendChild(li);
        });
    }

    vendorsModal.querySelectorAll('[data-ra-open]').forEach(function (button) {
        button.addEventListener('click', function () {
            var item = button.closest('li'), name = item.querySelector('.ra-vendor-name');
            vendorName.textContent = name.textContent; vendorName.href = name.href;
            vendorRef.textContent = item.querySelector('.ra-vendor-ref').textContent; vendorRef.href = name.href;
            rows.innerHTML = ''; status.hidden = false; status.textContent = 'جاري التحميل…';
            vendorsModal.addEventListener('hidden.bs.modal', function () { products.show(); }, {once: true});
            vendors.hide();
            fetch(button.getAttribute('data-ra-open'), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
                .then(render)
                .catch(function () { status.hidden = false; status.textContent = 'تعذّر تحميل منتجات التاجر. حاول تاني.'; });
        });
    });
})();
</script>
@endpush

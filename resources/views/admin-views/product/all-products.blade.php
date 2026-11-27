@extends('layouts.admin.app')

@section('title', 'المنتجات | Products')

@section('content')
<div class="content container-fluid ap-page" dir="rtl">
    @include('admin-views.product.partials._management-nav')
    <div class="ap-head">
        <div>
            <h1 class="ap-title">المنتجات <span class="co-tag">{{ $products->total() }}</span></h1>
            <p class="ap-sub">كل منتجات الإدارة والتجار، وحالة نشرها، وأماكن ظهورها في الصفحة الرئيسية.</p>
        </div>
        <div class="ap-head-actions">
            <a class="btn btn-outline-primary" href="{{ route('admin.products.order') }}"><i class="fi fi-rr-sort-amount-down" aria-hidden="true"></i> ترتيب الظهور</a>
            <a class="btn btn-outline-primary" href="{{ route('admin.products.list', ['type' => 'vendor', 'request_status' => 0]) }}"><i class="fi fi-rr-search" aria-hidden="true"></i> طلبات مراجعة التجار</a>
        </div>
    </div>

    <form method="get" action="{{ route('admin.products.all') }}" class="card card-body ap-filters">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5"><label for="product-search" class="form-label">بحث بالاسم أو رمز المنتج</label><input id="product-search" class="form-control" type="search" name="q" value="{{ request('q') }}" maxlength="120" placeholder="اسم المنتج أو الرمز"></div>
            <div class="col-6 col-md-3"><label for="product-owner" class="form-label">المالك</label><select id="product-owner" name="owner" class="form-control"><option value="">الكل</option><option value="seller" @selected(request('owner') === 'seller')>تاجر</option><option value="admin" @selected(request('owner') === 'admin')>الإدارة</option></select></div>
            <div class="col-6 col-md-2"><label for="product-visibility" class="form-label">الحالة</label><select id="product-visibility" name="visibility" class="form-control"><option value="">الكل</option><option value="visible" @selected(request('visibility') === 'visible')>منشور</option><option value="hidden" @selected(request('visibility') === 'hidden')>مخفي</option><option value="pending" @selected(request('visibility') === 'pending')>غير منشور</option></select></div>
            <div class="col-12 col-md-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit"><i class="fi fi-rr-search" aria-hidden="true"></i> بحث</button>@if(request()->hasAny(['q', 'owner', 'visibility']))<a class="btn btn-outline-secondary" href="{{ route('admin.products.all') }}">مسح</a>@endif</div>
        </div>
    </form>

    <div class="card ap-card"><div class="table-responsive">
        <table class="table align-middle mb-0 ap-table">
            <thead><tr><th>المنتج</th><th>الرمز</th><th>التاجر والباقة</th><th>سعر التاجر</th><th>سعر البيع</th><th>الحالة</th><th>الظهور في الرئيسية</th><th class="text-center">الإجراءات</th></tr></thead>
            <tbody>
            @forelse($products as $product)
                @php
                    $owner = $product->added_by === 'seller' ? 'vendor' : 'in-house';
                    $visible = (int) $product->request_status === 1 && (int) $product->status === 1;
                    $statusLabel = $visible ? 'منشور' : ((int) $product->request_status === 1 ? 'مخفي' : 'غير منشور');
                    $statusTone = $visible ? 'is-good' : ((int) $product->request_status === 1 ? '' : 'is-warn');
                    $homeSections = $placements->map(function ($section) use ($product, $shown) {
                        $id = (int) $product->id;
                        $manual = in_array($id, $section['product_ids'], true);
                        $auto = !$manual && in_array($id, $shown[$section['key']] ?? [], true);
                        $arabic = ['featured_products' => 'منتجات مميزة', 'latest_products' => 'أحدث المنتجات', 'best_selling' => 'الأكثر مبيعًا',
                            'top_rated' => 'الأعلى تقييمًا', 'savings_offers' => 'عروض التوفير', 'featured_deals' => 'تسوّق ووفّر'][$section['key']] ?? str_replace('_', ' ', translate($section['label']));
                        return ($manual || $auto) ? ['label' => $arabic, 'manual' => $manual] : null;
                    })->filter()->values();
                    $submission = $product->submissionWorkspace;
                    $original = $product->originalSubmission?->seller_content ?: $submission?->seller_content;
                @endphp
                <tr>
                    <td>
                        <div class="ap-product">
                            <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" onerror="this.onerror=null;this.src='{{ dynamicAsset(path: 'public/assets/front-end/img/placeholder.png') }}'" alt="" width="52" height="52" loading="lazy">
                            <div>
                                <a href="{{ route('admin.products.view', ['addedBy' => $owner, 'id' => $product->id]) }}">{{ $product->name }}</a>
                                @if($product->category?->name)<small>{{ $product->category->name }}</small>@endif
                            </div>
                        </div>
                    </td>
                    <td><bdi dir="ltr">{{ $product->public_code ?: '—' }}</bdi></td>
                    <td>
                        @if($product->added_by === 'seller')
                            <a href="{{ route('admin.vendors.view', $product->user_id) }}" class="fw-semibold">{{ $product->seller?->shop?->name ?: trim(($product->seller?->f_name ?? '').' '.($product->seller?->l_name ?? '')) }}</a>
                            <small class="d-block text-muted"><bdi dir="ltr">{{ \App\Services\AdministrativeReferenceService::format('seller', (int) $product->user_id) }}</bdi></small>
                            @if($product->seller?->activePackageSubscription?->package_name)<span class="co-tag is-good mt-1">{{ $product->seller->activePackageSubscription->package_name }}</span>@else<span class="co-tag is-bad mt-1">بدون باقة</span>@endif
                        @else
                            <span class="co-tag is-info">متجر الشركة</span>
                        @endif
                    </td>
                    <td>@include('admin-views.product.partials._original-price')</td>
                    <td class="fw-bold"><bdi>{{ webCurrencyConverter($product->unit_price) }}</bdi></td>
                    <td>
                        @if((int) $product->request_status === 1)
                            {{-- Stop or show the product right here; customers stop seeing it at once, the vendor never sees a stop. --}}
                            <label class="ap-switch" title="{{ $visible ? 'إيقاف المنتج' : 'تشغيل المنتج' }}">
                                <input type="checkbox" data-ap-status data-id="{{ $product->id }}" data-name="{{ $product->name }}" @checked($visible) aria-label="ظهور {{ $product->name }} للعملاء">
                                <span class="ap-switch-track" aria-hidden="true"></span>
                                <span class="co-tag {{ $statusTone }}" data-ap-status-label>{{ $statusLabel }}</span>
                            </label>
                        @else
                            <span class="co-tag {{ $statusTone }}">{{ $statusLabel }}</span>
                        @endif
                    </td>
                    <td>
                        <div class="ap-sections">
                            @forelse($homeSections as $homeSection)
                                <span class="co-tag {{ $homeSection['manual'] ? 'is-info' : '' }}" title="{{ $homeSection['manual'] ? 'محدد يدويًا' : 'يظهر تلقائيًا حسب إعداد القسم' }}">{{ $homeSection['label'] }}@unless($homeSection['manual']) · تلقائي@endunless</span>
                            @empty
                                <span class="text-muted">لا يظهر</span>
                            @endforelse
                        </div>
                    </td>
                    <td class="text-center">
                        <div class="ap-actions">
                            <a class="ap-icon" href="{{ route('admin.products.view', ['addedBy' => $owner, 'id' => $product->id]) }}" title="عرض التفاصيل" aria-label="عرض {{ $product->name }}"><i class="fi fi-rr-eye" aria-hidden="true"></i></a>
                            <a class="ap-icon" href="{{ route('admin.products.update', ['id' => $product->id]) }}" title="تحرير المنتج" aria-label="تحرير {{ $product->name }}"><i class="fi fi-rr-pencil" aria-hidden="true"></i></a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-5">لا توجد منتجات مطابقة.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
    <div class="mt-3" dir="ltr">{{ $products->links() }}</div>
</div>
@endsection

@push('css_or_js')
<style>
.ap-page .ap-head{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;justify-content:space-between;margin-bottom:14px}
.ap-page .ap-title{display:flex;align-items:center;gap:8px;margin:0;font-size:22px;font-weight:800}
.ap-page .ap-sub{margin:4px 0 0;color:var(--bs-secondary-color,#5b6b80);font-size:13px}
.ap-page .ap-head-actions{display:flex;flex-wrap:wrap;gap:8px}
.ap-page .ap-filters{margin-bottom:14px;border-radius:16px}
.ap-page .ap-card{border-radius:16px;overflow:hidden}
.ap-page .ap-table th{font-size:12px;font-weight:700;white-space:nowrap;color:var(--bs-secondary-color,#5b6b80)}
.ap-page .ap-table td{font-size:13px;vertical-align:middle}
.ap-page .ap-product{display:flex;align-items:center;gap:10px;min-width:220px}
.ap-page .ap-product img{width:52px;height:52px;object-fit:contain;border-radius:12px;border:1px solid var(--bs-border-color,#e3eaf4);background:#fff;flex-shrink:0}
.ap-page .ap-product>div{display:flex;flex-direction:column;gap:2px;min-width:0}
.ap-page .ap-product a{font-weight:700;overflow-wrap:anywhere}
.ap-page .ap-product small{color:var(--bs-secondary-color,#5b6b80)}
.ap-page .ap-sections{display:flex;flex-wrap:wrap;gap:4px;max-width:200px}
.ap-page .ap-table td,.ap-page .ap-table th{padding-inline:10px}
.ap-page .ap-switch{display:inline-flex;align-items:center;gap:8px;margin:0;cursor:pointer}
.ap-page .ap-switch input{position:absolute;opacity:0;width:1px;height:1px}
.ap-page .ap-switch-track{position:relative;width:38px;height:22px;border-radius:22px;background:var(--v2-border-strong,#b8c4d6);transition:background-color .15s}
.ap-page .ap-switch-track::after{content:"";position:absolute;top:3px;inset-inline-start:3px;width:16px;height:16px;border-radius:50%;background:#fff;transition:inset-inline-start .15s}
.ap-page .ap-switch input:checked+.ap-switch-track{background:#16a34a}
.ap-page .ap-switch input:checked+.ap-switch-track::after{inset-inline-start:19px}
.ap-page .ap-switch input:focus-visible+.ap-switch-track{outline:2px solid #2563eb;outline-offset:2px}
.ap-page .ap-switch input:disabled+.ap-switch-track{opacity:.5}
@media(prefers-reduced-motion:reduce){.ap-page .ap-switch-track,.ap-page .ap-switch-track::after{transition:none}}
.ap-page .ap-actions{display:flex;gap:6px;justify-content:center}
.ap-page .ap-icon{display:inline-grid;place-items:center;width:36px;height:36px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:10px;color:inherit}
.ap-page .ap-icon:hover{border-color:#2563eb;color:#2563eb}
.co-tag{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:50px;font-size:11px;font-weight:700;background:rgba(100,116,139,.14);color:inherit;white-space:nowrap}
.co-tag.is-good{background:rgba(22,163,74,.14);color:#16a34a}.co-tag.is-warn{background:rgba(234,179,8,.16);color:#b98500}.co-tag.is-bad{background:rgba(220,38,38,.14);color:#dc2626}.co-tag.is-info{background:rgba(37,99,235,.14);color:#3b82f6}
</style>
@endpush

@push('script')
<script>
document.addEventListener('change', async function (event) {
    var box = event.target.closest('[data-ap-status]');
    if (!box) return;
    var on = box.checked;
    if (!on && !window.confirm('إيقاف «' + box.dataset.name + '»؟ العملاء مش هيشوفوه، والتاجر هيفضل شايفه نشط عادي.')) { box.checked = true; return; }
    box.disabled = true;
    var body = new FormData();
    body.append('id', box.dataset.id); body.append('status', on ? '1' : '0');
    body.append('_token', document.querySelector('meta[name="csrf-token"]').content);
    try {
        var response = await fetch(@json(route('admin.products.status-update')), {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'}, body: body});
        var data = await response.json();
        if (!response.ok || !data.status) throw new Error(data.message || 'تعذر تحديث الحالة.');
        var label = box.closest('.ap-switch').querySelector('[data-ap-status-label]');
        label.textContent = on ? 'منشور' : 'مخفي';
        label.className = 'co-tag ' + (on ? 'is-good' : '');
        box.closest('.ap-switch').title = on ? 'إيقاف المنتج' : 'تشغيل المنتج';
        if (window.toastMagic) window.toastMagic.success(on ? 'المنتج ظاهر للعملاء.' : 'المنتج اتوقف ومش ظاهر للعملاء.');
    } catch (error) {
        box.checked = !on;
        if (window.toastMagic) window.toastMagic.error(error.message); else window.alert(error.message);
    } finally { box.disabled = false; }
});
</script>
@endpush

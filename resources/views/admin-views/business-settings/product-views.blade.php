@extends('layouts.admin.app')
@section('title', 'مشاهدات منتجات التجار')
@push('css_or_js')
<link rel="stylesheet" href="{{ dynamicAsset(path:'public/assets/back-end/css/admin-account-directory.css') }}?v=3">
<style>
.product-views .pv-head{margin-bottom:16px}
.product-views .pv-head h1{margin:0 0 4px;font-size:24px;font-weight:800;color:var(--v2-fg,#172942)}
.product-views .pv-head p{margin:0;color:var(--v2-fg-dim,#5a6b82);max-width:70ch}
.product-views .pv-filters{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;padding:14px 16px;margin-bottom:12px;border:1px solid var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff)}
.product-views .pv-filters label{display:flex;flex-direction:column;gap:4px;margin:0;font-weight:600;color:var(--v2-fg,#33475f);flex:1 1 220px}
.product-views .pv-vendors{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 12px}
.product-views .pv-vendors a{padding:6px 12px;border:1px solid var(--v2-border,#dbe4f0);border-radius:50px;background:var(--v2-surface,#fff);color:var(--v2-fg,#33475f);text-decoration:none}
.product-views .pv-vendors a:hover{border-color:var(--v2-primary,#1a428a);color:var(--v2-primary,#1a428a)}
.product-views .pv-selected{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 12px;padding:10px 14px;border-radius:12px;background:var(--v2-primary-soft,#eef3fb);color:var(--v2-fg,#172942)}
.product-views .pv-product{display:flex;align-items:center;gap:12px;min-width:240px}
.product-views .pv-product img{width:52px;height:52px;object-fit:contain;border:1px solid var(--v2-border,#dbe4f0);border-radius:10px;background:var(--v2-surface,#fff)}
.product-views .pv-product a{font-weight:700;color:var(--v2-fg,#172942)}
.product-views .pv-product a:hover,.product-views .pv-vendor:hover{color:var(--v2-primary,#1a428a);text-decoration:underline;text-underline-offset:3px}
.product-views .pv-vendor{font-weight:600;color:var(--v2-primary,#1a428a)}
.product-views .pv-num{font-variant-numeric:tabular-nums;font-weight:600}
.product-views .pv-total{font-size:16px;font-weight:800;color:var(--v2-fg,#172942);font-variant-numeric:tabular-nums}
.product-views .pv-muted{font-size:12px;color:var(--v2-fg-dim,#5a6b82)}
.product-views .pv-apply{position:sticky;bottom:0;z-index:5;display:flex;flex-wrap:wrap;align-items:flex-end;gap:14px;margin-top:12px;padding:14px 16px;border:1px solid var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff);box-shadow:0 -6px 18px rgba(23,41,66,.06)}
.product-views .pv-apply fieldset{display:flex;flex-wrap:wrap;gap:6px;margin:0;padding:0;border:0;flex:1 1 420px}
.product-views .pv-apply legend{width:100%;margin-bottom:4px;font-size:13px;font-weight:700;color:var(--v2-fg,#172942)}
.product-views .pv-scope{display:flex;align-items:center;gap:6px;margin:0;padding:7px 12px;border:1px solid var(--v2-border,#dbe4f0);border-radius:50px;cursor:pointer;font-size:13px}
.product-views .pv-scope:has(input:checked){border-color:var(--v2-primary,#1a428a);background:var(--v2-primary-soft,#eef3fb);color:var(--v2-primary,#1a428a);font-weight:700}
.product-views .pv-amount{display:flex;flex-direction:column;gap:4px;margin:0;font-weight:700;color:var(--v2-fg,#172942)}
.product-views .pv-amount input{width:160px}
.product-views .pv-preview{margin-top:18px;border:2px solid var(--v2-primary,#1a428a);border-radius:14px;background:var(--v2-surface,#fff);overflow:hidden}
.product-views .pv-preview header{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;padding:14px 16px;background:var(--v2-primary-soft,#eef3fb)}
.product-views .pv-preview h2{margin:0;font-size:17px;font-weight:800;color:var(--v2-fg,#172942)}
.product-views .pv-preview .directory-scroll{max-height:340px}
.product-views .pv-plus{color:#14603a;font-weight:700}
</style>
@endpush
@section('content')
<main class="content container-fluid product-views" dir="rtl">
    <header class="pv-head">
        <h1>مشاهدات منتجات التجار</h1>
        <p>تقدر تزوّد عدد المشاهدات اللي التاجر بيشوفه على منتجاته. الزيارات الحقيقية بتفضل محسوبة لوحدها، والزيادة بتتضاف لكل منتج على حدة.</p>
    </header>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <form method="get" class="pv-filters" role="search">
        @if($vendor)<input type="hidden" name="vendor_id" value="{{ $vendor->id }}">@endif
        <label>ابحث عن تاجر<input class="form-control" name="vendor_q" value="{{ request('vendor_q') }}" placeholder="الاسم أو الموبايل أو الإيميل"></label>
        <label>ابحث عن منتج<input class="form-control" name="product_q" value="{{ request('product_q') }}" placeholder="اسم المنتج أو رقمه"></label>
        <button class="directory-button is-primary" type="submit"><i class="fi fi-rr-search" aria-hidden="true"></i>بحث</button>
        @if(request()->hasAny(['vendor_q', 'product_q', 'vendor_id']))<a class="directory-button" href="{{ route('admin.settings.product-views.index') }}">مسح</a>@endif
    </form>

    @if($vendors->isNotEmpty())
        <nav class="pv-vendors" aria-label="اختار التاجر">
            @foreach($vendors as $item)
                <a href="{{ route('admin.settings.product-views.index', ['vendor_id' => $item->id]) }}">{{ trim($item->f_name.' '.$item->l_name) }} · <bdi>{{ \App\Services\AdministrativeReferenceService::format('vendor', (int) $item->id) }}</bdi></a>
            @endforeach
        </nav>
    @elseif(request()->filled('vendor_q'))
        <p class="pv-muted mb-3">مفيش تاجر بالاسم ده.</p>
    @endif

    @if($vendor)
        <div class="pv-selected">بتعرض منتجات <strong><a href="{{ route('admin.vendors.view', $vendor->id) }}">{{ trim($vendor->f_name.' '.$vendor->l_name) }}</a></strong> <bdi>{{ \App\Services\AdministrativeReferenceService::format('vendor', (int) $vendor->id) }}</bdi> <a class="ms-auto" href="{{ route('admin.settings.product-views.index') }}">كل التجار</a></div>
    @endif

    <form method="post" action="{{ route('admin.settings.product-views.preview') }}" data-pv-form>
        @csrf
        <input type="hidden" name="vendor_id" value="{{ $vendor?->id }}"><input type="hidden" name="product_q" value="{{ request('product_q') }}"><input type="hidden" name="page" value="{{ $products->currentPage() }}">
        <section class="directory-panel" aria-label="المنتجات">
            <div class="directory-toolbar"><div class="directory-table-heading"><h2>المنتجات المنشورة</h2><span>{{ number_format($products->total()) }}</span></div></div>
            <div class="directory-scroll" tabindex="0" role="region" aria-label="جدول المشاهدات">
                <table class="directory-table">
                    <thead><tr>
                        <th scope="col"><input type="checkbox" class="form-check-input" data-pv-all aria-label="تحديد كل منتجات الصفحة"></th>
                        <th scope="col">المنتج</th><th scope="col">التاجر</th><th scope="col">زيارات حقيقية</th><th scope="col">مضافة من الإدارة</th><th scope="col">اللي التاجر بيشوفه</th><th scope="col"><span class="sr-only">إضافة</span></th>
                    </tr></thead>
                    <tbody>
                    @forelse($products as $item)
                        <?php
                            $model = $details->get($item->id);
                            $seller = $model?->seller;
                            $sellerName = $seller ? (trim($seller->f_name.' '.$seller->l_name) ?: 'تاجر') : 'تاجر #'.$item->user_id;
                        ?>
                        <tr data-qv-product="{{ $item->id }}">
                            <td><input type="checkbox" class="form-check-input" name="product_ids[]" value="{{ $item->id }}" data-pv-item aria-label="تحديد {{ $item->name }}"></td>
                            <td>
                                <div class="pv-product">
                                    <img src="{{ getStorageImages(path: $model?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="52" loading="lazy">
                                    <div>
                                        @if($model?->slug)<a href="{{ route('product', $model->slug) }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($item->name, 50) }}</a>@else<strong>{{ $item->name }}</strong>@endif
                                        <div class="pv-muted"><bdi>{{ $model?->public_code ?: '#'.$item->id }}</bdi></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                @if($seller)<a class="pv-vendor" href="{{ route('admin.vendors.view', $seller->id) }}">{{ $sellerName }}</a>@else<span>{{ $sellerName }}</span>@endif
                                @if($seller?->shop?->name)<div class="pv-muted">{{ $seller->shop->name }}</div>@endif
                            </td>
                            <td class="pv-num" data-qv-show="actual">{{ number_format($counts[$item->id]['actual']) }}</td>
                            <td class="pv-num" data-qv-show="added">{{ number_format($counts[$item->id]['added']) }}</td>
                            <td class="pv-total" data-qv-show="total">{{ number_format($counts[$item->id]['total']) }}</td>
                            <td><button type="button" class="directory-button" data-quick-views="{{ json_encode(['id' => (int) $item->id, 'name' => $item->name, 'actual' => $counts[$item->id]['actual'], 'added' => $counts[$item->id]['added']]) }}"><i class="fi fi-rr-plus" aria-hidden="true"></i>إضافة</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="directory-empty"><i class="fi fi-rr-eye" aria-hidden="true"></i><strong>مفيش منتجات منشورة هنا</strong><span>المشاهدات بتتضاف على المنتجات المقبولة بس.</span></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="directory-pagination"><div class="directory-page-size"><span>{{ $products->firstItem() ?? 0 }}–{{ $products->lastItem() ?? 0 }} / {{ number_format($products->total()) }}</span></div>{{ $products->links() }}</div>
        </section>

        <div class="pv-apply">
            <fieldset>
                <legend>المشاهدات تتضاف على</legend>
                <label class="pv-scope"><input type="radio" name="selection" value="selected" checked> المنتجات المحددة <strong data-pv-count>(0)</strong></label>
                <label class="pv-scope"><input type="radio" name="selection" value="page"> كل الصفحة دي ({{ $products->count() }})</label>
                <label class="pv-scope"><input type="radio" name="selection" value="matching" @disabled(!$vendor && !request('product_q'))> كل نتايج البحث ({{ number_format($products->total()) }})</label>
                <label class="pv-scope"><input type="radio" name="selection" value="all_vendors"> كل منتجات كل التجار</label>
            </fieldset>
            <label class="pv-amount" for="view-amount">عدد المشاهدات لكل منتج<input id="view-amount" class="form-control" type="number" name="amount" min="1" max="1000000" required placeholder="مثلًا 50"></label>
            <button class="directory-button is-primary" type="submit"><i class="fi fi-rr-eye" aria-hidden="true"></i>معاينة قبل الإضافة</button>
        </div>
    </form>

    @if($preview)
        <section class="pv-preview" aria-labelledby="pv-preview-title">
            <header>
                <h2 id="pv-preview-title">هتضيف <span class="pv-plus">+{{ number_format($preview['amount']) }}</span> مشاهدة لـ {{ number_format(count($preview['products'])) }} منتج</h2>
                <form method="post" action="{{ route('admin.settings.product-views.apply') }}" data-pv-apply>@csrf<input type="hidden" name="key" value="{{ $preview['key'] }}"><button class="directory-button is-primary" type="submit"><i class="fi fi-rr-check" aria-hidden="true"></i>تأكيد الإضافة</button></form>
            </header>
            <div class="directory-scroll" tabindex="0" role="region" aria-label="المعاينة">
                <table class="directory-table">
                    <thead><tr><th scope="col">المنتج</th><th scope="col">دلوقتي</th><th scope="col">الزيادة</th><th scope="col">بعد الإضافة</th></tr></thead>
                    <tbody>
                    @foreach(array_slice($preview['products'], 0, 100) as $item)
                        <tr><td>{{ $item['name'] }}</td><td class="pv-num">{{ number_format($item['total']) }}</td><td class="pv-plus">+{{ number_format($preview['amount']) }}</td><td class="pv-total">{{ number_format($item['result']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if(count($preview['products']) > 100)<p class="pv-muted px-3 py-2 mb-0">بيعرض أول 100 منتج بس، والزيادة هتتضاف على الكل.</p>@endif
        </section>
    @endif
</main>
@include('admin-views.business-settings.partials._quick-views')
@endsection
@push('script')
<script>
(function () {
    var form = document.querySelector('[data-pv-form]');
    if (!form) return;
    var all = form.querySelector('[data-pv-all]');
    var items = Array.prototype.slice.call(form.querySelectorAll('[data-pv-item]'));
    var count = form.querySelector('[data-pv-count]');
    var selectedScope = form.querySelector('input[name=selection][value=selected]');
    function refresh() {
        var picked = items.filter(function (box) { return box.checked; }).length;
        count.textContent = '(' + picked + ')';
        if (all) { all.checked = picked > 0 && picked === items.length; all.indeterminate = picked > 0 && picked < items.length; }
    }
    if (all) all.addEventListener('change', function () { items.forEach(function (box) { box.checked = all.checked; }); selectedScope.checked = true; refresh(); });
    items.forEach(function (box) { box.addEventListener('change', function () { if (box.checked) selectedScope.checked = true; refresh(); }); });
    form.addEventListener('submit', function (event) {
        if (selectedScope.checked && !items.some(function (box) { return box.checked; })) {
            event.preventDefault();
            window.alert('حدد منتج واحد على الأقل، أو اختار «كل الصفحة دي».');
        }
    });
    var apply = document.querySelector('[data-pv-apply]');
    if (apply) apply.closest('.pv-preview').scrollIntoView({block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
    if (apply) apply.addEventListener('submit', function (event) {
        if (!window.confirm('تأكيد إضافة المشاهدات؟ الزيادة مش هتتلغي بعد الحفظ.')) { event.preventDefault(); return; }
        apply.querySelector('button').disabled = true;
    });
    refresh();
})();
</script>
@endpush

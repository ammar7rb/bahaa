@extends('layouts.admin.app')
@section('title', 'ترتيب المنتجات')
@section('content')
<?php
    $arabicNames = ['featured_products' => 'منتجات مميزة', 'latest_products' => 'أحدث المنتجات', 'best_selling' => 'الأكثر مبيعًا',
        'top_rated' => 'الأعلى تقييمًا', 'savings_offers' => 'عروض التوفير', 'featured_deals' => 'تسوّق ووفّر'];
    $label = fn (array $section) => $arabicNames[$section['key']] ?? (preg_match('/\p{Arabic}/u', (string) $section['label'])
        ? $section['label'] : str_replace('_', ' ', translate($section['label'])));
    $groups = [
        'أقسام الصفحة الرئيسية' => collect($sections)->filter(fn ($s) => !str_starts_with($s['key'], 'listing:') && !str_starts_with($s['key'], 'category:')),
        'القوائم' => collect($sections)->filter(fn ($s) => str_starts_with($s['key'], 'listing:')),
        'التصنيفات' => collect($sections)->filter(fn ($s) => str_starts_with($s['key'], 'category:')),
    ];
    $shown = collect($ids)->filter(fn ($id) => $products->has($id))->values();
    $mode = $selected['source_mode'] ?? null;
?>
<div class="content container-fluid product-order" dir="rtl">
    @include('admin-views.product.partials._management-nav')
    <header class="po-head">
        <div>
            <h1 class="h2 mb-1"><i class="fi fi-rr-sort-amount-down" aria-hidden="true"></i> ترتيب المنتجات</h1>
            <p class="text-muted mb-0">اختار المكان، واسحب المنتجات بالترتيب اللي العميل يشوفه. الترتيب واحد في الموقع والتطبيق.</p>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('admin.products.all') }}">كل المنتجات</a>
    </header>

    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <form method="get" class="po-picker">
        <label for="section">بترتب منتجات</label>
        <select id="section" name="section" class="form-control" onchange="this.form.submit()">
            @foreach($groups as $groupLabel => $items)
                @if($items->isNotEmpty())
                    <optgroup label="{{ $groupLabel }}">
                        @foreach($items as $section)
                            <option value="{{ $section['key'] }}" @selected(($selected['key'] ?? null) === $section['key'])>{{ str_replace([' — الويب والتطبيق', 'تصنيف: '], '', $label($section)) }}</option>
                        @endforeach
                    </optgroup>
                @endif
            @endforeach
        </select>
        <noscript><button class="btn btn-primary" type="submit">عرض</button></noscript>
        @if($selected)
            <span class="po-meta">{{ $shown->count() }} منتج @if($mode) · {{ $mode === 'manual' ? 'اختيار يدوي' : 'اختيار تلقائي' }}@endif</span>
        @endif
    </form>

    @if($selected && $shown->isNotEmpty())
        <form method="post" action="{{ route('admin.products.order.save') }}" class="po-form" data-po-form>
            @csrf
            <input type="hidden" name="section" value="{{ $selected['key'] }}">
            <p class="po-hint" id="po-hint">اسحب الصف من المقبض، أو استخدم الأسهم. الأول في القائمة بيظهر الأول.</p>
            <ol class="po-list" data-po-list aria-describedby="po-hint">
                @foreach($shown as $position => $id)
                    @php($product = $products->get($id))
                    <li class="po-item" draggable="true" data-po-item>
                        <span class="po-handle" aria-hidden="true"><i class="fi fi-rr-menu-burger"></i></span>
                        <strong class="po-rank" data-po-rank>{{ $position + 1 }}</strong>
                        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="52" loading="lazy">
                        <span class="po-name">
                            <span>{{ $product->name }}</span>
                            <bdi dir="ltr">{{ $product->public_code }}</bdi>
                        </span>
                        <span class="po-moves">
                            <button type="button" class="po-move" data-po-move="top" aria-label="نقل {{ $product->name }} لأول القائمة" title="لأول القائمة"><i class="fi fi-rr-angle-double-small-up" aria-hidden="true"></i></button>
                            <button type="button" class="po-move" data-po-move="up" aria-label="تحريك {{ $product->name }} لفوق" title="لفوق"><i class="fi fi-rr-angle-small-up" aria-hidden="true"></i></button>
                            <button type="button" class="po-move" data-po-move="down" aria-label="تحريك {{ $product->name }} لتحت" title="لتحت"><i class="fi fi-rr-angle-small-down" aria-hidden="true"></i></button>
                        </span>
                        <input type="hidden" name="order[{{ $id }}]" value="{{ $position + 1 }}" data-po-input>
                    </li>
                @endforeach
            </ol>
            <div class="po-bar" data-po-bar>
                <span data-po-status aria-live="polite">الترتيب محفوظ.</span>
                <button class="btn btn-outline-secondary" type="button" data-po-reset disabled>رجّع الترتيب</button>
                <button class="btn btn-primary" type="submit" data-po-save disabled><i class="fi fi-rr-check" aria-hidden="true"></i> حفظ الترتيب</button>
            </div>
        </form>
    @else
        <div class="po-empty">
            <strong>مفيش منتجات هنا لسه</strong>
            <span>المكان ده مفيهوش منتجات منشورة. اختار مكان تاني من القائمة.</span>
        </div>
    @endif
</div>
@endsection

@push('css_or_js')
<style>
.product-order .po-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:18px}
.product-order .po-picker{display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;margin-bottom:18px;padding:14px 16px;border:1px solid var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff)}
.product-order .po-picker label{margin:0;font-weight:700;color:var(--v2-fg,#172942)}
.product-order .po-picker select{flex:1 1 260px;max-width:420px;min-height:44px;border-radius:10px}
.product-order .po-meta{font-size:13px;color:var(--v2-fg-dim,#5a6b82)}
.product-order .po-hint{margin:0 2px 10px;font-size:13px;color:var(--v2-fg-dim,#5a6b82)}
.product-order .po-list{list-style:none;margin:0;padding:0;border:1px solid var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff);overflow:hidden}
.product-order .po-item{display:grid;grid-template-columns:28px 44px 52px minmax(0,1fr) auto;align-items:center;gap:14px;padding:10px 16px;border-top:1px solid var(--v2-border,#dbe4f0);background:var(--v2-surface,#fff);cursor:grab}
.product-order .po-item:first-child{border-top:0}
.product-order .po-item:hover{background:var(--v2-primary-softer,#fafcff)}
.product-order .po-item.is-dragging{opacity:.45}
.product-order .po-item.is-moved{background:var(--v2-primary-soft,#eef3fb)}
.product-order .po-handle{color:var(--v2-fg-muted,#8a99ad);font-size:16px;line-height:1}
.product-order .po-rank{display:grid;place-items:center;width:36px;height:36px;border-radius:10px;background:var(--v2-primary-soft,#eef3fb);color:var(--v2-primary,#1a428a);font-size:15px;font-variant-numeric:tabular-nums}
.product-order .po-item:nth-child(-n+3) .po-rank{background:var(--v2-primary,#1a428a);color:#fff}
.product-order .po-item img{width:52px;height:52px;object-fit:contain;border:1px solid var(--v2-border,#dbe4f0);border-radius:10px;background:var(--v2-surface,#fff)}
.product-order .po-name{display:flex;flex-direction:column;min-width:0}
.product-order .po-name span{font-weight:700;color:var(--v2-fg,#172942);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.product-order .po-name bdi{align-self:flex-start;font-size:12px;color:var(--v2-fg-dim,#5a6b82)}
.product-order .po-moves{display:flex;gap:4px}
.product-order .po-move{display:grid;place-items:center;width:34px;height:34px;border:1px solid var(--v2-border,#dbe4f0);border-radius:8px;background:var(--v2-surface,#fff);color:var(--v2-fg,#33475f);cursor:pointer}
.product-order .po-move:hover{border-color:var(--v2-primary,#1a428a);color:var(--v2-primary,#1a428a)}
.product-order .po-move:focus-visible{outline:2px solid var(--v2-primary,#1a428a);outline-offset:2px}
.product-order .po-move:disabled{opacity:.35;cursor:default}
.product-order .po-bar{position:sticky;bottom:0;z-index:5;display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:10px;margin-top:14px;padding:12px 16px;border:1px solid var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff);box-shadow:0 -6px 18px rgba(23,41,66,.06)}
.product-order .po-bar span{margin-inline-end:auto;font-size:13px;color:var(--v2-fg-dim,#5a6b82)}
.product-order .po-bar.is-dirty{border-color:var(--v2-primary,#1a428a)}
.product-order .po-bar.is-dirty span{color:var(--v2-primary,#1a428a);font-weight:700}
.product-order .po-empty{display:flex;flex-direction:column;gap:4px;padding:48px 20px;border:1px dashed var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff);text-align:center;color:var(--v2-fg-dim,#5a6b82)}
.product-order .po-empty strong{color:var(--v2-fg,#172942)}
@media(max-width:575px){.product-order .po-bar{position:static}.product-order .po-item{grid-template-columns:36px 44px minmax(0,1fr);gap:10px}.product-order .po-handle{display:none}.product-order .po-moves{grid-column:1/-1;justify-content:flex-end}}
@media(prefers-reduced-motion:no-preference){.product-order .po-item{transition:background-color .15s}}
</style>
@endpush

@push('script')
<script>
(function () {
    var form = document.querySelector('[data-po-form]');
    if (!form) return;
    var list = form.querySelector('[data-po-list]');
    var bar = form.querySelector('[data-po-bar]');
    var status = form.querySelector('[data-po-status]');
    var save = form.querySelector('[data-po-save]');
    var reset = form.querySelector('[data-po-reset]');
    var items = function () { return Array.prototype.slice.call(list.querySelectorAll('[data-po-item]')); };
    var initial = items();
    var dragged = null;

    function refresh() {
        var all = items();
        var dirty = all.some(function (item, index) { return item !== initial[index]; });
        all.forEach(function (item, index) {
            item.querySelector('[data-po-rank]').textContent = index + 1;
            item.querySelector('[data-po-input]').value = index + 1;
            item.classList.toggle('is-moved', item !== initial[index]);
            item.querySelector('[data-po-move="top"]').disabled = index === 0;
            item.querySelector('[data-po-move="up"]').disabled = index === 0;
            item.querySelector('[data-po-move="down"]').disabled = index === all.length - 1;
        });
        bar.classList.toggle('is-dirty', dirty);
        save.disabled = !dirty;
        reset.disabled = !dirty;
        status.textContent = dirty ? 'فيه تغيير في الترتيب، احفظه عشان يظهر للعملاء.' : 'الترتيب محفوظ.';
    }

    list.addEventListener('click', function (event) {
        var button = event.target.closest('[data-po-move]');
        if (!button) return;
        var item = button.closest('[data-po-item]');
        var move = button.dataset.poMove;
        if (move === 'top') list.prepend(item);
        if (move === 'up' && item.previousElementSibling) list.insertBefore(item, item.previousElementSibling);
        if (move === 'down' && item.nextElementSibling) list.insertBefore(item.nextElementSibling, item);
        refresh();
        var again = item.querySelector('[data-po-move="' + move + '"]');
        (again && !again.disabled ? again : item.querySelector('.po-move:not(:disabled)')).focus();
    });

    list.addEventListener('dragstart', function (event) {
        dragged = event.target.closest('[data-po-item]');
        if (!dragged) return;
        dragged.classList.add('is-dragging');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', '');
    });
    list.addEventListener('dragover', function (event) {
        if (!dragged) return;
        event.preventDefault();
        var target = event.target.closest('[data-po-item]');
        if (!target || target === dragged) return;
        var box = target.getBoundingClientRect();
        list.insertBefore(dragged, event.clientY > box.top + box.height / 2 ? target.nextElementSibling : target);
    });
    list.addEventListener('dragend', function () {
        if (dragged) dragged.classList.remove('is-dragging');
        dragged = null;
        refresh();
    });

    reset.addEventListener('click', function () {
        initial.forEach(function (item) { list.append(item); });
        refresh();
    });
    window.addEventListener('beforeunload', function (event) {
        if (!save.disabled && !form.dataset.sending) { event.preventDefault(); event.returnValue = ''; }
    });
    form.addEventListener('submit', function () { form.dataset.sending = '1'; save.disabled = true; });
    refresh();
})();
</script>
@endpush

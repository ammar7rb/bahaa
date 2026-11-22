@php
    $adCapacity = $workspace['capacity'];
    $adSubscription = $workspace['subscription'];
    $adPlaced = collect($workspace['slots'])->pluck('product.id')->filter()->map(fn ($id) => (int) $id)->all();
    $adProducts = collect($workspace['products']);
    $adStates = ['available' => 'متاحة', 'occupied' => 'نشطة', 'reserved' => 'إضافة غير مكتملة', 'expired' => 'منتهية'];
@endphp
<div class="content container-fluid vendor-finance-page vendor-advertising-workspace vsl-page" dir="rtl">
    <header class="vsl-hero">
        <span class="vsl-hero__icon" aria-hidden="true"><i class="fi fi-rr-megaphone"></i></span>
        <div class="vsl-hero__copy">
            <h1>المساحات الإعلانية</h1>
            <p>المنتج اللي في مساحة إعلانية بيظهر للعملاء، وطلباته بتوصلك على طول.</p>
        </div>
        <a class="btn vsl-hero__btn" href="{{ route('vendor.packages.index') }}"><i class="fi fi-rr-box-open" aria-hidden="true"></i> اشتراكاتي</a>
    </header>

    @if(session('vendor_product_published'))<div class="alert alert-success" role="status">تم نشر المنتج بنجاح</div>@endif
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ translate($errors->first()) }}</div>@endif

    <section class="vsl-summary" aria-label="ملخص المساحات">
        <div class="vsl-summary__package">
            <small>الباقة الحالية</small>
            <strong>{{ $adSubscription['package_name'] ?? 'لا يوجد اشتراك مدفوع' }}</strong>
            @if($adSubscription)<span>صالحة حتى <bdi>{{ $adSubscription['expires_at']?->format('Y/m/d') }}</bdi></span>@else<a href="{{ route('vendor.packages.index') }}">اشترك في باقة</a>@endif
        </div>
        <dl class="vsl-summary__stats">
            <div><dt>الإجمالي</dt><dd>{{ $adCapacity['total'] }}</dd></div>
            <div class="is-active"><dt>نشطة</dt><dd>{{ $adCapacity['used'] }}</dd></div>
            <div class="is-free"><dt>متاحة</dt><dd>{{ $adCapacity['available'] }}</dd></div>
            @if($adCapacity['reserved'])<div><dt>قيد الإضافة</dt><dd>{{ $adCapacity['reserved'] }}</dd></div>@endif
            @if($adCapacity['additional'])<div><dt>إضافية</dt><dd>{{ $adCapacity['additional'] }}</dd></div>@endif
        </dl>
    </section>

    <div class="vsl-grid">
    @foreach($workspace['slots'] as $slot)
        @php
            $product = $slot['product'];
            $state = $slot['capacity_status'];
        @endphp
        <article class="vsl-slot is-{{ $state }}" aria-labelledby="slot-title-{{ $slot['id'] }}">
            <header class="vsl-slot__head">
                <h2 id="slot-title-{{ $slot['id'] }}">مساحة {{ $slot['position'] }}</h2>
                <span class="vsl-state vsl-state--{{ $state }}">{{ $adStates[$state] ?? $state }}</span>
            </header>
            <p class="vsl-slot__meta">{{ ($slot['extra_ad_purchase_id'] ?? null) ? 'مساحة إضافية' : 'ضمن الباقة' }} · حتى <bdi>{{ \Carbon\Carbon::parse($slot['expires_at'])->timezone(config('app.timezone'))->format('Y/m/d') }}</bdi></p>

            @if($product)
                <div class="vsl-product">
                    @if($product['thumbnail_url'] ?? null)<img class="{{ $state === 'expired' ? 'is-inactive' : '' }}" src="{{ $product['thumbnail_url'] }}" alt="" loading="lazy">@else<span class="vsl-product__ph" aria-hidden="true">@include('layouts.vendor.partials.v2._workspace-icon',['icon'=>'products'])</span>@endif
                    <div>
                        <h3>{{ $product['name'] }}</h3>
                        <span><bdi>{{ webCurrencyConverter(amount: $product['unit_price'] ?? 0) }}</bdi> · المخزون {{ number_format($product['current_stock'] ?? 0) }}</span>
                        <span>{{ $slot['statistics']['visits'] ?? 0 }} زيارة · {{ $slot['statistics']['orders'] ?? 0 }} طلب</span>
                    </div>
                </div>
                <div class="vsl-slot__actions">
                    <a class="btn btn-outline-primary" href="{{ route('vendor.products.update', $product['id']) }}"><i class="fi fi-rr-edit" aria-hidden="true"></i> تعديل</a>
                    @if($slot['editable'] && $state !== 'reserved')
                        <button type="button" class="btn btn-outline-primary" data-vsl-pick data-vsl-action="{{ route('vendor.packages.slots.update', $slot['id']) }}" data-vsl-revision="{{ $slot['assignment_revision'] ?? 0 }}" data-vsl-current="{{ $product['id'] }}"><i class="fi fi-rr-refresh" aria-hidden="true"></i> تغيير المنتج</button>
                        <form method="post" action="{{ route('vendor.packages.slots.update', $slot['id']) }}" data-confirm-message="هيتوقف ظهور المنتج للعملاء، والمنتج نفسه هيفضل محفوظ." data-confirm-title="إزالة من المساحة" data-confirm-ok="إزالة" data-confirm-danger="1">@csrf<input type="hidden" name="slot_revision" value="{{ $slot['assignment_revision'] ?? 0 }}"><input type="hidden" name="product_id" value=""><button class="btn btn-outline-danger"><i class="fi fi-rr-trash" aria-hidden="true"></i> إزالة</button></form>
                    @endif
                </div>
            @elseif($state === 'reserved')
                <p class="vsl-slot__empty">بدأت إضافة منتج جديد هنا ولم تكتمل.</p>
                @if($slot['editable'])<form method="post" action="{{ route('vendor.packages.slots.cancel-reservation', $slot['id']) }}">@csrf<button class="btn btn-outline-primary w-100">إلغاء الإضافة</button></form>@endif
            @elseif($state === 'available' && $slot['editable'])
                <div class="vsl-slot__empty"><i class="fi fi-rr-add" aria-hidden="true"></i><span>المساحة فاضية</span></div>
                <button type="button" class="btn btn--primary w-100" data-vsl-pick data-vsl-action="{{ route('vendor.packages.slots.update', $slot['id']) }}" data-vsl-revision="{{ $slot['assignment_revision'] ?? 0 }}" @disabled($adProducts->isEmpty())><i class="fi fi-rr-box-open" aria-hidden="true"></i> اختيار منتج من منتجاتي</button>
                @if(config('vendor_advertising.creation_slots_enabled'))
                    <form method="post" action="{{ route('vendor.packages.slots.open', $slot['id']) }}" class="mt-2">@csrf<button class="btn btn-link w-100 vsl-slot__new">أو أضف منتج جديد في المساحة دي</button></form>
                @endif
            @else
                <p class="vsl-slot__empty">{{ $state === 'expired' ? 'انتهت صلاحية المساحة.' : 'المساحة غير متاحة للتعديل حاليًا.' }}</p>
            @endif
        </article>
    @endforeach
        <article class="vsl-slot vsl-slot--buy">
            <header class="vsl-slot__head"><h2>مساحة إضافية</h2></header>
            <p class="vsl-slot__meta">تنتهي مع اشتراكك الحالي ولا تتجدد تلقائيًا.</p>
            @if($extraSettings['enabled'] && $extraSettings['unit_price'] > 0 && $summary['active_subscription'])
                <strong class="vsl-price"><bdi>{{ webCurrencyConverter(amount: $extraSettings['unit_price']) }}</bdi> <small>للمساحة</small></strong>
                @if(config('vendor_advertising.extra_publish_enabled') && config('vendor_product_workspace.enabled'))
                    <a class="btn btn--primary w-100" href="{{ route('vendor.products.add', ['extra_ad' => 1]) }}">إضافة مساحة بمنتج جديد</a>
                @endif
                <a class="btn btn-outline-primary w-100 mt-2" href="#extra-vsl-purchase">شراء مساحات إضافية</a>
            @else
                <p class="vsl-slot__empty">الشراء متاح بعد الاشتراك في باقة وتحديد الإدارة لسعر المساحة.</p>
            @endif
        </article>
    </div>

    <dialog class="vsl-picker" id="vsl-picker" aria-labelledby="vsl-picker-title">
        <form method="post" data-vsl-form>
            @csrf
            <input type="hidden" name="slot_revision" value="0" data-vsl-revision-input>
            <div class="vsl-picker__head">
                <h2 id="vsl-picker-title">اختر منتج للمساحة</h2>
                <button type="button" class="vsl-picker__close" data-vsl-close aria-label="إغلاق"><i class="fi fi-rr-cross-small" aria-hidden="true"></i></button>
            </div>
            <input type="search" class="form-control vsl-picker__search" placeholder="ابحث باسم المنتج" data-vsl-search-input aria-label="بحث في المنتجات">
            <div class="vsl-picker__list" role="list">
                @forelse($adProducts as $choice)
                    @php($inSlot = in_array((int) $choice['id'], $adPlaced, true))
                    <label class="vsl-choice" role="listitem" data-vsl-choice data-name="{{ \Illuminate\Support\Str::lower($choice['name']) }}">
                        <input type="radio" name="product_id" value="{{ $choice['id'] }}" required @disabled($inSlot) data-in-slot="{{ $inSlot ? 1 : 0 }}">
                        @if($choice['thumbnail_url'] ?? null)<img src="{{ $choice['thumbnail_url'] }}" alt="" width="52" height="52" loading="lazy">@else<span class="vsl-product__ph" aria-hidden="true">@include('layouts.vendor.partials.v2._workspace-icon',['icon'=>'products'])</span>@endif
                        <span class="vsl-choice__text"><strong>{{ $choice['name'] }}</strong><small><bdi>{{ webCurrencyConverter(amount: $choice['unit_price'] ?? 0) }}</bdi> · المخزون {{ number_format($choice['current_stock'] ?? 0) }}</small></span>
                        @if($inSlot)<span class="vsl-state vsl-state--occupied">في مساحة</span>@endif
                    </label>
                @empty
                    <p class="vsl-picker__none">لا توجد منتجات محفوظة. أضف منتجًا أولًا.</p>
                @endforelse
                <p class="vsl-picker__none" data-vsl-no-match hidden>لا يوجد منتج بالاسم ده.</p>
            </div>
            <div class="vsl-picker__foot">
                <a class="btn btn-outline-secondary" href="{{ route('vendor.products.add') }}">إضافة منتج جديد</a>
                <button type="submit" class="btn btn--primary">نشر المنتج في المساحة</button>
            </div>
        </form>
    </dialog>

    @include('vendor-views.product.partials.saved-advertisements')
    <div id="extra-vsl-purchase">@include('vendor-views.package.partials.extra-ads')</div>
</div>

<style>
.vsl-page .vsl-hero{display:flex;flex-wrap:wrap;align-items:center;gap:14px;margin-bottom:16px;padding:20px 22px;border-radius:20px;background:linear-gradient(135deg,#173556,#1f4b80);color:#fff}
.vsl-page .vsl-hero__icon{display:grid;place-items:center;width:52px;height:52px;border-radius:16px;background:rgba(255,255,255,.14);font-size:24px}
.vsl-page .vsl-hero__copy{flex:1;min-width:220px}
.vsl-page .vsl-hero h1{margin:0;font-size:24px;font-weight:800;color:#fff}
.vsl-page .vsl-hero p{margin:4px 0 0;color:#d9e6f4;font-size:14px}
.vsl-page .vsl-hero__btn{background:#fff;color:#173556;border-radius:12px;font-weight:700}
.vsl-page .vsl-summary{display:flex;flex-wrap:wrap;gap:14px;align-items:stretch;margin-bottom:18px}
.vsl-page .vsl-summary__package{flex:1;min-width:220px;display:flex;flex-direction:column;gap:2px;padding:16px 18px;border:1px solid #dce4f0;border-radius:16px;background:#fff}
.vsl-page .vsl-summary__package small{color:#64748b;font-size:12px}
.vsl-page .vsl-summary__package strong{font-size:18px;font-weight:800;color:#173556}
.vsl-page .vsl-summary__package span{color:#52627a;font-size:13px}
.vsl-page .vsl-summary__stats{display:flex;flex-wrap:wrap;gap:10px;margin:0}
.vsl-page .vsl-summary__stats>div{min-width:96px;padding:14px 16px;border:1px solid #dce4f0;border-radius:16px;background:#fff;text-align:center}
.vsl-page .vsl-summary__stats dt{font-size:12px;font-weight:600;color:#64748b}
.vsl-page .vsl-summary__stats dd{margin:4px 0 0;font-size:24px;font-weight:800;color:#173556}
.vsl-page .vsl-summary__stats .is-active dd{color:#16a34a}.vsl-page .vsl-summary__stats .is-free dd{color:#2563eb}
.vsl-page .vsl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:16px;margin-bottom:24px}
.vsl-page .vsl-slot{display:flex;flex-direction:column;gap:10px;padding:16px;border:1px solid #dce4f0;border-radius:18px;background:#fff}
.vsl-page .vsl-slot.is-available{border-style:dashed;border-color:#9fc2ee;background:#fbfdff}
.vsl-page .vsl-slot__head{display:flex;align-items:center;justify-content:space-between;gap:8px}
.vsl-page .vsl-slot__head h2{margin:0;font-size:16px;font-weight:800}
.vsl-page .vsl-slot__meta{margin:0;color:#64748b;font-size:12px}
.vsl-state{display:inline-block;padding:3px 10px;border-radius:50px;font-size:12px;font-weight:700;background:#eef2f8;color:#334155;white-space:nowrap}
.vsl-state--occupied{background:#e4f6ec;color:#16653c}.vsl-state--available{background:#e6efff;color:#1d4ed8}.vsl-state--reserved{background:#fff3d6;color:#8a5a00}.vsl-state--expired{background:#fde8e6;color:#9b2c1f}
.vsl-page .vsl-product{display:flex;gap:12px;align-items:center}
.vsl-page .vsl-product img,.vsl-product__ph{flex:0 0 72px;width:72px;height:72px;object-fit:contain;border:1px solid #e3eaf4;border-radius:14px;background:#fff;display:grid;place-items:center}
.vsl-page .vsl-product img.is-inactive{filter:grayscale(1);opacity:.6}
.vsl-page .vsl-product>div{display:flex;flex-direction:column;gap:3px;min-width:0}
.vsl-page .vsl-product h3{margin:0;font-size:15px;font-weight:800;overflow-wrap:anywhere}
.vsl-page .vsl-product span{font-size:12px;color:#52627a}
.vsl-page .vsl-slot__actions{display:flex;flex-wrap:wrap;gap:6px;margin-top:auto}
.vsl-page .vsl-slot__actions .btn,.vsl-page .vsl-slot__actions form{flex:1}
.vsl-page .vsl-slot__actions form .btn{width:100%}
.vsl-page .vsl-slot__empty{display:flex;flex-direction:column;align-items:center;gap:6px;margin:6px 0;padding:14px;color:#64748b;font-size:13px;text-align:center}
.vsl-page .vsl-slot__empty .fi{font-size:26px;color:#9fc2ee}
.vsl-page .vsl-slot__new{font-size:13px;text-decoration:underline}
.vsl-page .vsl-slot--buy{background:linear-gradient(160deg,#f4f8ff,#fff)}
.vsl-page .vsl-price{font-size:22px;font-weight:800;color:#173556}.vsl-page .vsl-price small{font-size:12px;color:#64748b}
.vsl-picker{width:min(560px,calc(100vw - 24px));max-height:calc(100vh - 32px);padding:0;border:1px solid #dce4f0;border-radius:20px;background:#fff;color:#172942;box-shadow:0 24px 64px rgba(23,41,66,.28)}
.vsl-picker::backdrop{background:rgba(15,23,42,.5)}
.vsl-picker form{display:flex;flex-direction:column;max-height:calc(100vh - 34px)}
.vsl-picker__head{display:flex;align-items:center;justify-content:space-between;padding:16px 18px;border-bottom:1px solid #e5ebf4}
.vsl-picker__head h2{margin:0;font-size:18px;font-weight:800}
.vsl-picker__close{display:grid;place-items:center;width:40px;height:40px;border:0;border-radius:10px;background:#f4f7fc;color:#52627a;cursor:pointer}
.vsl-picker__search{margin:12px 18px 4px;width:auto}
.vsl-picker__list{flex:1;overflow-y:auto;padding:8px 18px;display:grid;gap:8px}
.vsl-choice{display:flex;align-items:center;gap:12px;padding:10px 12px;border:1px solid #dce4f0;border-radius:14px;cursor:pointer;margin:0}
.vsl-choice:hover{border-color:#1a428a}
.vsl-choice:has(input:checked){border-color:#1a428a;background:#eef4fd;box-shadow:0 0 0 2px rgba(26,66,138,.15)}
.vsl-choice:has(input:disabled){opacity:.55;cursor:not-allowed}
.vsl-choice img{width:52px;height:52px;object-fit:contain;border-radius:10px;border:1px solid #e3eaf4;background:#fff;flex-shrink:0}
.vsl-choice .vsl-product__ph{flex-basis:52px;width:52px;height:52px}
.vsl-choice__text{flex:1;display:flex;flex-direction:column;min-width:0}
.vsl-choice__text strong{font-size:14px;overflow-wrap:anywhere}.vsl-choice__text small{color:#64748b;font-size:12px}
.vsl-picker__none{margin:12px 0;text-align:center;color:#64748b}
.vsl-picker__foot{display:flex;gap:10px;justify-content:space-between;padding:14px 18px;border-top:1px solid #e5ebf4}
</style>
<script>
(function () {
    var dialog = document.getElementById('vsl-picker');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    var form = dialog.querySelector('[data-vsl-form]');
    var search = dialog.querySelector('[data-vsl-search-input]');
    var choices = Array.prototype.slice.call(dialog.querySelectorAll('[data-vsl-choice]'));
    var noMatch = dialog.querySelector('[data-vsl-no-match]');
    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-vsl-pick]');
        if (opener) {
            form.action = opener.dataset.vslAction;
            dialog.querySelector('[data-vsl-revision-input]').value = opener.dataset.vslRevision || 0;
            choices.forEach(function (choice) {
                var input = choice.querySelector('input');
                input.checked = false;
                // The current product of this slot can stay; other placed products are locked.
                input.disabled = input.dataset.inSlot === '1' && input.value !== (opener.dataset.vslCurrent || '');
            });
            search.value = ''; filter();
            dialog.showModal();
            search.focus();
        }
        if (event.target.closest('[data-vsl-close]') || event.target === dialog) dialog.close();
    });
    function filter() {
        var term = search.value.trim().toLowerCase(), shown = 0;
        choices.forEach(function (choice) { var hit = !term || choice.dataset.name.indexOf(term) !== -1; choice.hidden = !hit; if (hit) shown++; });
        if (noMatch) noMatch.hidden = shown > 0 || !choices.length;
    }
    search.addEventListener('input', filter);
})();
</script>

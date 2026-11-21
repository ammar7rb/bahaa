@php
    $adCapacity = $workspace['capacity'];
    $adSubscription = $workspace['subscription'];
    $adPlaced = collect($workspace['slots'])->pluck('product.id')->filter()->map(fn ($id) => (int) $id)->all();
    $adProducts = collect($workspace['products']);
    $adStates = ['available' => 'متاحة', 'occupied' => 'نشطة', 'reserved' => 'إضافة غير مكتملة', 'expired' => 'منتهية'];
@endphp
<div class="content container-fluid vendor-finance-page vendor-advertising-workspace ad-page" dir="rtl">
    <header class="ad-hero">
        <span class="ad-hero__icon" aria-hidden="true"><i class="fi fi-rr-megaphone"></i></span>
        <div class="ad-hero__copy">
            <h1>المساحات الإعلانية</h1>
            <p>المنتج اللي في مساحة إعلانية بيظهر للعملاء، وطلباته بتوصلك على طول.</p>
        </div>
        <a class="btn ad-hero__btn" href="{{ route('vendor.packages.index') }}"><i class="fi fi-rr-box-open" aria-hidden="true"></i> اشتراكاتي</a>
    </header>

    @if(session('vendor_product_published'))<div class="alert alert-success" role="status">تم نشر المنتج بنجاح</div>@endif
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ translate($errors->first()) }}</div>@endif

    <section class="ad-summary" aria-label="ملخص المساحات">
        <div class="ad-summary__package">
            <small>الباقة الحالية</small>
            <strong>{{ $adSubscription['package_name'] ?? 'لا يوجد اشتراك مدفوع' }}</strong>
            @if($adSubscription)<span>صالحة حتى <bdi>{{ $adSubscription['expires_at']?->format('Y/m/d') }}</bdi></span>@else<a href="{{ route('vendor.packages.index') }}">اشترك في باقة</a>@endif
        </div>
        <dl class="ad-summary__stats">
            <div><dt>الإجمالي</dt><dd>{{ $adCapacity['total'] }}</dd></div>
            <div class="is-active"><dt>نشطة</dt><dd>{{ $adCapacity['used'] }}</dd></div>
            <div class="is-free"><dt>متاحة</dt><dd>{{ $adCapacity['available'] }}</dd></div>
            @if($adCapacity['reserved'])<div><dt>قيد الإضافة</dt><dd>{{ $adCapacity['reserved'] }}</dd></div>@endif
            @if($adCapacity['additional'])<div><dt>إضافية</dt><dd>{{ $adCapacity['additional'] }}</dd></div>@endif
        </dl>
    </section>

    <div class="ad-grid">
    @foreach($workspace['slots'] as $slot)
        @php
            $product = $slot['product'];
            $state = $slot['capacity_status'];
        @endphp
        <article class="ad-slot is-{{ $state }}" aria-labelledby="slot-title-{{ $slot['id'] }}">
            <header class="ad-slot__head">
                <h2 id="slot-title-{{ $slot['id'] }}">مساحة {{ $slot['position'] }}</h2>
                <span class="ad-state ad-state--{{ $state }}">{{ $adStates[$state] ?? $state }}</span>
            </header>
            <p class="ad-slot__meta">{{ ($slot['extra_ad_purchase_id'] ?? null) ? 'مساحة إضافية' : 'ضمن الباقة' }} · حتى <bdi>{{ \Carbon\Carbon::parse($slot['expires_at'])->timezone(config('app.timezone'))->format('Y/m/d') }}</bdi></p>

            @if($product)
                <div class="ad-product">
                    @if($product['thumbnail_url'] ?? null)<img class="{{ $state === 'expired' ? 'is-inactive' : '' }}" src="{{ $product['thumbnail_url'] }}" alt="" loading="lazy">@else<span class="ad-product__ph" aria-hidden="true">@include('layouts.vendor.partials.v2._workspace-icon',['icon'=>'products'])</span>@endif
                    <div>
                        <h3>{{ $product['name'] }}</h3>
                        <span><bdi>{{ webCurrencyConverter(amount: $product['unit_price'] ?? 0) }}</bdi> · المخزون {{ number_format($product['current_stock'] ?? 0) }}</span>
                        <span>{{ $slot['statistics']['visits'] ?? 0 }} زيارة · {{ $slot['statistics']['orders'] ?? 0 }} طلب</span>
                    </div>
                </div>
                <div class="ad-slot__actions">
                    <a class="btn btn-outline-primary" href="{{ route('vendor.products.update', $product['id']) }}"><i class="fi fi-rr-edit" aria-hidden="true"></i> تعديل</a>
                    @if($slot['editable'] && $state !== 'reserved')
                        <button type="button" class="btn btn-outline-primary" data-ad-pick data-ad-action="{{ route('vendor.packages.slots.update', $slot['id']) }}" data-ad-revision="{{ $slot['assignment_revision'] ?? 0 }}" data-ad-current="{{ $product['id'] }}"><i class="fi fi-rr-refresh" aria-hidden="true"></i> تغيير المنتج</button>
                        <form method="post" action="{{ route('vendor.packages.slots.update', $slot['id']) }}" data-confirm-message="هيتوقف ظهور المنتج للعملاء، والمنتج نفسه هيفضل محفوظ." data-confirm-title="إزالة من المساحة" data-confirm-ok="إزالة" data-confirm-danger="1">@csrf<input type="hidden" name="slot_revision" value="{{ $slot['assignment_revision'] ?? 0 }}"><input type="hidden" name="product_id" value=""><button class="btn btn-outline-danger"><i class="fi fi-rr-trash" aria-hidden="true"></i> إزالة</button></form>
                    @endif
                </div>
            @elseif($state === 'reserved')
                <p class="ad-slot__empty">بدأت إضافة منتج جديد هنا ولم تكتمل.</p>
                @if($slot['editable'])<form method="post" action="{{ route('vendor.packages.slots.cancel-reservation', $slot['id']) }}">@csrf<button class="btn btn-outline-primary w-100">إلغاء الإضافة</button></form>@endif
            @elseif($state === 'available' && $slot['editable'])
                <div class="ad-slot__empty"><i class="fi fi-rr-add" aria-hidden="true"></i><span>المساحة فاضية</span></div>
                <button type="button" class="btn btn--primary w-100" data-ad-pick data-ad-action="{{ route('vendor.packages.slots.update', $slot['id']) }}" data-ad-revision="{{ $slot['assignment_revision'] ?? 0 }}" @disabled($adProducts->isEmpty())><i class="fi fi-rr-box-open" aria-hidden="true"></i> اختيار منتج من منتجاتي</button>
                @if(config('vendor_advertising.creation_slots_enabled'))
                    <form method="post" action="{{ route('vendor.packages.slots.open', $slot['id']) }}" class="mt-2">@csrf<button class="btn btn-link w-100 ad-slot__new">أو أضف منتج جديد في المساحة دي</button></form>
                @endif
            @else
                <p class="ad-slot__empty">{{ $state === 'expired' ? 'انتهت صلاحية المساحة.' : 'المساحة غير متاحة للتعديل حاليًا.' }}</p>
            @endif
        </article>
    @endforeach
        <article class="ad-slot ad-slot--buy">
            <header class="ad-slot__head"><h2>مساحة إضافية</h2></header>
            <p class="ad-slot__meta">تنتهي مع اشتراكك الحالي ولا تتجدد تلقائيًا.</p>
            @if($extraSettings['enabled'] && $extraSettings['unit_price'] > 0 && $summary['active_subscription'])
                <strong class="ad-price"><bdi>{{ webCurrencyConverter(amount: $extraSettings['unit_price']) }}</bdi> <small>للمساحة</small></strong>
                @if(config('vendor_advertising.extra_publish_enabled') && config('vendor_product_workspace.enabled'))
                    <a class="btn btn--primary w-100" href="{{ route('vendor.products.add', ['extra_ad' => 1]) }}">إضافة مساحة بمنتج جديد</a>
                @endif
                <a class="btn btn-outline-primary w-100 mt-2" href="#extra-ad-purchase">شراء مساحات إضافية</a>
            @else
                <p class="ad-slot__empty">الشراء متاح بعد الاشتراك في باقة وتحديد الإدارة لسعر المساحة.</p>
            @endif
        </article>
    </div>

    <dialog class="ad-picker" id="ad-picker" aria-labelledby="ad-picker-title">
        <form method="post" data-ad-form>
            @csrf
            <input type="hidden" name="slot_revision" value="0" data-ad-revision-input>
            <div class="ad-picker__head">
                <h2 id="ad-picker-title">اختر منتج للمساحة</h2>
                <button type="button" class="ad-picker__close" data-ad-close aria-label="إغلاق"><i class="fi fi-rr-cross-small" aria-hidden="true"></i></button>
            </div>
            <input type="search" class="form-control ad-picker__search" placeholder="ابحث باسم المنتج" data-ad-search-input aria-label="بحث في المنتجات">
            <div class="ad-picker__list" role="list">
                @forelse($adProducts as $choice)
                    @php($inSlot = in_array((int) $choice['id'], $adPlaced, true))
                    <label class="ad-choice" role="listitem" data-ad-choice data-name="{{ \Illuminate\Support\Str::lower($choice['name']) }}">
                        <input type="radio" name="product_id" value="{{ $choice['id'] }}" required @disabled($inSlot) data-in-slot="{{ $inSlot ? 1 : 0 }}">
                        @if($choice['thumbnail_url'] ?? null)<img src="{{ $choice['thumbnail_url'] }}" alt="" width="52" height="52" loading="lazy">@else<span class="ad-product__ph" aria-hidden="true">@include('layouts.vendor.partials.v2._workspace-icon',['icon'=>'products'])</span>@endif
                        <span class="ad-choice__text"><strong>{{ $choice['name'] }}</strong><small><bdi>{{ webCurrencyConverter(amount: $choice['unit_price'] ?? 0) }}</bdi> · المخزون {{ number_format($choice['current_stock'] ?? 0) }}</small></span>
                        @if($inSlot)<span class="ad-state ad-state--occupied">في مساحة</span>@endif
                    </label>
                @empty
                    <p class="ad-picker__none">لا توجد منتجات محفوظة. أضف منتجًا أولًا.</p>
                @endforelse
                <p class="ad-picker__none" data-ad-no-match hidden>لا يوجد منتج بالاسم ده.</p>
            </div>
            <div class="ad-picker__foot">
                <a class="btn btn-outline-secondary" href="{{ route('vendor.products.add') }}">إضافة منتج جديد</a>
                <button type="submit" class="btn btn--primary">نشر المنتج في المساحة</button>
            </div>
        </form>
    </dialog>

    @include('vendor-views.product.partials.saved-advertisements')
    <div id="extra-ad-purchase">@include('vendor-views.package.partials.extra-ads')</div>
</div>

<style>
.ad-page .ad-hero{display:flex;flex-wrap:wrap;align-items:center;gap:14px;margin-bottom:16px;padding:20px 22px;border-radius:20px;background:linear-gradient(135deg,#173556,#1f4b80);color:#fff}
.ad-page .ad-hero__icon{display:grid;place-items:center;width:52px;height:52px;border-radius:16px;background:rgba(255,255,255,.14);font-size:24px}
.ad-page .ad-hero__copy{flex:1;min-width:220px}
.ad-page .ad-hero h1{margin:0;font-size:24px;font-weight:800;color:#fff}
.ad-page .ad-hero p{margin:4px 0 0;color:#d9e6f4;font-size:14px}
.ad-page .ad-hero__btn{background:#fff;color:#173556;border-radius:12px;font-weight:700}
.ad-page .ad-summary{display:flex;flex-wrap:wrap;gap:14px;align-items:stretch;margin-bottom:18px}
.ad-page .ad-summary__package{flex:1;min-width:220px;display:flex;flex-direction:column;gap:2px;padding:16px 18px;border:1px solid #dce4f0;border-radius:16px;background:#fff}
.ad-page .ad-summary__package small{color:#64748b;font-size:12px}
.ad-page .ad-summary__package strong{font-size:18px;font-weight:800;color:#173556}
.ad-page .ad-summary__package span{color:#52627a;font-size:13px}
.ad-page .ad-summary__stats{display:flex;flex-wrap:wrap;gap:10px;margin:0}
.ad-page .ad-summary__stats>div{min-width:96px;padding:14px 16px;border:1px solid #dce4f0;border-radius:16px;background:#fff;text-align:center}
.ad-page .ad-summary__stats dt{font-size:12px;font-weight:600;color:#64748b}
.ad-page .ad-summary__stats dd{margin:4px 0 0;font-size:24px;font-weight:800;color:#173556}
.ad-page .ad-summary__stats .is-active dd{color:#16a34a}.ad-page .ad-summary__stats .is-free dd{color:#2563eb}
.ad-page .ad-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:16px;margin-bottom:24px}
.ad-page .ad-slot{display:flex;flex-direction:column;gap:10px;padding:16px;border:1px solid #dce4f0;border-radius:18px;background:#fff}
.ad-page .ad-slot.is-available{border-style:dashed;border-color:#9fc2ee;background:#fbfdff}
.ad-page .ad-slot__head{display:flex;align-items:center;justify-content:space-between;gap:8px}
.ad-page .ad-slot__head h2{margin:0;font-size:16px;font-weight:800}
.ad-page .ad-slot__meta{margin:0;color:#64748b;font-size:12px}
.ad-state{display:inline-block;padding:3px 10px;border-radius:50px;font-size:12px;font-weight:700;background:#eef2f8;color:#334155;white-space:nowrap}
.ad-state--occupied{background:#e4f6ec;color:#16653c}.ad-state--available{background:#e6efff;color:#1d4ed8}.ad-state--reserved{background:#fff3d6;color:#8a5a00}.ad-state--expired{background:#fde8e6;color:#9b2c1f}
.ad-page .ad-product{display:flex;gap:12px;align-items:center}
.ad-page .ad-product img,.ad-product__ph{flex:0 0 72px;width:72px;height:72px;object-fit:contain;border:1px solid #e3eaf4;border-radius:14px;background:#fff;display:grid;place-items:center}
.ad-page .ad-product img.is-inactive{filter:grayscale(1);opacity:.6}
.ad-page .ad-product>div{display:flex;flex-direction:column;gap:3px;min-width:0}
.ad-page .ad-product h3{margin:0;font-size:15px;font-weight:800;overflow-wrap:anywhere}
.ad-page .ad-product span{font-size:12px;color:#52627a}
.ad-page .ad-slot__actions{display:flex;flex-wrap:wrap;gap:6px;margin-top:auto}
.ad-page .ad-slot__actions .btn,.ad-page .ad-slot__actions form{flex:1}
.ad-page .ad-slot__actions form .btn{width:100%}
.ad-page .ad-slot__empty{display:flex;flex-direction:column;align-items:center;gap:6px;margin:6px 0;padding:14px;color:#64748b;font-size:13px;text-align:center}
.ad-page .ad-slot__empty .fi{font-size:26px;color:#9fc2ee}
.ad-page .ad-slot__new{font-size:13px;text-decoration:underline}
.ad-page .ad-slot--buy{background:linear-gradient(160deg,#f4f8ff,#fff)}
.ad-page .ad-price{font-size:22px;font-weight:800;color:#173556}.ad-page .ad-price small{font-size:12px;color:#64748b}
.ad-picker{width:min(560px,calc(100vw - 24px));max-height:calc(100vh - 32px);padding:0;border:1px solid #dce4f0;border-radius:20px;background:#fff;color:#172942;box-shadow:0 24px 64px rgba(23,41,66,.28)}
.ad-picker::backdrop{background:rgba(15,23,42,.5)}
.ad-picker form{display:flex;flex-direction:column;max-height:calc(100vh - 34px)}
.ad-picker__head{display:flex;align-items:center;justify-content:space-between;padding:16px 18px;border-bottom:1px solid #e5ebf4}
.ad-picker__head h2{margin:0;font-size:18px;font-weight:800}
.ad-picker__close{display:grid;place-items:center;width:40px;height:40px;border:0;border-radius:10px;background:#f4f7fc;color:#52627a;cursor:pointer}
.ad-picker__search{margin:12px 18px 4px;width:auto}
.ad-picker__list{flex:1;overflow-y:auto;padding:8px 18px;display:grid;gap:8px}
.ad-choice{display:flex;align-items:center;gap:12px;padding:10px 12px;border:1px solid #dce4f0;border-radius:14px;cursor:pointer;margin:0}
.ad-choice:hover{border-color:#1a428a}
.ad-choice:has(input:checked){border-color:#1a428a;background:#eef4fd;box-shadow:0 0 0 2px rgba(26,66,138,.15)}
.ad-choice:has(input:disabled){opacity:.55;cursor:not-allowed}
.ad-choice img{width:52px;height:52px;object-fit:contain;border-radius:10px;border:1px solid #e3eaf4;background:#fff;flex-shrink:0}
.ad-choice .ad-product__ph{flex-basis:52px;width:52px;height:52px}
.ad-choice__text{flex:1;display:flex;flex-direction:column;min-width:0}
.ad-choice__text strong{font-size:14px;overflow-wrap:anywhere}.ad-choice__text small{color:#64748b;font-size:12px}
.ad-picker__none{margin:12px 0;text-align:center;color:#64748b}
.ad-picker__foot{display:flex;gap:10px;justify-content:space-between;padding:14px 18px;border-top:1px solid #e5ebf4}
</style>
<script>
(function () {
    var dialog = document.getElementById('ad-picker');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    var form = dialog.querySelector('[data-ad-form]');
    var search = dialog.querySelector('[data-ad-search-input]');
    var choices = Array.prototype.slice.call(dialog.querySelectorAll('[data-ad-choice]'));
    var noMatch = dialog.querySelector('[data-ad-no-match]');
    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-ad-pick]');
        if (opener) {
            form.action = opener.dataset.adAction;
            dialog.querySelector('[data-ad-revision-input]').value = opener.dataset.adRevision || 0;
            choices.forEach(function (choice) {
                var input = choice.querySelector('input');
                input.checked = false;
                // The current product of this slot can stay; other placed products are locked.
                input.disabled = input.dataset.inSlot === '1' && input.value !== (opener.dataset.adCurrent || '');
            });
            search.value = ''; filter();
            dialog.showModal();
            search.focus();
        }
        if (event.target.closest('[data-ad-close]') || event.target === dialog) dialog.close();
    });
    function filter() {
        var term = search.value.trim().toLowerCase(), shown = 0;
        choices.forEach(function (choice) { var hit = !term || choice.dataset.name.indexOf(term) !== -1; choice.hidden = !hit; if (hit) shown++; });
        if (noMatch) noMatch.hidden = shown > 0 || !choices.length;
    }
    search.addEventListener('input', filter);
})();
</script>

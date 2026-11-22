@php
    $sections = collect(app(\App\Services\HomepageSectionBuilderService::class)->productPlacementSections(theme_root_path()));
    $workspace = app(\App\Services\VendorProductWorkspaceService::class)->state($product);
    $original = $product->originalSubmission?->seller_content ?: $workspace?->seller_content;
    // Inside the vendor review card the seller price and ownership are already shown.
    $embedded = (bool) ($embedded ?? false);
@endphp
@unless($embedded)<div class="card mb-3" dir="rtl"><div class="card-header"><h3 class="fs-16 mb-0"><i class="fi fi-rr-box-open" aria-hidden="true"></i> هوية المنتج وظهوره</h3></div><div class="card-body">@endunless
<section class="spr-identity" dir="rtl" @if($embedded) aria-labelledby="spr-identity-title" @endif>
    @if($embedded)<h4 id="spr-identity-title" class="spr-subtitle"><i class="fi fi-rr-box-open" aria-hidden="true"></i> هوية المنتج وظهوره</h4>@endif
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->has('sections'))<div class="alert alert-danger">{{ $errors->first('sections') }}</div>@endif
    <dl class="spr-facts">
        <div><dt>رمز المنتج</dt><dd><bdi dir="ltr">{{ $product->public_code ?: 'يُخصص عند النشر' }}</bdi></dd></div>
        @unless($embedded)
            <div><dt>الملكية</dt><dd>{{ $product->added_by === 'seller' ? 'منتج بائع' : 'منتج الإدارة' }}</dd></div>
        @endunless
        @if($product->added_by === 'seller')
            @unless($embedded)
                <div><dt>سعر تقديم البائع</dt><dd>{{ isset($original['unit_price']) ? webCurrencyConverter($original['unit_price']) : 'غير متاح' }}@if(!$workspace || $workspace->baseline_source === 'current_data_at_rollout')<small class="text-warning d-block">سعر أصلي غير موثّق للبيانات القديمة</small>@endif</dd></div>
            @endunless
            <div><dt>الباقة النشطة</dt><dd>{{ $product->seller?->activePackageSubscription?->package_name ?: 'لا توجد' }}</dd></div>
            <div><dt>إعلان الرئيسية / البحث</dt><dd>{{ $product->activeHomepagePromotion?->status ?: 'لا يوجد' }} / {{ $product->activeSearchPromotion?->status ?: 'لا يوجد' }}</dd></div>
        @endif
    </dl>
    <form method="post" action="{{ route('admin.products.placements.save', $product->id) }}" class="spr-placements">
        @csrf
        <span class="form-label fw-semibold d-block">مواضع الصفحة الرئيسية</span>
        <div class="d-flex flex-wrap gap-2">
            @foreach($sections as $section)
                <label class="spr-chip"><input type="checkbox" name="sections[]" value="{{ $section['key'] }}" @checked(in_array((int) $product->id, $section['product_ids'], true))> {{ translate($section['label']) }}</label>
            @endforeach
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <button class="btn btn-outline-primary btn-sm" @disabled((int) $product->status !== 1 || (int) $product->request_status !== 1)><i class="fi fi-rr-check" aria-hidden="true"></i> حفظ المواضع</button>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.products.order') }}"><i class="fi fi-rr-sort-amount-down" aria-hidden="true"></i> ترتيب المنتجات داخل القسم</a>
        </div>
        @if((int) $product->status !== 1 || (int) $product->request_status !== 1)<small class="text-muted d-block mt-2">المواضع تتحفظ بعد اعتماد ونشر المنتج.</small>@endif
    </form>
</section>
@unless($embedded)</div></div>@endunless

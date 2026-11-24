@extends('layouts.admin.app')
@section('title', __('operations.homepage_sections'))
@section('content')
@include('admin-views.partials._sigma-pages-style')
@php
    $sectionArabic = ['Main_Banner' => 'البانر الرئيسي', 'Main Banner' => 'البانر الرئيسي', 'Flash_Deals' => 'عروض سريعة', 'Flash Deals' => 'عروض سريعة', 'Paid_Advertisements' => 'الإعلانات المدفوعة', 'Paid Advertisements' => 'الإعلانات المدفوعة', 'Featured_Products' => 'منتجات مميزة', 'Featured Products' => 'منتجات مميزة', 'Categories' => 'الأقسام', 'Clearance_Sale' => 'تصفية', 'Clearance Sale' => 'تصفية', 'Featured_Deals' => 'عروض مميزة', 'Featured Deals' => 'عروض مميزة', 'Main_Section_Banner' => 'بانر القسم الرئيسي', 'Main Section Banner' => 'بانر القسم الرئيسي', 'Latest_Products' => 'أحدث المنتجات', 'Latest Products' => 'أحدث المنتجات', 'Best_Selling' => 'الأكثر مبيعًا', 'Best Selling' => 'الأكثر مبيعًا', 'Top_Rated' => 'الأعلى تقييمًا', 'Top Rated' => 'الأعلى تقييمًا', 'Category_Products' => 'منتجات الأقسام', 'Category Products' => 'منتجات الأقسام', 'Deal_Of_The_Day' => 'عرض اليوم', 'Deal Of The Day' => 'عرض اليوم', 'Footer_Banners' => 'بانرات أسفل الصفحة', 'Footer Banners' => 'بانرات أسفل الصفحة', 'Brands' => 'العلامات التجارية', 'Company_Reliability' => 'ثقة الشركة', 'Company Reliability' => 'ثقة الشركة', 'Savings_Offers' => 'عروض التوفير', 'Savings Offers' => 'عروض التوفير', 'Shop_And_Save' => 'تسوّق ووفّر', 'Shop And Save' => 'تسوّق ووفّر'];
    $sectionIcons = ['latest_products' => 'fi-rr-sparkles', 'featured_products' => 'fi-rr-star', 'featured_deals' => 'fi-rr-badge-percent', 'savings_offers' => 'fi-rr-piggy-bank', 'best_selling' => 'fi-rr-flame', 'top_rated' => 'fi-rr-star', 'flash_deals' => 'fi-rr-bolt', 'clearance_sale' => 'fi-rr-tags', 'deal_of_the_day' => 'fi-rr-time-fast'];
    $sourceNames = ['automatic' => 'السيستم بيختار', 'manual' => 'أنت بتختار', 'mixed' => 'اختيارك وبعده السيستم'];
    $previewLayout = $builder->layout($theme, true);
    $sectionTitle = function ($section) use ($sectionArabic, $definitions) {
        $raw = data_get($section->settings, 'title') ?: $definitions[$section->section_key]['label'];
        return $sectionArabic[$raw] ?? (data_get($section->settings, 'title') ?: translate($definitions[$section->section_key]['label']));
    };
    $visibleCount = $sections->where('is_visible', true)->count();
@endphp
<div class="content container-fluid operations-workspace sp-page" id="homepage-sections-page" data-unsaved-message="{{ __('operations.unsaved_warning') }}" dir="rtl">
    @include('admin-views.operations._feedback')

    <div class="sp-head">
        <div>
            <h1>{{ __('operations.homepage_sections') }}</h1>
            <p>اختار المنتجات اللي تظهر في كل قسم من أقسام الصفحة الرئيسية ورتّبها. التعديلات بتتحفظ كمسودة، ومش بتظهر للعملاء غير لما تضغط «نشر».</p>
        </div>
        <form action="{{ route('admin.operations.homepage-sections.publish') }}" method="post" data-operations-form data-confirm="تنشر التعديلات على الصفحة الرئيسية دلوقتي؟ العملاء هيشوفوها فورًا.">
            @csrf
            <button type="submit" class="btn btn-primary btn-lg"><i class="fi fi-rr-rocket-lunch" aria-hidden="true"></i> {{ __('operations.publish') }}</button>
        </form>
    </div>

    <nav class="sp-surface" aria-label="أقسام الصفحة">
        <header><div><h2>ترتيب الأقسام</h2><p>{{ $visibleCount }} من {{ $sections->count() }} أقسام ظاهرة. اضغط على أي قسم عشان تروح له.</p></div></header>
        <ol class="hs-map">
            @foreach($sections as $section)
                <li>
                    <a href="#section-{{ $section->id }}">
                        <span class="hs-order">{{ $section->sort_order }}</span>
                        <i class="fi {{ $sectionIcons[$section->section_key] ?? (str_starts_with($section->section_key, 'custom_') ? 'fi-rr-layers' : 'fi-rr-apps') }}" aria-hidden="true"></i>
                        <span class="hs-name">{{ $sectionTitle($section) }}</span>
                        <span class="sp-badge {{ $section->is_visible ? 'is-ok' : '' }}">{{ $section->is_visible ? 'ظاهر' : 'مخفي' }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    </nav>

    @foreach($sections as $section)
        @php
            $key = $section->section_key;
            $layout = $previewLayout;
            data_set($layout, 'sections.'.$key.'.is_visible', true);
            $preview = $builder->resolveProducts($theme, $key, collect(), $layout, false);
            $displayProducts = $section->source_mode === 'manual' ? collect($section->product_ids ?? [])->map(fn ($id) => $assigned->get($id) ?? (object) ['id' => $id, 'name' => '#'.$id]) : $preview;
            $icon = $sectionIcons[$key] ?? (str_starts_with($key, 'custom_') ? 'fi-rr-layers' : 'fi-rr-apps');
        @endphp
        <section id="section-{{ $section->id }}" class="sp-surface operations-section" style="scroll-margin-top:100px">
            <header>
                <div class="d-flex align-items-center gap-3">
                    <span class="hs-icon" aria-hidden="true"><i class="fi {{ $icon }}"></i></span>
                    <div>
                        <h2>{{ $sectionTitle($section) }}</h2>
                        <div class="d-flex flex-wrap gap-2 mt-1">
                            <span class="sp-badge {{ $section->is_visible ? 'is-ok' : '' }}"><i class="fi {{ $section->is_visible ? 'fi-rr-eye' : 'fi-rr-eye-crossed' }}" aria-hidden="true"></i>{{ $section->is_visible ? 'ظاهر للعملاء' : 'مخفي' }}</span>
                            <span class="sp-badge is-info">{{ $sourceNames[$section->source_mode] ?? $section->source_mode }}</span>
                            <span class="sp-badge">{{ $displayProducts->count() }} منتج</span>
                            <span class="sp-badge">الترتيب {{ $section->sort_order }}</span>
                        </div>
                    </div>
                </div>
            </header>
            <form class="sp-body" method="post" action="{{ route('admin.operations.homepage-sections.save') }}" data-operations-form>
                @csrf
                <input type="hidden" name="key" value="{{ $key }}">
                <details class="hs-settings">
                    <summary><i class="fi fi-rr-settings-sliders" aria-hidden="true"></i> إعدادات القسم</summary>
                    <div class="sp-fields mt-3">
                        <label class="sp-field">اسم القسم<input class="form-control" name="title" value="{{ data_get($section->settings, 'title') ?: translate($definitions[$key]['label']) }}" required maxlength="180"></label>
                        <label class="sp-field">ترتيبه في الصفحة <small>الرقم الأصغر يظهر الأول</small><input class="form-control" type="number" name="sort_order" value="{{ $section->sort_order }}" min="1" max="10000" required></label>
                        <label class="sp-field">الظهور<select class="form-select" name="is_visible"><option value="1" @selected($section->is_visible)>ظاهر للعملاء</option><option value="0" @selected(!$section->is_visible)>مخفي</option></select></label>
                        <label class="sp-field">مين يختار المنتجات<select class="form-select" name="source_mode">@foreach(str_starts_with($key, 'custom_') ? ['manual'] : ['automatic','manual','mixed'] as $mode)<option value="{{ $mode }}" @selected($section->source_mode === $mode)>{{ $sourceNames[$mode] }}</option>@endforeach</select></label>
                    </div>
                </details>

                <h3 class="visually-hidden" data-assigned-heading>{{ __('operations.assigned') }}</h3>
                @if($section->source_mode !== 'manual')
                    <p class="sp-hint mt-3"><i class="fi fi-rr-info" aria-hidden="true"></i> دي المنتجات اللي السيستم بيعرضها دلوقتي. لو ضفت أو شلت أو رتّبت منتج، القسم هيتحول لاختيارك أنت لما تحفظ.</p>
                    <div data-original-products>@foreach($section->product_ids ?? [] as $id)<input type="hidden" name="product_ids[]" value="{{ $id }}">@endforeach</div>
                @endif
                <div class="operations-shelf">
                    <ul class="operations-assigned operations-product-grid" data-assigned-list>
                        @foreach($displayProducts as $product)
                            @include('admin-views.operations._assigned-row', ['productId' => $product->id, 'productLabel' => $product->name, 'productVendor' => data_get($product, 'seller.shop.name', '').' #'.($product->user_id ?? ''), 'productImage' => isset($product->thumbnail_full_url) ? getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') : asset('assets/back-end/img/placeholder/user.png'), 'productInputDisabled' => $section->source_mode !== 'manual'])
                        @endforeach
                    </ul>
                    <button type="button" class="operations-add-tile" data-open-product-picker data-section="section-{{ $section->id }}"><i class="fi fi-rr-plus" aria-hidden="true"></i><strong>{{ __('operations.add_product') }}</strong><span>من منتجات التجار</span></button>
                </div>
                <div class="sp-actions">
                    <button class="btn btn-primary" type="submit">حفظ المسودة</button>
                    <span class="sp-badge is-warn" data-dirty-state hidden>فيه تعديلات مش محفوظة</span>
                </div>
            </form>
        </section>
    @endforeach

    <details class="sp-surface sp-disclose">
        <summary><span>{{ __('operations.create_section') }}<small>قسم جديد باسم من اختيارك. بيبدأ مخفي لحد ما تضيف له منتجات وتظهره.</small></span></summary>
        <form class="sp-body" method="post" action="{{ route('admin.operations.homepage-sections.save') }}" data-operations-form>
            @csrf
            <input type="hidden" name="is_visible" value="0"><input type="hidden" name="source_mode" value="manual">
            <div class="sp-fields">
                <label class="sp-field">اسم القسم<input name="title" class="form-control" maxlength="180" required></label>
                <label class="sp-field">ترتيبه في الصفحة<input name="sort_order" type="number" class="form-control" min="1" max="10000" value="100" required></label>
            </div>
            <div class="sp-actions"><button type="submit" class="btn btn-primary">{{ __('operations.create_section') }}</button></div>
        </form>
    </details>

    <dialog class="operations-product-picker" data-product-picker data-limit-message="{{ __('operations.section_limit') }}" aria-labelledby="product-picker-title">
        <div class="operations-picker-heading"><div><h2 id="product-picker-title" class="h4 mb-1">{{ __('operations.add_product') }}</h2><p class="mb-0 operations-muted" data-picker-section></p></div><button type="button" class="btn btn-outline-secondary" data-close-product-picker aria-label="{{ __('operations.close') }}"><i class="fi fi-rr-cross-small" aria-hidden="true"></i></button></div>
        <p class="operations-muted">{{ __('operations.picker_hint') }}</p>
        <form method="get" class="operations-filters" data-editorial-search action="{{ route('admin.operations.homepage-sections.index') }}"><label>{{ __('operations.search') }}<input name="q" value="{{ request('q') }}" maxlength="100" class="form-control"></label><label>{{ __('operations.vendor_id') }}<input name="vendor" type="number" min="1" value="{{ request('vendor') }}" class="form-control"></label><label>{{ __('operations.category') }}<select name="category" class="form-control"><option value="">{{ __('operations.all') }}</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>@endforeach</select></label><button class="btn btn-outline-primary">{{ __('operations.filter') }}</button></form>
        <p role="status" aria-live="polite" data-editorial-state data-loading="{{ __('operations.loading_products') }}" data-error="{{ __('operations.search_failed') }}"></p>
        <div data-editorial-catalog>@include('admin-views.operations._eligible-products')</div>
        <footer class="operations-picker-footer"><span role="status" aria-live="polite" data-picker-count></span><button type="button" class="btn btn-primary" data-close-product-picker>{{ __('operations.done') }}</button></footer>
    </dialog>
    <template data-assigned-template>@include('admin-views.operations._assigned-row')</template>

    <style>
        #homepage-sections-page .hs-map { list-style: none; margin: 0; padding: 8px; display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 6px; }
        #homepage-sections-page .hs-map a { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 12px; color: var(--sp-ink); text-decoration: none; }
        #homepage-sections-page .hs-map a:hover { background: var(--sp-soft); }
        #homepage-sections-page .hs-map a:focus-visible { outline: 2px solid var(--sp-primary); outline-offset: 1px; }
        #homepage-sections-page .hs-map i { color: var(--sp-primary); font-size: 16px; line-height: 1; }
        #homepage-sections-page .hs-name { flex: 1; font-weight: 700; font-size: 14px; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #homepage-sections-page .hs-order { width: 26px; height: 26px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; background: var(--sp-soft); font-size: 12px; font-weight: 800; color: var(--sp-muted); flex: 0 0 26px; }
        #homepage-sections-page .hs-icon { width: 44px; height: 44px; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; background: var(--sp-soft); color: var(--sp-primary); font-size: 20px; flex: 0 0 44px; }
        #homepage-sections-page .hs-icon i { line-height: 1; }
        #homepage-sections-page .hs-settings > summary { list-style: none; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px; border-radius: 10px; background: var(--sp-soft); color: var(--sp-primary); font-weight: 700; font-size: 13px; }
        #homepage-sections-page .hs-settings > summary::-webkit-details-marker { display: none; }
        #homepage-sections-page .hs-settings > summary:focus-visible { outline: 2px solid var(--sp-primary); outline-offset: 2px; }
        #homepage-sections-page .operations-shelf { margin-block: 16px 4px; }
        #homepage-sections-page .operations-product-grid li, #homepage-sections-page .operations-add-tile { border-radius: 14px; border-color: var(--sp-line); background: var(--sp-surface); }
        #homepage-sections-page .operations-add-tile { border-style: dashed; color: var(--sp-primary); }
        #homepage-sections-page .operations-add-tile:hover { background: var(--sp-soft); }
        #homepage-sections-page .operations-assigned-image { border-radius: 10px; background: var(--sp-soft); }
        #homepage-sections-page .sp-hint .fi { vertical-align: -2px; }
    </style>
</div>
@endsection

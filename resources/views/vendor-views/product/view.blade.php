@extends('layouts.vendor.app')

@section('title', translate('product_Preview'))

@section('content')
    @include('vendor-views.product.partials._delete-image-form')
    @php($workspaceService = app(\App\Services\VendorProductWorkspaceService::class))
    @php($privateWorkspace = $workspaceService->state($product))
    @php($advertisingInactive = $privateWorkspace ? !$workspaceService->vendorDisplayActive($privateWorkspace) : !app(\App\Services\VendorAdvertisingAccessService::class)->visible($product))
    @php($shownActive = $privateWorkspace ? $workspaceService->vendorDisplayActive($privateWorkspace) : ((int) $product->request_status === 1 && (int) $product->status === 1))
    @php($inSlot = $privateWorkspace ? $workspaceService->inAdvertisingSlot($privateWorkspace) : true)
    @php($viewTotals = app(\App\Services\ProductViewCountService::class)->totals((int) $product->id))
    @php($arabic = $product->translations->where('locale', 'ar')->pluck('value', 'key'))
    @php($productName = $arabic['name'] ?? $product['name'])
    @php($productDescription = $arabic['description'] ?? $product['details'])
    @php($imageSources = ($product->product_type === 'physical' && !empty($product->color_image) && count($product->color_images_full_url) > 0) ? $product->color_images_full_url : $product->images_full_url)
    @php($images = collect($imageSources)->map(fn ($photo) => getStorageImages(path: isset($photo['image_name']) ? $photo['image_name'] : $photo, type: 'backend-product'))->values())
    @php($money = fn ($amount) => setCurrencySymbol(amount: usdToDefaultCurrency(amount: (float) $amount), currencyCode: getCurrencyCode()))
    @php($variations = !empty($product['variation']) ? (json_decode($product['variation']) ?: []) : [])

    {{-- Styles live inside the content: in-panel navigation swaps the content only, not <head> styles. --}}
    <style>
        .vp-page{--vp-border:var(--bs-border-color,#e3eaf4);--vp-muted:var(--bs-secondary-color,#5b6b80)}
        .vp-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:16px}
        .vp-title{font-size:22px;font-weight:800;margin:0 0 6px;overflow-wrap:anywhere}
        .vp-meta{display:flex;flex-wrap:wrap;align-items:center;gap:8px;font-size:13px;color:var(--vp-muted)}
        .vp-ref{font-weight:700;color:#1e3a8a;background:rgba(37,99,235,.1);padding:2px 10px;border-radius:50px;direction:ltr;unicode-bidi:isolate}
        .vp-tag{display:inline-flex;align-items:center;gap:5px;padding:2px 10px;border-radius:50px;font-size:12px;font-weight:700;background:rgba(100,116,139,.12)}
        .vp-tag.is-good{background:rgba(22,163,74,.12);color:#15803d}.vp-tag.is-bad{background:rgba(220,38,38,.12);color:#b91c1c}
        .vp-warn{display:inline-grid;place-items:center;width:24px;height:24px;border-radius:50%;background:rgba(234,179,8,.18);color:#a16207;font-size:12px;font-weight:800;text-decoration:none;cursor:help}
        .vp-warn:hover{background:rgba(234,179,8,.3);color:#854d0e}
        .vp-views{display:inline-flex;align-items:center;gap:6px;padding:2px 10px;border-radius:50px;background:rgba(37,99,235,.08);color:#1e40af;font-weight:700}
        .vp-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
        .vp-actions .btn{display:inline-flex;align-items:center;gap:6px;height:40px;border-radius:10px;font-weight:700}
        .vp-icon-btn{width:40px;justify-content:center;padding:0}
        .vp-grid{display:grid;grid-template-columns:minmax(0,320px) minmax(0,1fr);gap:16px}
        @media (max-width:991px){.vp-grid{grid-template-columns:minmax(0,1fr)}}
        .vp-card{background:var(--bs-body-bg,#fff);border:1px solid var(--vp-border);border-radius:16px;padding:16px}
        .vp-card h3{font-size:15px;font-weight:800;margin:0 0 12px}
        .vp-main-img{width:100%;aspect-ratio:1;object-fit:contain;border-radius:12px;border:1px solid var(--vp-border);background:#fff}
        .vp-thumbs{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
        .vp-thumbs button{padding:0;border:2px solid transparent;border-radius:8px;background:none;line-height:0}
        .vp-thumbs button.is-on{border-color:#2563eb}
        .vp-thumbs img{width:52px;height:52px;object-fit:cover;border-radius:6px}
        .vp-img-actions{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}
        .vp-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:16px}
        .vp-stat{border:1px solid var(--vp-border);border-radius:14px;padding:12px 14px;background:var(--bs-body-bg,#fff)}
        .vp-stat span{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--vp-muted)}
        .vp-stat strong{display:block;font-size:20px;font-weight:800;margin-top:4px}
        .vp-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px 16px;margin:0}
        .vp-facts div{display:flex;flex-direction:column;gap:2px}
        .vp-facts dt{font-size:12px;font-weight:400;color:var(--vp-muted)}
        .vp-facts dd{margin:0;font-weight:700;overflow-wrap:anywhere}
        .vp-desc{max-height:220px;overflow:hidden;position:relative}
        .vp-desc.is-open{max-height:none}
        .vp-desc:not(.is-open)::after{content:"";position:absolute;inset:auto 0 0;height:60px;background:linear-gradient(transparent,var(--bs-body-bg,#fff))}
        .vp-more{border:0;background:none;color:#2563eb;font-weight:700;padding:6px 0 0}
        .vp-tags{display:flex;flex-wrap:wrap;gap:6px}
        .vp-section{margin-top:16px}
        .vp-table th{font-size:12px;color:var(--vp-muted);font-weight:700}
    </style>

    <div class="content container-fluid text-start vp-page" dir="rtl">
        {{-- Header: name, reference, status, views and the actions. --}}
        <div class="vp-head">
            <div>
                <h1 class="vp-title">{{ $productName }}</h1>
                <div class="vp-meta">
                    @if($privateWorkspace)<span class="vp-ref" title="رقم الإعلان">AD-{{ $privateWorkspace->private_reference }}</span>@endif
                    <span class="vp-tag {{ $shownActive ? 'is-good' : 'is-bad' }}">{{ $shownActive ? 'نشط' : 'موقوف' }}</span>
                    @unless($inSlot)
                        <a class="vp-warn" href="{{ route('vendor.products.list', ['type' => 'all', 'section' => 'slots']) }}"
                           title="المنتج خارج المساحة الإعلانية: طلباته مش هتوصلك إلا بعد وضعه في مساحة. اضغط لإدارة المساحات."
                           aria-label="المنتج خارج المساحة الإعلانية، إدارة المساحات">!</a>
                    @endunless
                    <span class="vp-views" title="عدد المشاهدات"><i class="fi fi-rr-eye" aria-hidden="true"></i> {{ number_format($viewTotals['total']) }} <span class="visually-hidden">مشاهدة</span></span>
                    <span>أُضيف {{ date('Y-m-d', strtotime($product['created_at'])) }}</span>
                </div>
                @unless(config('vendor_product_workspace.enabled'))
                    @php($sellerReviewReason = $product->seller_review_reason ?: $product->denied_note)
                    @if((int) $product->request_status === 2 && $sellerReviewReason)
                        <div class="alert alert-soft-danger py-2 px-3 mt-2 mb-0 fs-12">{{ translate('seller_product_review_reason') }}: {{ $sellerReviewReason }}</div>
                    @endif
                @endunless
                @if($privateWorkspace && !$shownActive)<p class="small text-muted mb-0 mt-2">أوقفت هذا الإعلان، ولن يظهر للعملاء حتى تعيد تفعيله.</p>@endif
            </div>
            <div class="vp-actions">
                <a href="{{ route('vendor.products.update', [$product['id']]) }}" class="btn btn--primary"><i class="fi fi-sr-pencil" aria-hidden="true"></i> تعديل</a>
                @if(config('vendor_advertising.creation_slots_enabled') && (int) $product['status'] !== 1 && !$privateWorkspace?->legacy_exempt)
                    <a class="btn btn-outline-primary" href="{{ route('vendor.packages.slots') }}"><i class="fi fi-rr-apps" aria-hidden="true"></i> إدارة النشر والمساحات</a>
                @else
                    <form action="{{ route('vendor.products.status-update') }}" method="post" data-from="product-status" id="product-status{{ $product['id'] }}-form" class="admin-product-status-form">
                        @csrf
                        <input type="hidden" name="id" value="{{ $product['id'] }}">
                        <label class="form-control mb-0 d-flex gap-2 align-items-center w-max-content h-40">
                            <span class="fw-semibold">الظهور</span>
                            <label class="switcher">
                                <input type="checkbox" class="switcher_input toggle-switch-message" name="status" id="product-status{{ $product['id'] }}" value="1" {{ $product['status'] == 1 ? 'checked' : '' }}
                                       data-modal-id="toggle-status-modal" data-toggle-id="product-status{{ $product['id'] }}"
                                       data-on-image="product-status-on.png" data-off-image="product-status-off.png"
                                       data-on-title="{{ translate('Want_to_Turn_ON').' '.str_replace("'", '`', $product['name']).' '.translate('status') }}"
                                       data-off-title="{{ translate('Want_to_Turn_OFF').' '.str_replace("'", '`', $product['name']).' '.translate('status') }}"
                                       data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                                       data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>">
                                <span class="switcher_control"></span>
                            </label>
                        </label>
                    </form>
                @endif
                @if($productActive && $isActive)
                    <a class="btn btn-outline-secondary vp-icon-btn" href="{{ route('product', $product['slug']) }}" target="_blank" rel="noopener" title="عرض في الموقع" aria-label="عرض في الموقع"><i class="fi fi-rr-globe" aria-hidden="true"></i></a>
                @endif
                <button type="button" class="btn btn-outline-danger vp-icon-btn delete-data" title="حذف المنتج" aria-label="حذف المنتج" data-id="product-{{ $product['id'] }}"><i class="fi fi-rr-trash" aria-hidden="true"></i></button>
                <form action="{{ route('vendor.products.delete', [$product['id']]) }}" method="post" id="product-{{ $product['id'] }}">@csrf @method('delete')</form>
            </div>
        </div>

        {{-- Numbers at a glance. --}}
        <div class="vp-stats">
            <div class="vp-stat"><span><i class="fi fi-rr-eye" aria-hidden="true"></i> المشاهدات</span><strong>{{ number_format($viewTotals['total']) }}</strong></div>
            <div class="vp-stat"><span><i class="fi fi-rr-shopping-cart" aria-hidden="true"></i> الكمية المباعة</span><strong>{{ number_format((int) $product['total_qty_sold']) }}</strong></div>
            <div class="vp-stat"><span><i class="fi fi-rr-money" aria-hidden="true"></i> إجمالي المبيعات</span><strong>{{ $money($product['priceSum'] - $product['discountSum']) }}</strong></div>
            @if($product->product_type === 'physical')
                <div class="vp-stat"><span><i class="fi fi-rr-box" aria-hidden="true"></i> المخزون الحالي</span><strong class="{{ $product->current_stock <= 0 ? 'text-danger' : '' }}">{{ number_format((int) $product->current_stock) }}</strong></div>
            @endif
        </div>

        <div class="vp-grid">
            {{-- Images. --}}
            <div class="vp-card">
                @if($images->isNotEmpty())
                    <a href="{{ $images[0] }}" data-lightbox="product-images" data-vp-main-link>
                        <img class="vp-main-img {{ $advertisingInactive ? 'vendor-ad-inactive-image' : '' }}" src="{{ $images[0] }}" alt="{{ $productName }}" data-vp-main>
                    </a>
                    @if($images->count() > 1)
                        <div class="vp-thumbs" role="list">
                            @foreach($images as $index => $image)
                                <button type="button" class="{{ $index === 0 ? 'is-on' : '' }}" data-vp-thumb="{{ $image }}" aria-label="صورة {{ $index + 1 }}" role="listitem"><img src="{{ $image }}" alt="" loading="lazy"></button>
                            @endforeach
                        </div>
                    @endif
                @else
                    <img class="vp-main-img" src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="{{ $productName }}">
                @endif
                <div class="vp-img-actions">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-toggle="offcanvas" data-target="#offcanvasEditImages"><i class="fi fi-rr-pencil" aria-hidden="true"></i> تعديل الصور</button>
                </div>
            </div>

            <div>
                {{-- Details. --}}
                <section class="vp-card" aria-labelledby="vp-details">
                    <h3 id="vp-details">بيانات المنتج</h3>
                    <dl class="vp-facts">
                        <div><dt>التصنيف</dt><dd>{{ $product->category?->default_name ?? '—' }}</dd></div>
                        @if($product->product_type === 'physical' && $product->brand)<div><dt>الماركة</dt><dd>{{ $product->brand->default_name }}</dd></div>@endif
                        <div><dt>سعر البيع</dt><dd>{{ $money($product->unit_price) }}</dd></div>
                        @if($product->discount > 0)<div><dt>الخصم</dt><dd>{{ $product->discount_type === 'percent' ? $product->discount.'%' : $money($product->discount) }}</dd></div>@endif
                        @if($product->product_type === 'physical')
                            <div><dt>تكلفة الشحن</dt><dd>{{ $money($product->shipping_cost) }}@if($product->multiply_qty == 1) <small class="text-muted">(يتضاعف مع الكمية)</small>@endif</dd></div>
                            <div><dt>وحدة البيع</dt><dd>{{ translate('seller_product_sale_unit_'.($product->sale_unit_type === 'box' ? 'package' : ($product->sale_unit_type ?: 'piece'))) }}@if(in_array($product->sale_unit_type, ['package', 'box'], true)) · {{ $product->pieces_per_unit }} {{ translate('seller_product_pieces_per_unit') }}@endif</dd></div>
                            @if($product->length || $product->width || $product->height)<div><dt>الأبعاد</dt><dd>{{ $product->length ?: '—' }} × {{ $product->width ?: '—' }} × {{ $product->height ?: '—' }}</dd></div>@endif
                            @if($product->weight)<div><dt>الوزن</dt><dd>{{ $product->weight }}</dd></div>@endif
                        @endif
                        @if($productWiseTax)
                            @foreach($product?->taxVats ?? [] as $taxVat)<div><dt>{{ $taxVat->tax->name }}</dt><dd>{{ $taxVat->tax->tax_rate }}%</dd></div>@endforeach
                        @endif
                    </dl>
                    @if(count($product->tags) > 0)
                        <div class="vp-section"><span class="small text-muted d-block mb-1">الوسوم</span><div class="vp-tags">@foreach($product->tags as $tag)<span class="vp-tag">{{ $tag->tag }}</span>@endforeach</div></div>
                    @endif
                </section>

                {{-- Description (Arabic). --}}
                @if(trim(strip_tags((string) $productDescription)) !== '')
                    <section class="vp-card vp-section" aria-labelledby="vp-desc-title">
                        <h3 id="vp-desc-title">وصف المنتج</h3>
                        <div class="vp-desc rich-editor-html-content" data-vp-desc>{!! $productDescription !!}</div>
                        <button type="button" class="vp-more" data-vp-more hidden>عرض المزيد</button>
                    </section>
                @endif
            </div>
        </div>

        {{-- Variations. --}}
        @if(count($variations) > 0)
            <section class="vp-card vp-section" aria-labelledby="vp-var-title">
                <h3 id="vp-var-title">الأنواع والمخزون</h3>
                <div class="table-responsive"><table class="table table-borderless align-middle mb-0 vp-table">
                    <thead><tr><th>النوع</th><th>السعر</th><th>المخزون</th></tr></thead>
                    <tbody>@foreach($variations as $variation)<tr><td>{{ $variation->type ?? $variation->sku }}</td><td>{{ $money($variation->price) }}</td><td class="{{ (int) $variation->qty <= 0 ? 'text-danger fw-bold' : '' }}">{{ $variation->qty }}</td></tr>@endforeach</tbody>
                </table></div>
            </section>
        @endif

        @if(!empty($product->digitalVariation) && count($product->digitalVariation) > 0)
            <section class="vp-card vp-section" aria-labelledby="vp-digital-title">
                <h3 id="vp-digital-title">أنواع المنتج الرقمي</h3>
                <div class="table-responsive"><table class="table table-borderless align-middle mb-0 vp-table">
                    <thead><tr><th>النوع</th><th>السعر</th>@if($product->digital_product_type == 'ready_product')<th></th>@endif</tr></thead>
                    <tbody>
                    @foreach($product->digitalVariation as $variation)
                        <tr>
                            <td>{{ $variation->variant_key }}</td>
                            <td>{{ $money($variation->price) }}</td>
                            @if($product->digital_product_type == 'ready_product')
                                <td>@if(!is_null($variation->file_full_url['path']))<a class="btn btn-sm btn-outline-primary" href="{{ $variation->file_full_url['path'] }}" download><i class="fi fi-rr-download" aria-hidden="true"></i> {{ translate('download') }}</a>@else<span class="text-muted small">{{ translate('File_not_found') }}</span>@endif</td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </section>
        @endif
    </div>

    @include('vendor-views.product.partials.offcanvas._edit-images-offcanvas', ['product' => $product])
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/spartan-multi-image-picker/spartan-multi-image-picker-min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/multiple-image-upload.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/single-image-upload.js') }}"></script>
    <script>
        (function () {
            var page = document.querySelector('.vp-page');
            if (!page) return;
            var main = page.querySelector('[data-vp-main]'), link = page.querySelector('[data-vp-main-link]');
            page.querySelectorAll('[data-vp-thumb]').forEach(function (thumb) {
                thumb.addEventListener('click', function () {
                    main.src = thumb.getAttribute('data-vp-thumb'); if (link) link.href = main.src;
                    page.querySelectorAll('[data-vp-thumb]').forEach(function (other) { other.classList.toggle('is-on', other === thumb); });
                });
            });
            var desc = page.querySelector('[data-vp-desc]'), more = page.querySelector('[data-vp-more]');
            if (desc && more && desc.scrollHeight > desc.clientHeight + 4) {
                more.hidden = false;
                more.addEventListener('click', function () {
                    var open = desc.classList.toggle('is-open');
                    more.textContent = open ? 'عرض أقل' : 'عرض المزيد';
                });
            } else if (desc) { desc.classList.add('is-open'); }
        })();
    </script>
@endpush

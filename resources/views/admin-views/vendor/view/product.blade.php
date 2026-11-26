@extends('layouts.admin.app')

@section('title', ($seller?->shop?->name ?: 'التاجر').' · المنتجات')

@section('content')
<?php
    $review = ['0' => ['مستني المراجعة', 'warn'], '1' => ['مقبول', 'good'], '2' => ['مرفوض', 'bad']];
    $currentReview = (string) request('review_status');
?>
<div class="content container-fluid vendor-profile-page" dir="rtl">
    @include('admin-views.vendor.profile._page-head', ['seller' => $seller, 'vendorTabActive' => 'product'])

    <section class="directory-panel" aria-label="منتجات التاجر">
        <div class="directory-toolbar">
            <div class="directory-table-heading"><h2>المنتجات</h2><span>{{ number_format($products->total()) }}</span></div>
            <form method="get" action="{{ url()->current() }}" class="vp-search" role="search">
                <select class="form-select" name="review_status" aria-label="حالة المراجعة" onchange="this.form.requestSubmit()">
                    <option value="">كل المنتجات</option>
                    @foreach($review as $value => [$label])<option value="{{ $value }}" @selected($currentReview === (string) $value)>{{ $label }}</option>@endforeach
                </select>
                <input class="form-control" type="search" name="searchValue" value="{{ request('searchValue') }}" placeholder="اسم المنتج أو الكود" aria-label="بحث في منتجات التاجر">
                <button class="directory-button is-primary" type="submit"><i class="fi fi-rr-search" aria-hidden="true"></i>بحث</button>
            </form>
        </div>
        <div class="directory-scroll" tabindex="0" role="region" aria-label="جدول المنتجات">
            <table class="directory-table">
                <thead><tr>
                    <th scope="col">#</th><th scope="col">المنتج</th><th scope="col">السعر</th><th scope="col">المخزون</th>
                    @if($productWiseTax)<th scope="col">الضريبة</th>@endif
                    <th scope="col" title="يظهر في قسم المنتجات المميزة على الصفحة الرئيسية">مميز في الرئيسية</th>
                    <th scope="col">يظهر للعملاء</th><th scope="col">الإجراءات</th>
                </tr></thead>
                <tbody>
                @forelse($products as $product)
                    <?php
                        [$reviewLabel, $reviewTone] = $review[(string) $product->request_status] ?? ['—', 'info'];
                        $viewUrl = route('admin.products.view', ['addedBy' => 'vendor', 'id' => $product->id]);
                        $physical = $product->product_type === 'physical';
                        $name = str_replace("'", '`', (string) $product->name);
                    ?>
                    <tr>
                        <td class="directory-row-number">{{ $products->firstItem() + $loop->index }}</td>
                        <td>
                            <div class="vp-product">
                                <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-basic') }}" alt="" width="48" height="48" loading="lazy">
                                <div>
                                    <a href="{{ $viewUrl }}" title="{{ $product->name }}">{{ \Illuminate\Support\Str::limit($product->name, 40) }}</a>
                                    <div class="d-flex flex-wrap gap-2 align-items-center mt-1">
                                        @if($product->public_code)<bdi class="vp-muted">{{ $product->public_code }}</bdi>@endif
                                        <span class="vp-chip is-{{ $reviewTone }}">{{ $reviewLabel }}</span>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td><span class="vp-amount">{{ webCurrencyConverter(amount: (float) $product->unit_price) }}</span></td>
                        <td>
                            @if($physical)
                                <span class="vp-amount">{{ (int) $product->current_stock }}</span>
                                @if($product->current_stock <= 0)<span class="vp-chip is-bad ms-1">نفد</span>
                                @elseif($product->current_stock <= 20)<span class="vp-chip is-warn ms-1">قليل</span>@endif
                            @else<span class="vp-muted">—</span>@endif
                        </td>
                        @if($productWiseTax)
                            <td>@forelse($product?->taxVats ?? [] as $taxVat)<div class="vp-muted">{{ $taxVat?->tax?->name }} ({{ $taxVat?->tax?->tax_rate }}%)</div>@empty<span class="vp-muted">—</span>@endforelse</td>
                        @endif
                        <td>
                            <input type="checkbox" class="product-status-checkbox form-check-input checkbox--input checkbox--input_lg"
                                   data-id="{{ $product->id }}" data-action="{{ route('admin.products.featured-status') }}"
                                   aria-label="إظهار {{ $product->name }} كمنتج مميز"
                                   @checked($product->featured == 1) @disabled((int) $product->request_status !== 1)
                                   @if((int) $product->request_status !== 1) title="المنتج لازم يتقبل الأول" @endif>
                        </td>
                        <td>
                            <form action="{{ route('admin.products.status-update') }}" method="post" id="product-status{{ $product->id }}-form" class="status-update-form reload-true">
                                @csrf
                                <input type="hidden" name="id" value="{{ $product->id }}">
                                <label class="switcher" for="product-status{{ $product->id }}">
                                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="product-status{{ $product->id }}"
                                           @checked($product->status == 1)
                                           data-modal-type="input-change-form" data-modal-form="#product-status{{ $product->id }}-form"
                                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-on.png') }}"
                                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-off.png') }}"
                                           data-on-title="إظهار {{ $name }} للعملاء؟" data-off-title="إخفاء {{ $name }} عن العملاء؟"
                                           data-on-message="<p>المنتج هيظهر في الموقع والتطبيق.</p>" data-off-message="<p>المنتج هيختفي من الموقع والتطبيق.</p>"
                                           data-on-button-text="إظهار" data-off-button-text="إخفاء">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                        </td>
                        <td>
                            <div class="directory-actions">
                                <a class="directory-button directory-icon-action" href="{{ $viewUrl }}" title="عرض" aria-label="عرض {{ $product->name }}"><i class="fi fi-rr-eye" aria-hidden="true"></i></a>
                                <a class="directory-button directory-icon-action" href="{{ route('admin.products.update', [$product->id]) }}" title="تعديل" aria-label="تعديل {{ $product->name }}"><i class="fi fi-rr-pencil" aria-hidden="true"></i></a>
                                <a class="directory-button directory-icon-action is-danger delete-data" href="javascript:" data-id="product-{{ $product->id }}" title="حذف" aria-label="حذف {{ $product->name }}"><i class="fi fi-rr-trash" aria-hidden="true"></i></a>
                            </div>
                            <form action="{{ route('admin.products.delete', [$product->id]) }}" method="post" id="product-{{ $product->id }}">@csrf @method('delete')</form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $productWiseTax ? 8 : 7 }}"><div class="directory-empty"><i class="fi fi-rr-box-open" aria-hidden="true"></i><strong>مفيش منتجات هنا</strong><span>غيّر الفلتر أو البحث.</span></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="directory-pagination"><div class="directory-page-size"><span>{{ $products->firstItem() ?? 0 }}–{{ $products->lastItem() ?? 0 }} / {{ number_format($products->total()) }}</span></div>{{ $products->links() }}</div>
    </section>
</div>
@endsection

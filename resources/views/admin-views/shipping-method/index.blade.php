@extends('layouts.admin.app')

@section('title', 'طريقة الشحن')

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                {{ 'إعداد الشحن' }}
            </h2>
        </div>
        @include('admin-views.business-settings.business-setup-inline-menu')

        {{-- Egypt pricing is the primary workspace and stays visible first. --}}
        @include('admin-views.shipping-method._egypt-zone-rates')

        <form action="{{ route('admin.business-settings.shipping-method.update-shipping-responsibility') }}"
              method="post">
            @csrf
            @php($shippingMethod = getWebConfig('shipping_method'))
            <div class="card mb-3">
                <div class="card-body">
                    <button class="btn btn-link text-dark text-decoration-none p-0 w-100 d-flex justify-content-between align-items-center text-start" type="button" data-bs-toggle="collapse" data-bs-target="#shipping-responsibility-settings" aria-expanded="false">
                        <span><h3 class="text-capitalize mb-1">{{ 'مين المسؤول عن الشحن' }}</h3><small class="text-muted">اضغط لإظهار أو إخفاء الإعدادات</small></span><i class="fi fi-sr-angle-down"></i>
                    </button>
                    <div class="collapse mt-4" id="shipping-responsibility-settings">
                    <div class="p-12 p-sm-20 bg-section rounded">
                        <div class="form-group mb-20">
                            <div class="bg-white p-3 rounded">
                                <div class="row g-4">
                                    <div class="col-xl-6 col-md-6">
                                        <div class="form-check d-flex gap-3">
                                            <input type="hidden" name="id" value="{{ isset($shippingMethod->id) ? $shippingMethod->id : null }}">
                                            <input
                                                class="form-check-input radio--input radio--input_lg custom-modal-plugin"
                                                type="radio" value="inhouse_shipping" name="shipping_method"
                                                id="inhouse-shipping"
                                                {{ $shippingMethod == 'inhouse_shipping' ? 'checked' : '' }}
                                                data-modal-type="input-change"
                                                data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/inhouse-shipping.png') }}"
                                                data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/inhouse-shipping.png') }}"
                                                data-on-title="{{ 'خلي الإدارة هي اللي تشحن؟' . '?' }}"
                                                data-off-title="{{ 'خلي الإدارة هي اللي تشحن؟' . '?' }}"
                                                data-on-message="<p>{{ 'الإدارة هي اللي بتشحن' . '.' }}</p>"
                                                data-off-message="<p>{{ 'الإدارة هي اللي بتشحن' . '.' }}</p>">
                                            <div class="flex-grow-1">
                                                <label for="inhouse-shipping"
                                                       class="form-label text-dark fw-semibold mb-1 text-capitalize">
                                                    {{ 'الإدارة بتشحن' }}
                                                </label>
                                                <p class="fs-12 mb-3">
                                                    {{ 'الإدارة هي اللي بتشحن.' }}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-xl-6 col-md-6">
                                        <div class="form-check d-flex gap-3">
                                            <input
                                                class="form-check-input radio--input radio--input_lg custom-modal-plugin"
                                                type="radio" value="sellerwise_shipping" name="shipping_method"
                                                id="seller-wise-shipping"
                                                {{ $shippingMethod == 'sellerwise_shipping' ? 'checked' : '' }}
                                                data-modal-type="input-change"
                                                data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/vendor-wise-shipping.png') }}"
                                                data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/vendor-wise-shipping.png') }}"
                                                data-on-title="{{ 'خلي كل تاجر يشحن بنفسه؟' . '?' }}"
                                                data-off-title="{{ 'خلي كل تاجر يشحن بنفسه؟' . '?' }}"
                                                data-on-message="<p>{{ 'كل تاجر بيشحن طلباته بنفسه' . '.' }}</p>"
                                                data-off-message="<p>{{ 'كل تاجر بيشحن طلباته بنفسه' . '.' }}</p>">
                                            <div class="flex-grow-1">
                                                <label for="seller-wise-shipping"
                                                       class="form-label text-dark fw-semibold mb-1 text-capitalize">
                                                    {{ 'كل تاجر بيشحن' }}
                                                </label>
                                                <p class="fs-12 mb-3">
                                                    {{ 'كل تاجر بيشحن طلباته بنفسه.' }}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end flex-wrap gap-3">
                            <button type="reset" class="btn btn-secondary px-4 w-120">
                                {{ 'مسح' }}
                            </button>
                            <button type="submit" class="btn btn-primary px-4 w-120">
                                {{ 'حفظ' }}
                            </button>
                        </div>
                    </div>
                    </div>
                </div>
            </div>
        </form>

        <div class="card mb-3">
            <div class="card-body">
                <button class="btn btn-link text-dark text-decoration-none p-0 w-100 d-flex justify-content-between align-items-center text-start" type="button" data-bs-toggle="collapse" data-bs-target="#shipping-method-type-settings" aria-expanded="false">
                    <span><h3 class="text-capitalize mb-1">{{ 'طرق الشحن' }}</h3><small class="text-muted">اضغط لإظهار أو إخفاء الإعدادات</small></span><i class="fi fi-sr-angle-down"></i>
                </button>
                <div class="collapse mt-4" id="shipping-method-type-settings">
                <div class="p-12 p-sm-20 bg-section rounded">
                    <form action="{{ route('admin.business-settings.shipping-type.index') }}" method="post" id="shipping-type-form">
                        @csrf
                        <div class="form-group">
                            <div class="bg-white p-3 rounded">
                                @php($shippingType = isset($adminShipping) ? $adminShipping['shipping_type'] : 'order_wise')
                                <div class="row g-4">
                                    <div class="col-xl-4 col-md-6">
                                        <div class="form-check d-flex gap-3">
                                            <input
                                                class="form-check-input radio--input radio--input_lg custom-modal-plugin"
                                                type="radio" value="order_wise" name="shippingType"
                                                id="order_wise" {{ $shippingType == 'order_wise' ? 'checked' : '' }}

                                                data-modal-type="input-change-form"
                                                data-modal-form="#shipping-type-form"
                                                data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-wise-shipping.png') }}"
                                                data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-wise-shipping.png') }}"
                                                data-on-title="{{ 'تفعيل طريقة الشحن دي؟' . '?' }}"
                                                data-off-title="{{ 'تفعيل طريقة الشحن دي؟' . '?' }}"
                                                data-on-message="<p>{{ 'لو فعّلتها هتظهر للعميل وهو بيختار الشحن' . '.' }}</p>"
                                                data-off-message="<p>{{ 'لو وقفتها مش هتظهر للعميل وهو بيختار الشحن' . '.' }}</p>">
                                            <div class="flex-grow-1">
                                                <label for="order_wise" class="form-label text-dark fw-semibold mb-1 text-capitalize">
                                                    {{ 'للطلب كله' }}
                                                </label>
                                                <p class="fs-12 mb-3">
                                                    {{ 'التكلفة بتتحدد للطلب كله حسب مدة التوصيل.' }}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-xl-4 col-md-6">
                                        <div class="form-check d-flex gap-3">
                                            <input
                                                class="form-check-input radio--input radio--input_lg custom-modal-plugin"
                                                type="radio" value="category_wise" name="shippingType"
                                                id="category_wise" {{ $shippingType == 'category_wise' ? 'checked' : '' }}

                                                data-modal-type="input-change-form"
                                                data-modal-form="#shipping-type-form"
                                                data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-wise-shipping.png') }}"
                                                data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-wise-shipping.png') }}"
                                                data-on-title="{{ 'تغيير طريقة الشحن لحساب القسم' . '?' }}"
                                                data-off-title="{{ 'تغيير طريقة الشحن لحساب القسم' . '?' }}"
                                                data-on-message="<p>{{ 'لو غيّرت الطريقة لحساب القسم، لازم تحدد تكلفة شحن لكل قسم' . '.' }}</p>"
                                                data-off-message="<p>{{ 'لو غيّرت الطريقة لحساب القسم، لازم تحدد تكلفة شحن لكل قسم' . '.' }}</p>">
                                            <div class="flex-grow-1">
                                                <label for="category_wise" class="form-label text-dark fw-semibold mb-1 text-capitalize">
                                                    {{ 'حسب القسم' }}
                                                </label>
                                                <p class="fs-12 mb-3">
                                                    {{ 'لازم تحدد تكلفة شحن لكل قسم.' }}
                                                </p>
                                            </div>
                                        </div>

                                    </div>
                                    <div class="col-xl-4 col-md-6">
                                        <div class="form-check d-flex gap-3">
                                            <input
                                                class="form-check-input radio--input radio--input_lg custom-modal-plugin"
                                                type="radio" value="product_wise" name="shippingType"
                                                id="product_wise" {{ $shippingType == 'product_wise' ? 'checked' : '' }}

                                                data-modal-type="input-change-form"
                                                data-modal-form="#shipping-type-form"
                                                data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-wise-shipping.png') }}"
                                                data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-wise-shipping.png') }}"
                                                data-on-title="{{ 'تغيير طريقة الشحن لحساب المنتج' . '?' }}"
                                                data-off-title="{{ 'تغيير طريقة الشحن لحساب المنتج' . '?' }}"
                                                data-on-message="<p>{{ 'لو غيّرت الطريقة لحساب المنتج، لازم تحدد تكلفة شحن لكل منتج' . '.' }}</p>"
                                                data-off-message="<p>{{ 'لو غيّرت الطريقة لحساب المنتج، لازم تحدد تكلفة شحن لكل منتج' . '.' }}</p>">
                                            <div class="flex-grow-1">
                                                <label for="product_wise" class="form-label text-dark fw-semibold mb-1 text-capitalize">
                                                    {{ 'حسب المنتج' }}
                                                </label>
                                                <p class="fs-12 mb-3">
                                                    {{ 'لازم تحدد تكلفة شحن لكل منتج.' }}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body d-flex flex-column gap-20">
                <div id="order_wise_shipping">
                    <div class="d-flex flex-column gap-20">
                        <div class="card card-sm shadow-2">
                            <div class="card-body">
                                <button class="btn btn-link text-dark text-decoration-none p-0 w-100 d-flex justify-content-between align-items-center text-start" type="button" data-bs-toggle="collapse" data-bs-target="#add-order-wise-method" aria-expanded="false">
                                    <span><h3 class="text-capitalize mb-1">{{ 'إضافة طريقة شحن' }}</h3><small class="text-muted">اضغط لإظهار نموذج الإضافة</small></span><i class="fi fi-sr-angle-down"></i>
                                </button>
                                <div class="collapse mt-4" id="add-order-wise-method">
                                <form action="{{route('admin.business-settings.shipping-method.index')}}" method="post" class="form-advance-validation  form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                                    @csrf
                                    <div class="px-20 py-4 bg-section rounded mb-20">
                                        <div class="row g-4">
                                            <div class="col-xl-4 col-md-6">
                                                <div class="form-group mb-0">
                                                    <label class="form-label text-capitalize" for="">
                                                        {{ 'الاسم' }}
                                                        <span class="text-danger">*</span>
                                                        <span class="tooltip-icon" data-bs-toggle="tooltip"
                                                              data-bs-placement="right" data-bs-title="{{ 'الاسم اللي هيظهر للعميل' }}">
                                                            <i class="fi fi-sr-info"></i>
                                                        </span>
                                                    </label>
                                                    <input type="text" name="title" class="form-control"
                                                           placeholder="{{ 'الاسم اللي هيظهر للعميل' }}"    data-required-msg="{{ 'الاسم مطلوب' }}" required>
                                                </div>
                                            </div>
                                            <div class="col-xl-4 col-md-6">
                                                <div class="form-group mb-0">
                                                    <label class="form-label text-capitalize"
                                                           for="">{{ 'مدة الشحن' }}
                                                        <span class="text-danger">*</span>
                                                        <span class="tooltip-icon" data-bs-toggle="tooltip"
                                                              data-bs-placement="right"
                                                              data-bs-title="{{ 'مدة التوصيل' }}">
                                                            <i class="fi fi-sr-info"></i>
                                                        </span>
                                                    </label>
                                                    <div class="input-group">
                                                        <input type="text" class="form-control" name="duration"
                                                               placeholder="{{ 'مدة التوصيل' }}"     data-required-msg="{{ 'مدة الشحن مطلوبة' }}" required>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-xl-4 col-md-6">
                                                <div class="form-group mb-0">
                                                    <label class="form-label text-capitalize" for="">
                                                        {{ 'تكلفة الشحن' }}
                                                        <span class="text-danger">*</span>
                                                        <span class="tooltip-icon" data-bs-toggle="tooltip"
                                                              data-bs-placement="right"
                                                              data-bs-title="{{ 'حدد التكلفة حسب مدة التوصيل' }}">
                                                            <i class="fi fi-sr-info"></i>
                                                        </span>
                                                    </label>
                                                    <input type="number" min="0" step="0.01" max="1000000"
                                                           name="cost" class="form-control"
                                                           placeholder="{{ 'حدد التكلفة حسب مدة التوصيل' }}:"   data-required-msg="{{ 'تكلفة الشحن مطلوبة' }}" required="">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex justify-content-end flex-wrap gap-3">
                                        <button type="reset" class="btn btn-secondary px-4 w-120">
                                            {{ 'مسح' }}
                                        </button>
                                        <button type="submit" class="btn btn-primary px-4 w-120">
                                            {{ 'حفظ' }}
                                        </button>
                                    </div>
                                </form>
                                </div>
                            </div>
                        </div>
                        <div class="card shadow-2">
                            <div class="card-body">
                                <button class="btn btn-link text-dark text-decoration-none p-0 w-100 d-flex justify-content-between align-items-center text-start" type="button" data-bs-toggle="collapse" data-bs-target="#order-wise-method-list" aria-expanded="false">
                                    <span><h3 class="text-capitalize mb-1">{{ 'طرق الشحن الحالية' }}</h3><small class="text-muted">اضغط لإظهار القائمة</small></span><i class="fi fi-sr-angle-down"></i>
                                </button>
                                <div class="collapse mt-4" id="order-wise-method-list">
                                <div class="d-flex flex-column gap-20">
                                    <div class="d-flex justify-content-between align-items-center gap-20 flex-wrap">
                                        <h4 class="text-capitalize">{{ 'طرق الشحن الحالية' }}
                                            <span class="badge text-dark bg-body-secondary fw-semibold rounded-50">{{ $shippingMethods->count() }}</span>
                                        </h4>
                                        <form action="{{route('admin.business-settings.shipping-method.index')}}"
                                              method="get" class="flex-grow-1 max-w-300 min-w-100-mobile">
                                            @csrf
                                            <div class="input-group">
                                                <input type="search" name="order_search" class="form-control"
                                                       placeholder="{{ 'ابحث بالاسم' }}"
                                                       value="{{ request('order_search') }}">
                                                <div class="input-group-append search-submit">
                                                    <button type="submit">
                                                        <i class="fi fi-rr-search"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-hover table-borderless">
                                            <thead class="text-capitalize">
                                            <tr>
                                                <th>{{ '#' }}</th>
                                                <th>{{ 'الاسم' }}</th>
                                                <th>{{ 'مدة الشحن' }}</th>
                                                <th>
                                                    {{ 'التكلفة' }} ({{ getCurrencySymbol(type: 'default') }})
                                                </th>
                                                <th class="text-center">{{ 'الحالة' }}</th>
                                                <th class="text-center">{{ 'الإجراءات' }}</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @foreach ($shippingMethods as $key => $method)
                                                <tr>
                                                    <th>{{ $key + 1 }}</th>
                                                    <td>{{ $method['title'] }}</td>
                                                    <td>
                                                        {{ $method['duration'] }}
                                                    </td>
                                                    <td>
                                                        {{ setCurrencySymbol(amount: usdToDefaultCurrency(amount: $method['cost']), currencyCode: getCurrencyCode(type: 'default')) }}
                                                    </td>
                                                    <td>
                                                        <form
                                                            action="{{ route('admin.business-settings.shipping-method.update-status') }}"
                                                            method="post" id="shipping-methods{{ $method['id'] }}-form" class="no-reload-form">
                                                            @csrf
                                                            <input type="hidden" name="id"
                                                                   value="{{ $method['id'] }}">
                                                            <label class="switcher mx-auto" for="shipping-methods{{ $method['id'] }}">
                                                                <input
                                                                    class="switcher_input custom-modal-plugin"
                                                                    type="checkbox" value="1" name="status"
                                                                    id="shipping-methods{{ $method['id'] }}"
                                                                    {{ $method->status == 1 ? 'checked' : '' }}
                                                                    data-modal-type="input-change-form"
                                                                    data-modal-form="#shipping-methods{{ $method['id'] }}-form"
                                                                    data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-status-on.png') }}"
                                                                    data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-status-off.png') }}"
                                                                    data-on-title="{{ 'تفعيل طريقة الشحن دي؟' . '?' }}"
                                                                    data-off-title="{{ 'إيقاف طريقة الشحن دي؟' . '?' }}"
                                                                    data-on-message="<p>{{ 'لو فعّلتها هتظهر للعميل في الموقع والتطبيق' }}</p>"
                                                                    data-off-message="<p>{{ 'لو وقفتها مش هتظهر للعميل في الموقع والتطبيق' }}</p>"
                                                                    data-on-button-text="{{ 'تفعيل' }}"
                                                                    data-off-button-text="{{ 'إيقاف' }}">
                                                                <span class="switcher_control"></span>
                                                            </label>
                                                        </form>
                                                    </td>
                                                    <td>
                                                        <div class="d-flex justify-content-center gap-3">
                                                            <a class="btn btn-outline-info icon-btn edit"
                                                               title="{{ 'تعديل' }}"
                                                               href="{{ route('admin.business-settings.shipping-method.update', [$method['id']]) }}">
                                                                <i class="fi fi-sr-pencil"></i>
                                                            </a>
                                                            <a title="{{ 'حذف' }}"
                                                               class="btn btn-outline-danger icon-btn delete-data"
                                                               data-action="{{ route('admin.business-settings.shipping-method.delete') }}"
                                                               data-id="{{ $method['id'] }}">
                                                                <i class="fi fi-rr-trash"></i>
                                                            </a>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="table-responsive">
                                        <div class="d-flex justify-content-lg-end">
                                            {{ $shippingMethods->links() }}
                                        </div>
                                    </div>
                                    @if (count($shippingMethods) == 0)
                                        @include(
                                            'layouts.admin.partials._empty-state',
                                            ['text' => 'shipping_method_found'],
                                            ['image' => 'default']
                                        )
                                    @endif
                                </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div id="update_category_shipping_cost">
                    <div class="card shadow-2">
                        <div class="card-body">
                            <div class="d-flex flex-column gap-20">
                                <div class="d-flex justify-content-between align-items-center gap-20 flex-wrap">
                                    <h4>{{ 'تكلفة الشحن حسب القسم' }}
                                        <span class="badge text-dark bg-body-secondary fw-semibold rounded-50">{{ $allCategoryShippingCost->count() }}</span>
                                    </h4>
                                    <form action="{{route('admin.business-settings.shipping-method.index')}}"
                                          method="get" class="flex-grow-1 max-w-300 min-w-100-mobile">
                                        @csrf
                                        <div class="input-group">
                                            <input type="search" name="category_search" class="form-control"
                                                   placeholder="{{ 'ابحث باسم القسم' }}"
                                                   value="{{ request('category_search') }}">
                                            <div class="input-group-append search-submit">
                                                <button type="submit">
                                                    <i class="fi fi-rr-search"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                                <div class="table-responsive">
                                    <form action="{{route('admin.business-settings.category-shipping-cost.store')}}"
                                          method="POST">
                                        @csrf
                                        <table class="table table-hover table-borderless">
                                            <thead class="text-capitalize">
                                            <tr>
                                                <th>{{ '#' }}</th>
                                                <th>{{ 'الصورة' }}</th>
                                                <th>{{ 'القسم' }}</th>
                                                <th>
                                                    {{ 'تكلفة الشحن' }} ({{ getCurrencySymbol(currencyCode: getCurrencyCode()) }})
                                                </th>
                                                <th class="text-center">
                                                    {{ 'التكلفة بتتضاعف مع الكمية' }}
                                                </th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @php($sl = 0)
                                            @foreach ($allCategoryShippingCost as $key => $item)
                                                @if ($item->category)
                                                    <tr>
                                                        <td>
                                                            {{ ++$sl }}
                                                        </td>
                                                        <td>
                                                            <img class="rounded-circle aspect-1" width="60"
                                                                 src="{{ getStorageImages(path: $item->category->icon_full_url, type: 'backend-category') }}"
                                                                 alt="">
                                                        </td>
                                                        <td>
                                                            {{ $item->category->name }}
                                                        </td>
                                                        <td>
                                                            <input type="hidden" class="form-control w-auto"
                                                                   name="ids[]" value="{{ $item->id }}">
                                                            <input type="hidden" class="form-control w-auto"
                                                                   name="category_ids[]"
                                                                   value="{{ $item->category->id }}">
                                                            <input type="number" class="form-control w-auto"
                                                                   min="0" step="0.01" name="cost[]"
                                                                   placeholder="{{ 'مثال: 50' }}"
                                                                   value="{{ usdToDefaultCurrency(amount: $item->cost) }}">
                                                        </td>
                                                        <td>
                                                            <div
                                                                class="d-flex justify-content-center align-items-center">
                                                                <input class="form-check-input checkbox--input"
                                                                       type="checkbox" name="multiplyQTY[]" id=""
                                                                       value="{{ $item->id }}"
                                                                    {{ $item->multiply_qty == 1 ? 'checked' : '' }}>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endif
                                            @endforeach
                                            <tr>
                                                <td colspan="5">
                                                    <div class="d-flex justify-content-end flex-wrap gap-3">
                                                        <button type="reset"
                                                                class="btn btn-secondary px-4 w-120">{{ 'مسح' }}</button>
                                                        <button type="submit"
                                                                class="btn btn-primary px-4 w-120">{{ 'حفظ' }}</button>
                                                    </div>
                                                </td>
                                            </tr>
                                            </tbody>
                                        </table>
                                    </form>
                                </div>
                                <div class="table-responsive">
                                    <div class="d-flex justify-content-lg-end">
                                        {{ $shippingMethods->links() }}
                                    </div>
                                </div>
                                @if (count($shippingMethods) == 0)
                                    @include(
                                        'layouts.admin.partials._empty-state',
                                        ['text' => 'shipping_method_found'],
                                        ['image' => 'default']
                                    )
                                @endif
                            </div>
                        </div>
                    </div>
                    </div>
                </div>

                <div class="bg-section rounded-10 p-20 text-center" id="product_wise_note">
                    <img width="60" class="rounded-circle aspect-1 mb-3"
                         src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-wise-shipping.png') }}"
                         alt="">
                    <h3 class="mb-2">{{ 'الشحن حاليًا بيتحسب لكل منتج' }}</h3>
                    <p>{{ 'حدّث تكلفة الشحن من صفحة كل منتج.' }}
                    </p>
                </div>
            </div>
        </div>
    </div>

    @include("layouts.admin.partials.offcanvas._shipping-method")

    <span id="order-wise-shipping-method-delete-content" data-sure="{{ 'متأكد إنك عايز تحذف طريقة الشحن دي؟' }}?" data-text="{{ 'بعد الحذف' }}, {{ 'الطريقة دي مش هتظهر للعميل وهو بيختار الشحن' }}" data-confirm="Yes delete it" data-cancel="Cancel" aria-hidden="true"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/shipping-method.js') }}"></script>
@endpush

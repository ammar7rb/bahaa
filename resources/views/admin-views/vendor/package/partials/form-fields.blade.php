@php($package = $package ?? null)

<div class="p-12 p-sm-20 bg-section rounded mb-3">
    <div class="mb-3">
        <h3 class="mb-1">{{ 'بيانات الباقة' }}</h3>
    </div>
    <div class="row g-3">
        <div class="col-lg-4 col-md-6">
            <label class="form-label" for="name">{{ 'اسم الباقة' }} <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="name" name="name"
                   value="{{ old('name', $package?->name) }}" maxlength="191" required>
            @error('name') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-2 col-md-6">
            <label class="form-label" for="package-price">
                {{ 'سعر الباقة' }} ({{ getCurrencySymbol(currencyCode: getCurrencyCode(type: 'default')) }})
                <span class="text-danger">*</span>
            </label>
            <input type="number" class="form-control" id="package-price" name="package_price"
                   value="{{ old('package_price', $package ? usdToDefaultCurrency(amount: $package->package_price) : null) }}"
                   min="0.01" step="0.01" required>
            @error('package_price') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-2 col-md-4">
            <label class="form-label" for="package-validity-days">{{ 'مدة الباقة (أيام)' }}</label>
            <input type="number" class="form-control" id="package-validity-days" name="package_validity_days"
                   value="{{ old('package_validity_days', $package?->package_validity_days) }}" min="1" max="3650"
                   placeholder="{{ 'بدون انتهاء' }}">
            @error('package_validity_days') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-2 col-md-4">
            <label class="form-label" for="sort-order">{{ 'ترتيب العرض' }}</label>
            <input type="number" class="form-control" id="sort-order" name="sort_order"
                   value="{{ old('sort_order', $package?->sort_order ?? 0) }}" min="0">
            @error('sort_order') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-lg-2 col-md-4">
            <label class="form-label" for="status">{{ 'الحالة' }}</label>
            <div class="select-wrapper">
                <select class="form-select" id="status" name="status">
                    <option value="1" {{ (string) old('status', $package ? (int) $package->status : 1) === '1' ? 'selected' : '' }}>{{ 'مفعّلة' }}</option>
                    <option value="0" {{ (string) old('status', $package ? (int) $package->status : 1) === '0' ? 'selected' : '' }}>{{ 'متوقفة' }}</option>
                </select>
            </div>
        </div>
        <div class="col-12">
            <label class="form-label" for="description">{{ 'الوصف' }}</label>
            <textarea class="form-control" id="description" name="description" rows="3" maxlength="2000">{{ old('description', $package?->description) }}</textarea>
            @error('description') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
    </div>
</div>

<div class="p-12 p-sm-20 bg-section rounded mb-3">
    <div class="mb-3">
        <h3 class="mb-1">{{ 'عدد المنتجات المسموح بنشرها' }}</h3>
    </div>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="product-limit">{{ 'عدد المنتجات' }} <span class="text-danger">*</span></label>
            <input type="number" class="form-control" id="product-limit" name="product_limit"
                   value="{{ old('product_limit', $package?->product_limit) }}" min="1" max="1000000" required>
            @error('product_limit') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-6">
            <label class="form-label" for="product-duration-days">{{ 'مدة نشر كل منتج (أيام)' }} <span class="text-danger">*</span></label>
            <input type="number" class="form-control" id="product-duration-days" name="product_duration_days"
                   value="{{ old('product_duration_days', $package?->product_duration_days) }}" min="1" max="3650" required>
            @error('product_duration_days') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
    </div>
</div>

<div class="p-12 p-sm-20 bg-section rounded mb-3">
    <div class="mb-3">
        <h3 class="mb-1">{{ 'الظهور المميز في البحث' }}</h3>
        <p class="mb-0 fs-12 text-muted">{{ 'اكتب صفر لو الباقة مش فيها ظهور مميز في البحث' }}.</p>
    </div>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="search-promotion-limit">{{ 'عدد مرات الظهور المميز' }} <span class="text-danger">*</span></label>
            <input type="number" class="form-control promotion-limit" id="search-promotion-limit"
                   name="search_promotion_limit" value="{{ old('search_promotion_limit', $package?->search_promotion_limit ?? 0) }}"
                   min="0" max="1000000" data-duration-target="search-promotion-duration-days" required>
            @error('search_promotion_limit') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-6">
            <label class="form-label" for="search-promotion-duration-days">{{ 'مدة كل ظهور (أيام)' }}</label>
            <input type="number" class="form-control" id="search-promotion-duration-days"
                   name="search_promotion_duration_days"
                   value="{{ old('search_promotion_duration_days', ($package?->search_promotion_limit ?? 0) > 0 ? $package?->search_promotion_duration_days : null) }}"
                   min="1" max="3650">
            @error('search_promotion_duration_days') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
    </div>
</div>

<div class="p-12 p-sm-20 bg-section rounded mb-3">
    <div class="mb-3">
        <h3 class="mb-1">{{ 'الظهور في الصفحة الرئيسية' }}</h3>
        <p class="mb-0 fs-12 text-muted">{{ 'اكتب صفر لو الباقة مش فيها ظهور في الصفحة الرئيسية' }}.</p>
    </div>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="homepage-promotion-limit">{{ 'عدد مرات الظهور' }} <span class="text-danger">*</span></label>
            <input type="number" class="form-control promotion-limit" id="homepage-promotion-limit"
                   name="homepage_promotion_limit" value="{{ old('homepage_promotion_limit', $package?->homepage_promotion_limit ?? 0) }}"
                   min="0" max="1000000" data-duration-target="homepage-promotion-duration-days" required>
            @error('homepage_promotion_limit') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-6">
            <label class="form-label" for="homepage-promotion-duration-days">{{ 'مدة كل ظهور (أيام)' }}</label>
            <input type="number" class="form-control" id="homepage-promotion-duration-days"
                   name="homepage_promotion_duration_days"
                   value="{{ old('homepage_promotion_duration_days', ($package?->homepage_promotion_limit ?? 0) > 0 ? $package?->homepage_promotion_duration_days : null) }}"
                   min="1" max="3650">
            @error('homepage_promotion_duration_days') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
    </div>
</div>

<div class="p-12 p-sm-20 bg-section rounded">
    <div class="mb-3">
        <h3 class="mb-1">الكوبونات</h3>
        <p class="mb-0 fs-12 text-muted">اكتب صفر لو الباقة مش بتسمح للتاجر يعمل كوبونات.</p>
    </div>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="coupon-limit">عدد الكوبونات المسموح بيها <span class="text-danger">*</span></label>
            <input type="number" class="form-control" id="coupon-limit" name="coupon_limit"
                   value="{{ old('coupon_limit', $package?->coupon_limit ?? 0) }}" min="0" max="1000000" required>
            @error('coupon_limit') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
        </div>
    </div>
</div>

@push('script_2')
    <script>
        'use strict';
        document.querySelectorAll('.promotion-limit').forEach(function (limitInput) {
            const durationInput = document.getElementById(limitInput.dataset.durationTarget);
            const syncDuration = function () {
                const enabled = Number(limitInput.value) > 0;
                durationInput.disabled = !enabled;
                durationInput.required = enabled;
                if (!enabled) durationInput.value = '';
            };
            limitInput.addEventListener('input', syncDuration);
            syncDuration();
        });
    </script>
@endpush

{{-- Compact vendor package fields. Description and display order are kept as they are (hidden). --}}
<input type="hidden" name="description" value="{{ $vp?->description }}">
<input type="hidden" name="sort_order" value="{{ $vp?->sort_order ?? 0 }}">
<div class="sp-fields">
    <label class="sp-field">اسم الباقة<input type="text" class="form-control" name="name" value="{{ $vp?->name }}" maxlength="191" required></label>
    <label class="sp-field">السعر
        <span class="sp-unit"><input type="number" class="form-control" name="package_price" value="{{ $vp ? round(usdToDefaultCurrency(amount: $vp->package_price), 2) : '' }}" min="0.01" step="0.01" required><span aria-hidden="true">ج.م</span></span>
    </label>
    <label class="sp-field">مدة الباقة
        <span class="sp-unit"><input type="number" class="form-control" name="package_validity_days" value="{{ $vp?->package_validity_days }}" min="1" max="3650" placeholder="بدون انتهاء"><span aria-hidden="true">يوم</span></span>
    </label>
</div>
<div class="sp-fields mt-3">
    <label class="sp-field">عدد المنتجات<input type="number" class="form-control" name="product_limit" value="{{ $vp?->product_limit }}" min="1" max="1000000" required></label>
    <label class="sp-field">مدة نشر كل منتج
        <span class="sp-unit"><input type="number" class="form-control" name="product_duration_days" value="{{ $vp?->product_duration_days }}" min="1" max="3650" required><span aria-hidden="true">يوم</span></span>
    </label>
    <label class="sp-field">كوبونات<input type="number" class="form-control" name="coupon_limit" value="{{ $vp?->coupon_limit ?? 0 }}" min="0" max="1000000" required></label>
</div>
<div class="sp-fields mt-3">
    <label class="sp-field">ظهور مميز في البحث <small>عدد المرات، صفر = مش موجود</small><input type="number" class="form-control" name="search_promotion_limit" value="{{ $vp?->search_promotion_limit ?? 0 }}" min="0" max="1000000" required></label>
    <label class="sp-field">مدة كل ظهور في البحث
        <span class="sp-unit"><input type="number" class="form-control" name="search_promotion_duration_days" value="{{ $vp?->search_promotion_duration_days ?: '' }}" min="1" max="3650"><span aria-hidden="true">يوم</span></span>
    </label>
    <label class="sp-field">ظهور في الصفحة الرئيسية <small>عدد المرات، صفر = مش موجود</small><input type="number" class="form-control" name="homepage_promotion_limit" value="{{ $vp?->homepage_promotion_limit ?? 0 }}" min="0" max="1000000" required></label>
    <label class="sp-field">مدة كل ظهور في الرئيسية
        <span class="sp-unit"><input type="number" class="form-control" name="homepage_promotion_duration_days" value="{{ $vp?->homepage_promotion_duration_days ?: '' }}" min="1" max="3650"><span aria-hidden="true">يوم</span></span>
    </label>
</div>
<p class="sp-hint mt-2">لازم الباقة يكون فيها ميزة واحدة على الأقل: ظهور في البحث أو في الرئيسية أو كوبونات.</p>
<input type="hidden" name="status" value="0">
<label class="sp-chip mt-2"><input type="checkbox" name="status" value="1" @checked($vp ? $vp->status : true)>الباقة متاحة للتجار</label>

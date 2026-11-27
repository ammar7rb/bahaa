{{-- Vendor package fields, laid out like the customer packages. Only the ad spaces (products) and the
     homepage appearance are offered; search promotion and coupons are retired (sent as zero). --}}
<input type="hidden" name="description" value="{{ $vp?->description }}">
<input type="hidden" name="sort_order" value="{{ $vp?->sort_order ?? 0 }}">
<input type="hidden" name="search_promotion_limit" value="0">
<input type="hidden" name="coupon_limit" value="0">
<div class="sp-fields" style="grid-template-columns:1fr 1fr">
    <label class="sp-field">الاسم<input type="text" class="form-control" name="name" value="{{ $vp?->name }}" maxlength="191" required></label>
    <label class="sp-field">سعر الباقة
        <span class="sp-unit"><input type="number" class="form-control" name="package_price" value="{{ $vp ? round(usdToDefaultCurrency(amount: $vp->package_price), 2) : '' }}" min="0.01" step="0.01" required><span aria-hidden="true">ج.م</span></span>
    </label>
    <label class="sp-field">عدد المساحات <small>المنتجات اللي التاجر ينشرها</small><input type="number" class="form-control" name="product_limit" value="{{ $vp?->product_limit }}" min="1" max="1000000" required></label>
    <label class="sp-field">مدة كل مساحة
        <span class="sp-unit"><input type="number" class="form-control" name="product_duration_days" value="{{ $vp?->product_duration_days }}" min="1" max="3650" required><span aria-hidden="true">يوم</span></span>
    </label>
    <label class="sp-field">ظهور في الرئيسية <small>عدد المرات، صفر = مفيش</small><input type="number" class="form-control" name="homepage_promotion_limit" value="{{ $vp?->homepage_promotion_limit ?? 0 }}" min="0" max="1000000" required></label>
    <label class="sp-field">مدة كل ظهور
        <span class="sp-unit"><input type="number" class="form-control" name="homepage_promotion_duration_days" value="{{ $vp?->homepage_promotion_duration_days ?: '' }}" min="1" max="3650"><span aria-hidden="true">يوم</span></span>
    </label>
    <label class="sp-field">مدة الباقة
        <span class="sp-unit"><input type="number" class="form-control" name="package_validity_days" value="{{ $vp?->package_validity_days }}" min="1" max="3650" placeholder="بدون انتهاء"><span aria-hidden="true">يوم</span></span>
    </label>
</div>

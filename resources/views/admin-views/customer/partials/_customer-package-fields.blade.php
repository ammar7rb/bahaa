{{-- Customer package fields, shared by the edit tiles and the new-package tile. --}}
<div class="sp-fields" style="grid-template-columns:1fr 1fr">
    <label class="sp-field">الاسم<input class="form-control" name="name" required maxlength="150" value="{{ $package?->name }}"></label>
    <label class="sp-field">سعر الباقة
        <span class="sp-unit"><input class="form-control" type="number" min="0.001" step="0.001" name="package_price" required value="{{ $package ? (float) $package->package_price : '' }}"><span aria-hidden="true">ج.م</span></span>
    </label>
    <label class="sp-field">الحد الائتماني
        <span class="sp-unit"><input class="form-control" type="number" min="0.001" step="0.001" name="purchase_limit" required value="{{ $package ? (float) $package->purchase_limit : '' }}"><span aria-hidden="true">ج.م</span></span>
    </label>
    <label class="sp-field">رسوم تجديد الحد
        <span class="sp-unit"><input class="form-control" type="number" min="0.001" step="0.001" name="renewal_price" value="{{ $package && $package->renewal_price !== null ? (float) $package->renewal_price : '' }}" placeholder="مقفول"><span aria-hidden="true">ج.م</span></span>
    </label>
</div>

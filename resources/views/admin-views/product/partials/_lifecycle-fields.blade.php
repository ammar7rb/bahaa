@php($editingProduct = $product ?? null)
<div class="col-12"><label class="d-flex gap-2 align-items-center"><input type="checkbox" name="no_production_expiry_dates" value="1" id="admin-product-no-dates" @checked(old('no_production_expiry_dates', $editingProduct?->no_production_expiry_dates))>{{ translate('no_production_expiry_dates') }}</label></div>
<div class="col-md-6 col-lg-4">
    <div class="form-group"><label class="form-label">{{ translate('production_date') }} <span class="input-required-icon">*</span></label><input type="date" name="production_date" class="form-control" value="{{ old('production_date', $editingProduct?->production_date?->format('Y-m-d')) }}" required></div>
</div>
<div class="col-md-6 col-lg-4">
    <div class="form-group"><label class="form-label">{{ translate('expiry_date') }} <span class="input-required-icon">*</span></label><input type="date" name="expiry_date" class="form-control" value="{{ old('expiry_date', $editingProduct?->expiry_date?->format('Y-m-d')) }}" required></div>
</div>
@php($saleUnitType = old('sale_unit_type', $editingProduct?->sale_unit_type ?: 'piece'))
@php($saleUnitType = $saleUnitType === 'box' ? 'package' : $saleUnitType)
<div class="col-md-6 col-lg-4 show-for-physical-product">
    <div class="form-group">
        <label class="form-label" for="admin-sale-unit-type">{{ translate('seller_product_sale_unit_type') }} <span class="input-required-icon">*</span></label>
        <select name="sale_unit_type" id="admin-sale-unit-type" class="form-select" required>
            <option value="piece" @selected($saleUnitType === 'piece')>{{ translate('seller_product_sale_unit_piece') }}</option>
            <option value="package" @selected($saleUnitType === 'package')>{{ translate('seller_product_sale_unit_package') }}</option>
        </select>
        @error('sale_unit_type') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
    </div>
</div>
<div class="col-md-6 col-lg-4 show-for-physical-product" id="admin-pieces-per-unit-wrapper" @if($saleUnitType !== 'package') style="display:none" @endif>
    <div class="form-group">
        <label class="form-label" for="admin-pieces-per-unit">{{ translate('seller_product_pieces_per_unit') }} <span class="input-required-icon">*</span></label>
        <input type="number" min="1" step="1" name="pieces_per_unit" id="admin-pieces-per-unit" class="form-control" value="{{ old('pieces_per_unit', $editingProduct?->pieces_per_unit) }}" @if($saleUnitType === 'package') required @else disabled @endif>
        @error('pieces_per_unit') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
    </div>
</div>
<div class="col-12 show-for-physical-product"><div class="alert alert-soft-info mb-2">{{ translate('product_measurements_are_optional_and_blank_values_are_saved_as_empty') }}</div></div>
@foreach(['length', 'width', 'height', 'weight'] as $optionalField)
    <div class="col-md-6 col-lg-4 show-for-physical-product"><div class="form-group"><label class="form-label">{{ translate($optionalField) }} <span class="text-muted">({{ translate('optional') }})</span></label><input type="number" min="0.001" step="0.001" name="{{ $optionalField }}" class="form-control" value="{{ old($optionalField, $editingProduct?->{$optionalField}) }}"></div></div>
@endforeach
<div class="col-md-6 col-lg-4 show-for-physical-product"><div class="form-group"><label class="form-label">{{ translate('dimension_unit') }}</label><select name="dimension_unit" class="form-select"><option value="">—</option><option value="cm" @selected($editingProduct?->dimension_unit === 'cm')>cm</option><option value="m" @selected($editingProduct?->dimension_unit === 'm')>m</option></select></div></div>
<div class="col-md-6 col-lg-4 show-for-physical-product"><div class="form-group"><label class="form-label">{{ translate('weight_unit') }}</label><select name="weight_unit" class="form-select"><option value="">—</option><option value="g" @selected($editingProduct?->weight_unit === 'g')>g</option><option value="kg" @selected($editingProduct?->weight_unit === 'kg')>kg</option></select></div></div>

<div class="col-12">
    <input type="hidden" name="credit_listing_submitted" value="1">
    <input type="hidden" name="is_credit_listing" value="0">
    <div class="form-check">
        <input class="form-check-input" type="checkbox" name="is_credit_listing" value="1" id="admin-credit-listing" @checked(old('is_credit_listing', $editingProduct ? ($editingProduct->added_by === 'admin' && $editingProduct->is_credit_listing) : request()->boolean('credit')))>
        <label class="form-check-label" for="admin-credit-listing">عرض المنتج في صفحة «اشتر الآن وادفع لاحقًا» (يظهر فيها زر طلب ائتمان بدل الإضافة للسلة)</label>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',function(){const option=document.getElementById('admin-product-no-dates');if(!option)return;function sync(){['production_date','expiry_date'].forEach(name=>{const field=document.querySelector('input[name="'+name+'"]');if(field){field.disabled=option.checked;field.required=!option.checked;if(option.checked)field.value='';}});}option.addEventListener('change',sync);sync();});</script>
<script>document.addEventListener('DOMContentLoaded',function(){const type=document.getElementById('admin-sale-unit-type'),wrap=document.getElementById('admin-pieces-per-unit-wrapper'),pieces=document.getElementById('admin-pieces-per-unit');if(!type||!wrap||!pieces)return;function sync(){const pack=type.value==='package';wrap.style.display=pack?'':'none';pieces.disabled=!pack;pieces.required=pack;}type.addEventListener('change',sync);sync();});</script>

@php
    $sellerProduct = $product ?? null;
    // Legacy products may still hold the old `box` value. Treat it as a package
    // so sellers only ever see the two supported sale units.
    $saleUnitType = old('sale_unit_type', data_get($sellerProduct, 'sale_unit_type', 'piece'));
    $saleUnitType = $saleUnitType === 'box' ? 'package' : $saleUnitType;
@endphp

<div class="outline-wrapper mt-3 seller-product-specification physical_product_show">
    <div class="card rest-part bg-animate">
        <div class="card-body">
            <div class="bg-section rounded-10 p-12 p-sm-20">
                @if(($specPart ?? 'all') !== 'sale')
                <label class="d-flex align-items-center gap-2 mb-3"><input type="checkbox" name="no_production_expiry_dates" id="no_production_expiry_dates" value="1" @checked(old('no_production_expiry_dates', data_get($sellerProduct,'no_production_expiry_dates',false)))> {{ translate('no_production_expiry_dates') }}</label>
                @endif
                <div class="row g-2">
                    @if(($specPart ?? 'all') !== 'sale')
                    {{-- Optional on both add and edit (the server accepts an empty date for vendors). --}}
                    <div class="col-md-6 col-lg-4">
                        <label class="title-color" for="production_date">{{ translate('production_date') }}</label>
                        <input class="form-control" type="date" name="production_date" id="production_date" max="{{ now()->format('Y-m-d') }}"
                               value="{{ old('production_date', optional(data_get($sellerProduct, 'production_date'))->format('Y-m-d')) }}">
                        @error('production_date') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
                    </div>
                    @endif
                    @if(($specPart ?? 'all') !== 'sale')
                    <div class="col-md-6 col-lg-4">
                        <label class="title-color" for="expiry_date">{{ translate('expiry_date') }}</label>
                        <input class="form-control" type="date" name="expiry_date" id="expiry_date" min="{{ now()->addDay()->format('Y-m-d') }}"
                               value="{{ old('expiry_date', optional(data_get($sellerProduct, 'expiry_date'))->format('Y-m-d')) }}">
                        @error('expiry_date') <div class="text-danger fs-12 mt-1">{{ $message }}</div> @enderror
                    </div>
                    @endif
                    @if(($specPart ?? 'all') !== 'measurements')
                    <div class="col-md-6 col-lg-4" id="sale_unit_selector">
                        <label class="title-color" for="sale_unit_type"><svg class="vpf-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 2 10 5-10 5L2 7z"/><path d="m2 17 10 5 10-5M2 12l10 5 10-5"/></svg>{{ translate('seller_product_sale_unit_type') }} <span class="input-required-icon">*</span></label>
                        <select class="form-control" name="sale_unit_type" id="sale_unit_type" data-package-price="{{ translate('price_per_package') }}" data-piece-price="{{ translate('price_per_piece') }}" data-package-quantity="{{ translate('quantity_packages') }}" data-piece-quantity="{{ translate('quantity_pieces') }}" required>
                            <option value="piece" {{ $saleUnitType === 'piece' ? 'selected' : '' }}>{{ translate('seller_product_sale_unit_piece') }}</option>
                            <option value="package" {{ $saleUnitType === 'package' ? 'selected' : '' }}>{{ translate('seller_product_sale_unit_package') }}</option>
                        </select>
                        @if(($specPart ?? 'all') === 'sale')
                        <div class="vendor-sale-options" role="group" aria-label="{{ translate('seller_product_sale_unit_type') }}" hidden>
                            <button type="button" data-vendor-sale-option="piece" aria-pressed="{{ $saleUnitType === 'piece' ? 'true' : 'false' }}">{{ translate('seller_product_sale_unit_piece') }}</button>
                            <button type="button" data-vendor-sale-option="package" aria-pressed="{{ $saleUnitType === 'package' ? 'true' : 'false' }}">{{ translate('seller_product_sale_unit_package') }}</button>
                        </div>
                        @endif
                    </div>
                    <div class="col-md-6 col-lg-4" id="pieces_per_unit_wrapper" @if($saleUnitType !== 'package') style="display: none;" @endif>
                        <label class="title-color" for="pieces_per_unit"><svg class="vpf-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9h16M4 15h16M10 3 8 21M16 3l-2 18"/></svg>{{ translate('seller_product_pieces_per_unit') }} <span class="input-required-icon">*</span></label>
                        <input class="form-control" type="number" min="1" step="1" name="pieces_per_unit" id="pieces_per_unit" @if($saleUnitType === 'package') required @else disabled @endif
                               value="{{ old('pieces_per_unit', data_get($sellerProduct, 'pieces_per_unit')) }}"
                               placeholder="{{ translate('seller_product_pieces_per_unit') }}">
                    </div>
                    @endif
                </div>

                @if(($specPart ?? 'all') !== 'sale')
                <div class="border-top mt-3 pt-3">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <label class="title-color mb-0">{{ translate('seller_product_optional_dimensions') }}</label>
                    </div>
                    <div class="row g-2">
                        @foreach(['length' => 'seller_product_length', 'width' => 'seller_product_width', 'height' => 'seller_product_height'] as $field => $label)
                            <div class="col-6 col-lg-2">
                                <input class="form-control" type="number" min="0" step="0.01" name="{{ $field }}"
                                       value="{{ old($field, data_get($sellerProduct, $field)) }}" placeholder="{{ translate($label) }}">
                            </div>
                        @endforeach
                        <div class="col-6 col-lg-2">
                            <select class="form-control" name="dimension_unit" aria-label="{{ translate('seller_product_dimension_unit') }}">
                                @foreach(['cm', 'm'] as $unit)
                                    <option value="{{ $unit }}" {{ old('dimension_unit', data_get($sellerProduct, 'dimension_unit', 'cm')) === $unit ? 'selected' : '' }}>{{ $unit }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-lg-2">
                            <input class="form-control" type="number" min="0" step="0.01" name="weight"
                                   value="{{ old('weight', data_get($sellerProduct, 'weight')) }}" placeholder="{{ translate('seller_product_weight') }}">
                        </div>
                        <div class="col-6 col-lg-2">
                            <select class="form-control" name="weight_unit" aria-label="{{ translate('seller_product_weight_unit') }}">
                                @foreach(['kg', 'g'] as $unit)
                                    <option value="{{ $unit }}" {{ old('weight_unit', data_get($sellerProduct, 'weight_unit', 'kg')) === $unit ? 'selected' : '' }}>{{ $unit }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                @endif

                @if($sellerProduct && ($specPart ?? 'all') !== 'sale')<input type="hidden" name="tags" value="{{ $sellerProduct->tags->pluck('tag')->implode(', ') }}">@endif
            </div>
        </div>
    </div>
</div>

@if(($specPart ?? 'all') !== 'measurements')
@push('script')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const saleUnitType = document.getElementById('sale_unit_type');
            const piecesWrapper = document.getElementById('pieces_per_unit_wrapper');
            const piecesPerUnit = document.getElementById('pieces_per_unit');

            if (!saleUnitType || !piecesWrapper || !piecesPerUnit) return;

            const syncPiecesPerUnit = function () {
                const isPackage = saleUnitType.value === 'package';
                piecesWrapper.style.display = isPackage ? '' : 'none';
                piecesPerUnit.required = isPackage;
                piecesPerUnit.disabled = !isPackage;

                // A single item has no package quantity. Clearing it prevents
                // stale values from being submitted when a seller changes unit.
                if (!isPackage) piecesPerUnit.value = '';
            };

            saleUnitType.addEventListener('change', syncPiecesPerUnit);
            syncPiecesPerUnit();
        });
    </script>
@endpush
@endif

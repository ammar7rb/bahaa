<div class="vendor-product-extra-images" id="additional_Image_Section">
    <div class="mb-3">
        <h3 class="mb-1">صور المنتج</h3>
        <p class="fs-12 mb-1">اختار كل الصور مرة واحدة (لحد 6 صور). أول صورة بتبقى الصورة الرئيسية للمنتج.</p>
        <p class="fs-12 mb-0">{{ translate('seller_product_images_count') }}: <span data-vendor-image-count>0</span>/6</p>
    </div>
    <div class="vendor-product-image-grid">
        {{-- One tap picks any number of images. The first fills the main image, the rest
             fill the extra places (max 5). Tapping any empty place opens the same picker. --}}
        <button type="button" class="vendor-product-image-slot vendor-bulk-image-tile" data-bulk-image-btn title="إضافة صور" aria-label="إضافة صور للمنتج">
            <span aria-hidden="true"><i class="fi fi-rr-images"></i><b>+</b></span>
            <small>إضافة صور</small>
        </button>
        <input type="file" multiple accept="image/jpeg,image/png,image/webp" data-bulk-image-input hidden>
        <div class="vendor-product-image-slot is-main" data-vendor-main-slot>
            <span data-vendor-image-preview hidden></span>
            <span data-vendor-image-placeholder aria-hidden="true"><i class="fi fi-rr-picture"></i><b>+</b></span>
            <span class="vendor-image-main-badge">الرئيسية</span>
            <button type="button" class="vendor-image-remove" data-vendor-main-remove aria-label="حذف الصورة الرئيسية" hidden>&times;</button>
        </div>
        @for($index = 1; $index <= 5; $index++)
            <div class="vendor-product-image-slot">
                <input type="file" name="images[]" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-vendor-extra-image aria-label="{{ translate('Product_Additional_Images') }} {{ $index }}">
                <span data-vendor-image-preview hidden></span>
                <span data-vendor-image-placeholder aria-hidden="true"><i class="fi fi-rr-picture"></i><b>+</b></span>
                <button type="button" class="vendor-image-remove" data-vendor-image-remove aria-label="حذف الصورة {{ $index + 1 }}" hidden>&times;</button>
                <span class="sr-only">{{ translate('Product_Additional_Images') }} {{ $index }}</span>
            </div>
        @endfor
    </div>
</div>

<script src="{{ dynamicAsset(path: 'public/assets/back-end/js/product-bulk-image-select.js') }}?v={{ filemtime(public_path('assets/back-end/js/product-bulk-image-select.js')) }}"></script>

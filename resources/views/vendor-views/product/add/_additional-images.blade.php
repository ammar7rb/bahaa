<div class="vendor-product-extra-images" id="additional_Image_Section">
    <div class="mb-3">
        <h3 class="mb-1">صور المنتج</h3>
        <p class="fs-12 mb-1">اختر كل الصور مرة واحدة. أول صورة بتبقى الصورة الرئيسية للمنتج.</p>
        <p class="fs-12 mb-0">{{ translate('seller_product_images_count') }}: <span data-vendor-image-count>0</span>/5</p>
    </div>
    <div class="vendor-product-image-grid">
        {{-- Rendered with the page (no wait for scripts): one tap picks any number of images.
             The first fills the main image when it is empty; the rest fill the extra slots (max 5). --}}
        <button type="button" class="vendor-product-image-slot vendor-bulk-image-tile" data-bulk-image-btn title="إضافة صور" aria-label="إضافة صور للمنتج">
            <span aria-hidden="true"><i class="fi fi-rr-images"></i><b>+</b></span>
            <small>إضافة صور</small>
        </button>
        <input type="file" multiple accept="image/jpeg,image/png,image/webp" data-bulk-image-input hidden>
        @for($index = 1; $index <= 5; $index++)
            <div class="vendor-product-image-slot">
                <input type="file" name="images[]" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-vendor-extra-image aria-label="{{ translate('Product_Additional_Images') }} {{ $index }}">
                <span data-vendor-image-preview hidden></span>
                <span data-vendor-image-placeholder aria-hidden="true"><i class="fi fi-rr-picture"></i><b>+</b></span>
                <button type="button" class="vendor-image-remove" data-vendor-image-remove aria-label="حذف الصورة {{ $index }}" hidden>&times;</button>
                <span class="sr-only">{{ translate('Product_Additional_Images') }} {{ $index }}</span>
            </div>
        @endfor
    </div>
</div>

<script src="{{ dynamicAsset(path: 'public/assets/back-end/js/product-bulk-image-select.js') }}?v={{ filemtime(public_path('assets/back-end/js/product-bulk-image-select.js')) }}"></script>

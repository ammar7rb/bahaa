<div class="card card-body">
    <div class="row gy-4">
        {{-- Vendors add all images together; the first one becomes the thumbnail (see product-bulk-image-select.js).
             The thumbnail input stays in the form, hidden, so the first image can fill it. --}}
        <div hidden>
            @include("vendor-views.product.add._product-thumbnail")
        </div>
        <div class="col-12">
            @include("vendor-views.product.add._additional-images")
        </div>
        <div class="col-12">
            @include("vendor-views.product.add._title-description", ['fieldPart' => 'name'])
        </div>
    </div>
</div>

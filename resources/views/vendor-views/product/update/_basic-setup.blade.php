<div class="card card-body">
    <div class="mb-20">
        <h2 class="mb-1">{{ translate('Basic_Setup') }}</h2>
        <p class="fs-12 mb-0">
            {{ translate('Here_you_can_setup_the_product_information_for_website.') }}
        </p>
    </div>
    <div class="row gy-4">
        <div class="col-12">
            @include("vendor-views.product.update._title-description")
        </div>
        {{-- The thumbnail is chosen by the admin; the vendor's current one stays unless the admin changes it. --}}
        <div hidden>
            @include("vendor-views.product.update._product-thumbnail")
        </div>
        <div class="col-12">
            @include("vendor-views.product.update._additional-images")
        </div>
    </div>
</div>

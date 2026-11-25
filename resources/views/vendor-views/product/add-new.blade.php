@extends('layouts.vendor.app')

@section('title', translate('product_Add'))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/css/tags-input.min.css') }}" rel="stylesheet">
    <link href="{{ dynamicAsset(path: 'public/assets/select2/css/select2.min.css') }}" rel="stylesheet">
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/plugins/summernote/summernote.min.css') }}" rel="stylesheet">
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}?v={{ filemtime(public_path('assets/back-end/libs/quill-editor/quill-editor.css')) }}" rel="stylesheet">
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-product.css') }}" rel="stylesheet">
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-product-entry.css') }}?v={{ filemtime(public_path('assets/back-end/css/vendor-product-entry.css')) }}" rel="stylesheet">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="d-flex flex-wrap gap-3 align-items-center mb-3 justify-content-between">
            <h2 class="h1 mb-0 d-flex gap-2 flex-grow-1">
                {{ translate('add_New_Product') }}
            </h2>

            @if(getActiveAIProviderConfigCache())
            <div class="form-control border-0 badge-pill bg-white d-flex justify-content-center align-items-center px-12 py-2 shadow-sm w-auto text-nowrap" id="ai-remaining-count">
                <span class="d-flex gap-2">
                    <span class="fw-bold" id="count">{{$aiRemainingCount ?? 0}}</span> {{translate('generates_left')}}
                    <img width="18" height="18" class="" src="{{ dynamicAsset(path: 'public/assets//back-end/img/ai/blink-right-small.svg') }}" alt="">
                </span>
            </div>
            @endif

             <a class="btn btn--primary text-capitalize" href="{{route('vendor.products.product-gallery') }}">
                {{translate('add_info_from_gallery')}}
            </a>
        </div>

        <form class="product-form text-start form-advance-validation form-advance-file-validation" action="{{ route('vendor.products.add') }}"
              method="POST" enctype="multipart/form-data" id="product_form" novalidate="novalidate">
            @csrf
            @if($errors->has('extra_ad_payment'))
                <div class="alert alert-danger" role="alert">{{ $errors->first('extra_ad_payment') }} <a href="{{ route('vendor.balance.payments') }}">شحن الرصيد</a></div>
            @endif
            <div id="product-publish-feedback" class="alert alert-info" role="status" tabindex="-1" hidden></div>
            <input type="hidden" name="publish_product" value="1">
            @if(config('vendor_advertising.creation_slots_enabled') && (request()->filled('slot_id') || request()->boolean('extra_ad_publish')))
                @if(request()->boolean('extra_ad_publish'))
                <input type="hidden" name="extra_ad_publish" value="1">
                <input type="hidden" name="extra_ad_subscription_id" value="{{ request('extra_ad_subscription_id') }}">
                <input type="hidden" name="extra_ad_expected_price" value="{{ request('extra_ad_expected_price') }}">
                <input type="hidden" name="extra_ad_request_key" value="{{ request('extra_ad_request_key') }}">
                <div class="alert alert-info">إعلان إضافي: يُخصم {{ webCurrencyConverter(amount: request('extra_ad_expected_price')) }} من الرصيد النقدي عند نشر المنتج. تنتهي صلاحيته مع اشتراكك الحالي.</div>
                @else
                <input type="hidden" name="slot_id" value="{{ request('slot_id') }}">
                <input type="hidden" name="slot_reservation_token" value="{{ request('slot_reservation_token') }}">
                <div data-slot-editor data-slot="{{ request('slot_id') }}" data-token="{{ request('slot_reservation_token') }}" data-reserve="{{ route('vendor.packages.slots.reserve', request('slot_id')) }}" data-cancel="{{ route('vendor.packages.slots.cancel-reservation', request('slot_id')) }}"></div>
                @endif
            @endif

            {{-- Order the vendor fills in: images, name, unit (piece/package), pieces, price, then category and brand. --}}
            @include('vendor-views.product.add._basic-setup')
            @include('vendor-views.product.partials._seller-product-specification', ['specPart' => 'sale'])
            @include("vendor-views.product.add._pricing-others")
            @include("vendor-views.product.add._general-setup")
            @include('vendor-views.product.partials._seller-product-specification', ['specPart' => 'measurements'])
            <input type="hidden" name="product_type" value="physical">
            <div class="card card-body mt-3">
                @include('vendor-views.product.add._title-description', ['fieldPart' => 'description'])
            </div>

            @include('vendor-views.product.partials.ai-sidebar')

            <div class="d-flex justify-content-end trans3 mt-4">
                <div class="d-flex justify-content-sm-end justify-content-center gap-3 flex-grow-1 flex-grow-sm-0 bg-white action-btn-wrapper trans3">
                    <button type="reset" id="reset-btn" class="btn btn-secondary min-w-120">
                        {{ translate('reset') }}
                    </button>
                    <button type="button" class="btn btn--primary min-w-120 product-add-requirements-check">
                        {{ session('local', app()->getLocale()) === 'ar' ? 'نشر' : 'Publish' }}
                    </button>
                </div>
            </div>
        </form>

        @if(getActiveAIProviderConfigCache())
        <div class="floating-ai-button">
            <button type="button" class="btn btn-lg rounded-circle shadow-lg" data-toggle="modal" data-target="#aiAssistantModal"
                data-action="main" title="AI Assistant">
                <span class="ai-btn-animation">
                    <span class="gradientCirc"></span>
                </span>
                <span class="position-relative z-1 text-white d-flex flex-column gap-1 align-items-center">
                    <img width="16" height="17" src="{{ dynamicAsset(path: 'public/assets//back-end/img/ai/hexa-ai.svg') }}" alt="">
                    <span class="fs-12 fw-semibold">{{ translate('Use_AI') }}</span>
                </span>
            </button>
            <div class="ai-tooltip">
                <span>{{translate("AI_Assistant")}}</span>
            </div>
        </div>
        @endif
    </div>

    <span id="route-vendor-products-sku-combination" data-url="{{ route('vendor.products.sku-combination') }}"></span>
    <span id="route-vendor-products-digital-variation-combination" data-url="{{ route('vendor.products.digital-variation-combination') }}"></span>
    <span id="image-path-of-product-upload-icon" data-path="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/product-upload-icon.svg') }}"></span>
    <span id="image-path-of-product-upload-icon-two" data-path="{{ dynamicAsset(path: 'public/assets/back-end/img/400x400/img2.jpg') }}"></span>
    <span id="message-enter-choice-values" data-text="{{ translate('enter_choice_values') }}"></span>
    <span id="message-upload-image" data-text="{{ translate('upload_Image') }}"></span>
    <span id="message-file-size-too-big" data-text="{{ translate('file_size_too_big') }}"></span>
    <span id="message-are-you-sure" data-text="{{ translate('are_you_sure') }}"></span>
    <span id="message-yes-word" data-text="{{ translate('yes') }}"></span>
    <span id="message-no-word" data-text="{{ translate('no') }}"></span>
    <span id="message-want-to-add-or-update-this-product" data-text="{{ translate('want_to_add_this_product') }}"></span>
    <span id="message-please-only-input-png-or-jpg" data-text="{{ translate('please_only_input_png_or_jpg_type_file') }}"></span>
    <span id="message-product-added-successfully" data-text="{{ translate('product_added_successfully') }}"></span>
    <span id="message-discount-will-not-larger-then-variant-price" data-text="{{ translate('the_discount_price_will_not_larger_then_Variant_Price') }}"></span>
    <span id="system-currency-code" data-value="{{ getCurrencySymbol(currencyCode: getCurrencyCode()) }}"></span>
    <span id="system-session-direction" data-value="{{ Session::get('direction') }}"></span>

    <span id="message-click-to-upload" data-text="اضغط للرفع"></span>
    <span id="message-drag-and-drop" data-text="أو اسحب الصورة وأفلتها هنا"></span>
    <span id="message-seller-product-pieces-per-unit-required" data-text="{{ translate('seller_product_pieces_per_unit_required') }}"></span>
    <span id="message-seller-product-measurement-invalid" data-text="{{ translate('seller_product_measurement_invalid') }}"></span>

@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor-product-other-choice.js') }}?v={{ filemtime(public_path('assets/back-end/js/vendor-product-other-choice.js')) }}" defer></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor-product-entry.js') }}?v={{ filemtime(public_path('assets/back-end/js/vendor-product-entry.js')) }}" defer></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/tags-input.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/spartan-multi-image-picker/spartan-multi-image-picker-min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/plugins/summernote/summernote.min.js') }}"></script>

    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor-init.js') }}?v={{ filemtime(public_path('assets/back-end/libs/quill-editor/quill-editor-init.js')) }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/product-add-update.js') }}?v={{ filemtime(public_path('assets/back-end/js/vendor/product-add-update.js')) }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/product-add-colors-img.js') }}?v={{ filemtime(public_path('assets/back-end/js/vendor/product-add-colors-img.js')) }}"></script>

    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf-worker.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/multiple-document-upload.js') }}"></script>

    <script>
        $(function () {
            $('.product_variation_toggle').each(function () {
                toggleVisibility($(this));
            });

            $(document).on('change', '.product_variation_toggle', function () {
                toggleVisibility($(this));
            });

            function toggleVisibility($toggle) {
                const $wrapper = $toggle.closest('.variation_wrapper');
                const $content = $wrapper.find('.product_variation_content');

                if ($toggle.is(':checked')) {
                    $content.removeClass('d--none').stop(true, true).slideDown(200);
                } else {
                    $content.stop(true, true).slideUp(200, function () {
                        $content.addClass('d--none');
                    });
                }
            }
        });
    </script>



@endpush

@push('script')
<script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor-slot-editor.js') }}?v={{ filemtime(public_path('assets/back-end/js/vendor-slot-editor.js')) }}" defer></script>
@endpush

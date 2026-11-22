@extends('layouts.admin.app')

@section('title', translate(request('product-gallery') == 1 ? 'product_Add' : 'product_Edit'))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}?v={{ filemtime(public_path('assets/back-end/libs/quill-editor/quill-editor.css')) }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/admin-product-sigma.css') }}?v=20261122">
@endpush

@section('content')
@error('review')<div class="alert alert-danger m-3" role="alert">{{ $message }}</div>@enderror
@if($product->category_review_required)<div class="alert alert-warning m-3" role="alert">{{ translate('other_category_review') }} · {{ translate('category_assignment_required_before_publish') }}</div>@endif
    <div class="content container-fluid sigma-product sigma-product-editor {{ $product->product_type === 'physical' ? 'sigma-physical' : '' }}">
        <header class="spe-head">
            <span class="spe-head__icon" aria-hidden="true"><i class="fi fi-rr-box-open"></i></span>
            <div class="spe-head__text">
                <h2 class="h1 mb-0">{{ translate(request('product-gallery') == 1 ?'product_Add' : 'product_Edit') }}</h2>
                @unless(request('product-gallery') == 1)<p class="mb-0">{{ $product->name }}@if($product->added_by === 'seller') · <bdi dir="ltr">{{ \App\Services\AdministrativeReferenceService::format('seller', (int) $product->user_id) }}</bdi>@endif</p>@endunless
            </div>
            @unless(request('product-gallery') == 1)
                <a class="btn btn-outline-primary spe-head__back" href="{{ route('admin.products.view', ['addedBy' => $product->added_by === 'seller' ? 'vendor' : 'in-house', 'id' => $product->id]) }}"><i class="fi fi-rr-arrow-small-right" aria-hidden="true"></i> رجوع لصفحة المراجعة</a>
            @endunless
        </header>

        <form class="product-form text-start form-advance-validation form-advance-file-validation" enctype="multipart/form-data" id="product_form" method="POST"
              action="{{ request('product-gallery') == 1 ? route('admin.products.add') : route('admin.products.update', $product->id) }}" novalidate="novalidate">
            @csrf
            @if(config('vendor_product_workspace.enabled') && $product->added_by === 'seller')
                @php($vendorWorkspace = app(\App\Services\VendorProductWorkspaceService::class)->state($product))
                @if($vendorWorkspace)
                    <input type="hidden" name="publish_after_edit" value="1">
                    <input type="hidden" name="vendor_content_revision" value="{{ $vendorWorkspace->revision }}">
                    <input type="hidden" name="vendor_inventory_stock" value="{{ (int) $product->current_stock }}">
                    <div class="sigma-submission" role="status">
                        <strong>{{ translate('vendor_private_submission') }}</strong>
                        <p class="mb-1 mt-2">{{ $vendorWorkspace->seller_content['name'] ?? '' }} — {{ translate('vendor_product_price') }}: {{ webCurrencyConverter($vendorWorkspace->seller_content['unit_price'] ?? 0) }}</p>
                        <p class="mb-1">{{ strip_tags($vendorWorkspace->seller_content['details'] ?? '') }}</p>
                        <p class="mb-0">{{ translate('save_editorial_copy_for_current_vendor_revision_first') }}</p>
                    </div>
                @endif
            @endif
            @include('admin-views.product.update._basic-setup')
            @include("admin-views.product.update._general-setup")
            @include("admin-views.product.update._pricing-others")
            {{-- Variations, video and SEO are not edited from this page; their current values are still submitted unchanged. --}}
            <div hidden>@include("admin-views.product.update._product-variation-setup")</div>
            <div class="row product-image-wrapper g-3 mt-0">
                @include("admin-views.product.update._additional-images")
                @if($product->product_type !== 'physical')
                @include("admin-views.product.update._digital-product-file")
                @endif
            </div>
            <div hidden>
            @include("admin-views.product.update._product-video")
            @include("admin-views.product.update._seo-section")
            </div>
            @include("admin-views.product.partials.ai-sidebar")

            <div class="d-flex justify-content-end flex-wrap gap-3 mt-3 mx-1 sigma-save-bar spe-save">
                <span class="spe-save__hint">راجع البيانات قبل النشر. التعديل بيظهر للعميل بعد الحفظ.</span>
                <button type="button" class="btn btn-primary btn-lg px-5 product-add-requirements-check">
                    @if(config('vendor_product_workspace.enabled') && $product->added_by === 'seller')
                        نشر بعد التعديل
                    @elseif($product->request_status == 2)
                        {{ translate('Edit_&_Approved') }}
                        @elseif($product->request_status == 0)
                        {{ translate('Edit_&_Approved') }}
                    @else
                        {{ translate(request('product-gallery') ? 'submit' : 'update') }}
                    @endif
                </button>
            </div>
        </form>

        @if(getActiveAIProviderConfigCache())
        <div class="floating-ai-button">
            <button type="button" class="btn btn-lg rounded-circle shadow-lg" data-bs-toggle="modal" data-bs-target="#aiAssistantModal"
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
                <span>{{ translate("AI_Assistant") }}</span>
            </div>
        </div>
        @endif
    </div>

    <span id="product-add-update-messages"
          data-are-you-sure="{{ translate('are_you_sure') }}"
          data-want-to-add="{{ translate('want_to_update_this_product') }} ?"
          data-yes-word="{{ translate('yes') }}"
          data-no-word="{{ translate('no') }}"
    ></span>
    <span id="message-product-added-successfully" data-text="{{ translate('product_update_successfully') }}"></span>
    <span id="message-enter-choice-values" data-text="{{ translate('enter_choice_values') }}"></span>
    <span id="message-click-to-upload" data-text="{{ translate('click_to_upload') }}"></span>
    <span id="message-drag-and-drop" data-text="{{ translate('Or_drag_and_drop') }}"></span>

    <span id="route-admin-products-sku-combination" data-url="{{ route('admin.products.sku-combination') }}"></span>
    <span id="route-admin-products-digital-variation-combination" data-url="{{ route('admin.products.digital-variation-combination') }}"></span>
    <span id="route-admin-products-digital-variation-file-delete" data-url="{{ route('admin.products.digital-variation-file-delete') }}"></span>
    <span id="image-path-of-product-upload-icon" data-path="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/product-upload-icon.svg') }}"></span>
    <span id="product-gallery-page" data-page="{{ request('product-gallery') ? 'product-gallery' : '' }}"></span>
@endsection

@push('script')
    <script>
        // Removing a saved image happens in place: no page reload, so unsaved edits are not lost.
        document.addEventListener('click', function (event) {
            var link = event.target.closest('a.remove_btn[href*="/products/delete-image"]');
            if (!link || link.dataset.busy) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            link.dataset.busy = '1';
            var say = function (ok, text) {
                if (window.toastMagic && toastMagic[ok ? 'success' : 'error']) toastMagic[ok ? 'success' : 'error'](text);
                else if (window.toastr) toastr[ok ? 'success' : 'error'](text);
            };
            fetch(link.href, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                .then(function (response) { return response.json().then(function (body) { return {ok: response.ok && body.success, body: body}; }); })
                .then(function (result) {
                    if (result.ok) {
                        var tile = link.closest('.upload-file');
                        if (tile) tile.remove();
                    } else { delete link.dataset.busy; }
                    say(result.ok, result.body.message || '');
                })
                .catch(function () { delete link.dataset.busy; say(false, 'تعذّر حذف الصورة. حاول مرة أخرى.'); });
        }, true);
    </script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor-init.js') }}?v={{ filemtime(public_path('assets/back-end/libs/quill-editor/quill-editor-init.js')) }}"></script>

    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/products/product-add-update-utils.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/products/product-add-update.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/products/product-add-update-ajax.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/products/product-add-colors-img.js') }}?v={{ filemtime(public_path('assets/backend/admin/js/products/product-add-colors-img.js')) }}"></script>

    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf-worker.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/multiple-document-upload.js') }}"></script>

    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/AI/products/product-title-autofill.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/AI/products/product-title-autofill.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/AI/products/product-description-autofill.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/AI/products/general-setup.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/AI/products/product-pricing.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/AI/products/product-variation-setup.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/AI/products/seo-section-auto-fill.js') }}"></script>

    <script>
        $(document).ready(function () {
            updateProductQuantity();
            setTimeout(function () {
                let category = $("#category_id").val();
                let sub_category = $("#sub-category-select").attr("data-id");
                let sub_sub_category = $("#sub-sub-category-select").attr("data-id");
                getRequestFunctionality('{{ route('admin.products.get-categories') }}?parent_id=' + category + '&sub_category=' + sub_category, 'sub-category-select', 'select');
                getRequestFunctionality('{{ route('admin.products.get-categories') }}?parent_id=' + sub_category + '&sub_category=' + sub_sub_category, 'sub-sub-category-select', 'select');
            }, 100)
        });

    </script>

    <script>
        $(document).on('click', '.remove-addition-image-for-product-gallery', function () {
            $(this).closest('.upload-file').remove();
        });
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

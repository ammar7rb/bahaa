@extends('layouts.admin.app')

@section('title', 'أسعار الشحن')

@section('content')
    @include('admin-views.partials._sigma-pages-style')
    <div class="content container-fluid sp-page" id="shipping-page" dir="rtl">
        @include('admin-views.shipping-method._egypt-zone-rates')

        <details class="sp-surface sp-disclose">
            <summary>
                <span>إعدادات شحن متقدمة<small>مين بيشحن، طرق الشحن القديمة، وتكلفة الشحن حسب القسم. نادرًا ما تحتاج تغيّرها.</small></span>
            </summary>
            <div class="sp-body">
                @include('admin-views.shipping-method._advanced-settings')
            </div>
        </details>
    </div>

    @include("layouts.admin.partials.offcanvas._shipping-method")

    <span id="order-wise-shipping-method-delete-content" data-sure="{{ 'متأكد إنك عايز تحذف طريقة الشحن دي؟' }}" data-text="{{ 'بعد الحذف، الطريقة دي مش هتظهر للعميل وهو بيختار الشحن' }}" data-confirm="أيوه احذف" data-cancel="إلغاء" aria-hidden="true"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/shipping-method.js') }}"></script>
@endpush

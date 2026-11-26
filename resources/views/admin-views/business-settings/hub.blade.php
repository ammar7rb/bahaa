@extends('layouts.admin.app')

@section('title', 'الإعدادات')

@section('content')
<main class="content container-fluid sigma-settings-hub" dir="rtl">
    <div class="page-header mb-4"><h1 class="page-header-title">الإعدادات</h1><p class="text-muted mb-0">إعدادات العمل وروابط أدوات الإدارة ذات الصلة</p></div>
    @php
        // الأجهزة الطبية والفئات والعلامات التجارية لها أماكنها في قائمة المنتجات فلا تتكرر هنا.
        $groups = [
            ['الشحن والتوصيل', 'fi fi-rr-truck-side', 'info', [
                ['إعداد الشحن', 'fi-rr-truck-side', 'admin.operations.shipping.index', 'business_settings'],
            ]],
            ['العملاء والمدفوعات', 'fi fi-rr-users', 'success', [
                ['سحب الأموال ومدد الصرف', 'fi-rr-hand-holding-usd', 'admin.customer-withdrawals.index', 'people'],
                ['الباقات الشهرية (عملاء وتجار)', 'fi-rr-box', 'admin.monthly-packages.index', 'people'],
                ['كلمات السر واستعادة الحسابات', 'fi-rr-key', 'admin.customer.password-recovery.index', 'people'],
            ]],
            ['الصفحة الرئيسية', 'fi fi-rr-home', 'warning', [
                ['أقسام الصفحة الرئيسية', 'fi-rr-apps', 'admin.operations.homepage-sections.index', 'catalog'],
            ]],
            ['الدفع والضريبة', 'fi fi-rr-credit-card', 'primary', [
                ['جهات استلام المحفظة وInstaPay', 'fi-rr-wallet', 'admin.third-party.offline-payment-method.index', 'payment_destinations_manage'],
                ['الضريبة ونسبة الشركة', 'fi-rr-percentage', 'admin.settings.rates.index', 'tax_manage|commission_manage'],
            ]],
            ['سحب أموال التجار', 'fi fi-rr-money-check-edit', 'success', [
                ['طلبات سحب التجار', 'fi-rr-hand-holding-usd', 'admin.vendors.withdraw_list', 'people'],
                ['طرق السحب المتاحة للتجار', 'fi-rr-bank', 'admin.vendors.withdraw-method.list', 'people'],
            ]],
            ['مستحقات التجار والغرامات', 'fi fi-rr-calendar-clock', 'warning', [
                ['مدد تسوية مستحقات التجار', 'fi-rr-calendar-clock', 'admin.business-settings.vendor-settings.settlement', 'business_settings'],
                ['غرامة إلغاء التاجر بعد القبول', 'fi-rr-settings-sliders', 'admin.operations.variable-rates.index', 'business_settings'],
            ]],

            ['المحتوى القانوني', 'fi fi-rr-document', 'warning', [
                ['الشروط والأحكام وسياسة الخصوصية', 'fi-rr-document-signed', 'admin.settings.legal', 'business_settings'],
            ]],
            ['التواصل والإعلانات', 'fi fi-rr-bell', 'danger', [
                ['مركز الدعم والتواصل', 'fi-rr-headset', 'admin.workspace.communication', 'people'],
                ['إرسال إشعارات إدارية', 'fi-rr-bell-ring', 'admin.settings.notifications.index', 'notification_broadcast'],
                ['لافتات الموقع', 'fi-rr-picture', 'admin.banner.list', 'marketing'],
                ['روابط التواصل الاجتماعي', 'fi-rr-share', 'admin.pages-and-media.social-media', 'business_settings'],
            ]],
            ['الأمان والتحليلات', 'fi fi-rr-shield-check', 'primary', [
                ['عدد مشاهدات منتجات التجار', 'fi-rr-eye', 'admin.settings.product-views.index', 'product_view_adjust'],
                ['سجل تغييرات الإعدادات', 'fi-rr-time-past', 'admin.settings.audit', 'business_settings'],
            ]],
        ];
    @endphp
    <div class="row g-3">
        @foreach($groups as [$title, $icon, $tone, $entries])
            @php
                $visible = collect($entries)->filter(fn ($e) => collect(explode('|', $e[3]))->contains(fn ($m) => \App\Utils\Helpers::module_permission_check($m)) && \Illuminate\Support\Facades\Route::has($e[2])
                    && ($e[2] !== 'admin.settings.account-security' || \App\Utils\Helpers::module_permission_check('customer_password_reset') || \App\Utils\Helpers::module_permission_check('vendor_password_reset')));
            @endphp
            @continue($visible->isEmpty())
            <section class="col-12 col-md-6 col-xl-4">
                <div class="card h-100 sigma-hub-card" data-tone="{{ $tone }}"><div class="card-body">
                    <h2 class="h5 mb-3 sigma-hub-title"><span class="sigma-hub-icon"><i class="{{ $icon }}" aria-hidden="true"></i></span> {{ $title }}</h2>
                    <div class="sigma-hub-list">
                        @foreach($visible as [$label, $entryIcon, $routeName])
                            <a class="sigma-hub-link" href="{{ route($routeName) }}"><span class="sigma-hub-link-icon"><i class="fi {{ $entryIcon }}" aria-hidden="true"></i></span><span class="sigma-hub-link-label">{{ $label }}</span><i class="fi fi-rr-angle-small-left sigma-hub-chevron" aria-hidden="true"></i></a>
                        @endforeach
                    </div>
                </div></div>
            </section>
        @endforeach
    </div>
</main>
@endsection

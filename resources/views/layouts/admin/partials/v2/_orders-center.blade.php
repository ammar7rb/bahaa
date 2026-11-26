@php
    $orderQueues = \App\Support\OrderCenterFilters::OPTIONS;
@endphp
<div class="v2-nav-item v2-has-children {{ Request::is('admin/orders/*') ? 'v2-is-active' : '' }}" data-item="orders-all">
    <a class="v2-nav-btn" href="{{ route('admin.orders.center') }}"><span class="v2-nav-label">مركز الطلبات</span></a>
    <div class="v2-nav-right"><span class="v2-nav-chev" aria-label="عرض أنواع الطلبات"><svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m7.5 5 5 5-5 5"/></svg></span></div>
</div>
<div class="v2-nav-children {{ Request::is('admin/orders/*') ? '' : 'v2-is-collapsed' }}" data-children-for="orders-all">
    @foreach($orderQueues as $key=>[$label,$icon])
    <a class="v2-nav-child {{ Request::routeIs('admin.orders.center') && \App\Support\OrderCenterFilters::normalize(request('queue')) === $key ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.center',['queue'=>$key]) }}"><i class="fi {{ $icon }}" aria-hidden="true"></i><span class="v2-nav-child-label">{{ $label }}</span></a>
    @endforeach
    <a class="v2-nav-child {{ Request::routeIs('admin.orders.cancellations') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.cancellations') }}"><i class="fi fi-rr-cross-circle" aria-hidden="true"></i><span class="v2-nav-child-label">تسوية الإلغاءات</span></a>
    @if(\App\Utils\Helpers::module_permission_check('people'))
    <a class="v2-nav-child {{ Request::routeIs('admin.orders.special.credit') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.special.credit') }}"><i class="fi fi-rr-credit-card" aria-hidden="true"></i><span class="v2-nav-child-label">طلبات حد الائتمان</span></a>
    @endif
    <a class="v2-nav-child {{ Request::routeIs('admin.orders.credit-devices') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.credit-devices') }}"><i class="fi fi-rr-comment-alt" aria-hidden="true"></i><span class="v2-nav-child-label">طلبات أجهزة الائتمان</span>@php($creditDevicesNew = \Illuminate\Support\Facades\Schema::hasTable('credit_requests') ? \App\Models\CreditRequest::where('status', 'submitted')->count() : 0)@if($creditDevicesNew > 0)<span class="badge badge-soft-danger ms-auto">{{ $creditDevicesNew }}</span>@endif</a>
    @if(\App\Utils\Helpers::module_permission_check('catalog') && \App\Utils\Helpers::module_permission_check('people'))
    <a class="v2-nav-child {{ Request::routeIs('admin.orders.special.inspections') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.special.inspections') }}"><i class="fi fi-rr-stethoscope" aria-hidden="true"></i><span class="v2-nav-child-label">فحص الأجهزة المتخصصة</span></a>
    <a class="v2-nav-child {{ Request::routeIs('admin.orders.special.device-purchases') ? 'v2-is-on' : '' }}" href="{{ route('admin.orders.special.device-purchases') }}"><i class="fi fi-rr-shopping-bag" aria-hidden="true"></i><span class="v2-nav-child-label">شراء الأجهزة المتخصصة</span></a>
    @endif
    <a class="v2-nav-child" href="{{ route('admin.orders.center') }}#order-services"><i class="fi fi-rr-apps" aria-hidden="true"></i><span class="v2-nav-child-label">خدمات الطلبات</span></a>
</div>

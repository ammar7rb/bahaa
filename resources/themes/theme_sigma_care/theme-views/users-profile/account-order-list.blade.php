@extends('theme-views.layouts.app')
@section('title', 'طلباتي | SIGMA')
@push('css_or_js')<link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-orders.css') }}?v=20261123">@endpush
@section('content')
@php $groupService = app(\App\Services\CustomerOrderGroupService::class); @endphp
@php $eligibility = app(\App\Services\CustomerPurchaseEligibilityService::class); @endphp
@php $paymentSummary = app(\App\Services\OrderPaymentSummaryService::class); @endphp
<main class="container py-4" dir="rtl"><div class="row g-3">
    @include('theme-views.partials._profile-aside')
    <section class="col-lg-9 customer-order-history">
        @if(session('customer_cancel_message'))<div class="alert alert-success">{{ session('customer_cancel_message') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        <header class="customer-orders-heading"><div><h1>طلباتي</h1><p>تابع مشترياتك وحالة كل طلب.</p></div><a href="{{ route('account-oder', ['show_order'=>$show_order, 'order_by'=>request('order_by') === 'asc' ? 'desc' : 'asc']) }}">{{ request('order_by') === 'asc' ? 'الأحدث أولًا' : 'الأقدم أولًا' }} ↕</a></header>
        <nav class="nav nav-pills gap-2 mb-3" aria-label="فئات الطلبات">
            @foreach(['ongoing' => orderUiText('customer.orders_active'), 'previous' => orderUiText('customer.orders_past')] as $category => $label)
                <a @class(['nav-link', 'active' => $show_order === $category])
                    @if($show_order === $category) aria-current="page" @endif
                    href="{{ route('account-oder', ['show_order' => $category, 'order_by' => request('order_by')]) }}">{{ $label }}</a>
            @endforeach
            <a class="nav-link" href="{{ route('customer.tracking.index') }}">{{ orderUiText('customer.orders_track') }}</a>
        </nav>
        @forelse($orders as $group)
            @php
                $order = $group->lead;
                $members = $group->orders;
                $groupStatus = $groupService->status($members);
                $state = $order->customer_checkout_operation_id ? $eligibility->orderPayload($order) : null;
                $details = $members->flatMap->details;
                $groupTotal = $members->sum(fn ($member) => \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $member)['totalAmount']);
                $payments = $members->map(fn ($member) => $paymentSummary->forCustomerDetails($member));
                $payment = $payments->first();
                $refunded = $payments->sum('refunded_amount');
                $orderClosed = $members->every(fn ($member) => in_array($member->order_status, ['canceled', 'failed', 'returned'], true));
                $customerStage = \App\Support\CustomerOrderStage::ofGroup($members, $groupStatus);
                $showHelp = $state && !$order->customer_eligible_at && !$orderClosed
                    && !in_array($state['stage'] ?? null, ['payment_under_review', 'waiting_for_package', 'waiting_for_suitable_package'], true)
                    && !in_array($groupStatus, ['delivered'], true);
            @endphp
            <article class="customer-order-card">
                @php
                    $paymentLabel = $refunded > 0
                        ? orderUiText('refund_amount_display', ['amount' => formatOrderMoney($refunded)])
                        : ($orderClosed ? ($payment['refund_pending'] ? orderUiText('canceled_refund_pending') : $customerStage['label']) : orderUiLabel('states', $payment['status']));
                    $paymentTone = in_array($payment['status'], ['paid', 'refunded', 'partially_refunded'], true) ? 'good' : ($payment['status'] === 'payment_rejected' ? 'danger' : 'waiting');
                    $waitingPackage = in_array($state['stage'] ?? null, ['waiting_for_package', 'waiting_for_suitable_package'], true);
                @endphp
                <header class="customer-order-band">
                    <div>
                        <time datetime="{{ $order->created_at?->toIso8601String() }}">{{ $order->created_at?->format('Y/m/d') }}</time>
                        <a href="{{ route('account-order-details',['id'=>$order->id]) }}"><strong>طلب <bdi dir="ltr">#{{ $order->id }}</bdi></strong></a>
                    </div>
                    <div class="customer-order-band__amount"><small>إجمالي الطلب</small><strong><bdi>{{ webCurrencyConverter(amount: $groupTotal) }}</bdi></strong></div>
                </header>
                <dl class="customer-order-facts">
                    <div><dt>حالة الطلب</dt><dd>{{ $customerStage['label'] }}</dd></div>
                    <div><dt>حالة الدفع</dt><dd><span class="customer-order-pill customer-order-pill--{{ $paymentTone }}">{{ $paymentLabel }}</span></dd></div>
                    @if($members->count() > 1)<div><dt>الشحنات</dt><dd>{{ $members->count() }} شحنات</dd></div>@endif
                </dl>
                @if($waitingPackage)
                    <div class="customer-order-warning"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i><span>يجب الاشتراك في باقة لاستكمال الطلب.</span><a href="{{ route('customer.subscription.index') }}">الباقات</a></div>
                @endif
                @if($customerStage['steps'])
                    <ol class="customer-order-stages list-unstyled" aria-label="مراحل الطلب">
                        @foreach($customerStage['steps'] as $step)
                            <li @class(['customer-order-stage', 'is-complete' => $step['done'] && !$step['current'], 'is-current' => $step['current']])
                                @if($step['current']) aria-current="step" @endif>{{ $step['label'] }}</li>
                        @endforeach
                    </ol>
                @endif
                <div class="customer-order-products">
                    @foreach($details->take(4) as $detail)
                        @php $snapshot = json_decode($detail->product_details ?? '{}',true) ?: []; @endphp
                        <div class="customer-order-product"><img src="{{ getStorageImages(path:$detail->productAllStatus?->thumbnail_full_url, type:'product') }}" alt="{{ $detail->productAllStatus?->name ?? ($snapshot['name'] ?? 'منتج') }}" loading="lazy" width="72" height="72"><div><strong>{{ $detail->productAllStatus?->name ?? ($snapshot['name'] ?? 'منتج') }}</strong><span>الكمية: {{ $detail->qty }} @if($detail->variant) · {{ $detail->variant }} @endif</span>@if($members->count() > 1)@php $linePart = $members->firstWhere('id', $detail->order_id); $lineTone = in_array($linePart?->order_status, ['delivered'], true) ? 'good' : (in_array($linePart?->order_status, ['canceled', 'failed', 'returned'], true) ? 'danger' : 'waiting'); @endphp<span class="customer-order-pill customer-order-pill--{{ $lineTone }}">{{ \App\Support\CustomerOrderStage::ofGroup(array_filter([$linePart]), $linePart?->order_status ?? 'pending')['label'] }}@if($linePart?->customer_cancel_request_status === 'pending') · طلب إلغاء قيد المراجعة@endif</span>@endif</div></div>
                    @endforeach
                    @if($details->count() > 4)<p>و{{ $details->count() - 4 }} منتجات أخرى</p>@endif
                </div>
                <footer><a class="customer-order-details" href="{{ route('account-order-details',['id'=>$order->id]) }}">تفاصيل الطلب ←</a>@include('customer-checkout.cancellation-request', ['groupOrders' => $members])</footer>
                @if($showHelp)
                    <div class="customer-order-help"><span>{{ $state['message'] }}</span>
                        @include('customer-checkout.next-action', ['purchaseState' => $state, 'actionClass' => ''])
                        @if($state['next_action'] === 'resubmit_payment_proof')<a href="{{ route('account-order-details',['id'=>$order->id]) }}">إعادة إرسال إثبات الدفع</a>@endif
                    </div>
                @endif
                @if($state['package_refund'] ?? null)<p class="customer-order-help">{{ $state['package_refund']['status'] === 'completed' ? 'تم تسجيل رد المبلغ.' : 'راجع تفاصيل الطلب لمعرفة حالة رد المبلغ.' }}</p>@endif
            </article>
        @empty<div class="customer-order-empty"><h2>ليس لديك طلبات بعد</h2><p>ستظهر مشترياتك هنا لتتابعها بسهولة.</p><a href="{{ route('products') }}">تصفح المنتجات ←</a></div>@endforelse
        {{ $orders->links() }}
    </section>
</div></main>
@endsection

@extends('layouts.admin.app')

@section('title', ($seller?->shop?->name ?: 'التاجر').' · الطلبات')

@section('content')
<?php
    $statusLabels = ['pending' => 'قيد المراجعة', 'confirmed' => 'تم التأكيد', 'processing' => 'جاري التجهيز', 'out_for_delivery' => 'جاري الشحن',
        'delivered' => 'تم التسليم', 'canceled' => 'ملغي', 'returned' => 'مرتجع', 'failed' => 'تعذّر التسليم'];
    $tones = ['pending' => 'warn', 'confirmed' => 'info', 'processing' => 'info', 'out_for_delivery' => 'info', 'delivered' => 'good',
        'canceled' => 'bad', 'returned' => 'bad', 'failed' => 'bad'];
    $counts = ['pending' => 'pending_order', 'confirmed' => 'confirmed_order', 'processing' => 'processing_order', 'out_for_delivery' => 'out_for_delivery_order',
        'delivered' => 'delivered_order', 'canceled' => 'canceled_order', 'returned' => 'returned_order', 'failed' => 'failed_order'];
    $current = (string) request('order_status');
    $tabUrl = fn ($status) => route('admin.vendors.view', array_filter(['id' => $seller->id, 'tab' => 'order', 'order_status' => $status, 'searchValue' => request('searchValue')]));
?>
<div class="content container-fluid vendor-profile-page" dir="rtl">
    @include('admin-views.vendor.profile._page-head', ['seller' => $seller, 'vendorTabActive' => 'order'])

    <nav class="vp-summary" aria-label="تصفية الطلبات حسب الحالة">
        <a href="{{ $tabUrl(null) }}" @class(['is-active' => $current === '']) @if($current === '') aria-current="page" @endif>الكل <strong>{{ array_sum($allOrdersInfo) }}</strong></a>
        @foreach($counts as $status => $key)
            @if(($allOrdersInfo[$key] ?? 0) > 0 || $current === $status)
                <a href="{{ $tabUrl($status) }}" @class(['is-active' => $current === $status]) @if($current === $status) aria-current="page" @endif>{{ $statusLabels[$status] }} <strong>{{ $allOrdersInfo[$key] }}</strong></a>
            @endif
        @endforeach
    </nav>

    <section class="directory-panel" aria-label="طلبات التاجر">
        <div class="directory-toolbar">
            <div class="directory-table-heading"><h2>الطلبات</h2><span>{{ number_format($orders->total()) }}</span></div>
            <div class="vp-search">
                <form method="get" action="{{ url()->current() }}" class="vp-search" role="search">
                    @if($current !== '')<input type="hidden" name="order_status" value="{{ $current }}">@endif
                    <input class="form-control" type="search" name="searchValue" value="{{ request('searchValue') }}" placeholder="رقم الطلب أو اسم العميل" aria-label="بحث في طلبات التاجر">
                    <button class="directory-button is-primary" type="submit"><i class="fi fi-rr-search" aria-hidden="true"></i>بحث</button>
                </form>
                <a class="directory-button" href="{{ route('admin.vendors.order-list-export', [$seller['id'], 'searchValue' => request('searchValue')]) }}"><i class="fi fi-rr-download" aria-hidden="true"></i>Excel</a>
            </div>
        </div>
        <div class="directory-scroll" tabindex="0" role="region" aria-label="جدول الطلبات">
            <table class="directory-table">
                <thead><tr><th scope="col">#</th><th scope="col">الطلب</th><th scope="col">التاريخ</th><th scope="col">العميل</th><th scope="col">الإجمالي</th><th scope="col">الحالة</th><th scope="col"><span class="sr-only">فتح</span></th></tr></thead>
                <tbody>
                @forelse($orders as $order)
                    @php($total = \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $order)['totalAmount'])
                    <tr>
                        <td class="directory-row-number">{{ $orders->firstItem() + $loop->index }}</td>
                        <td><a class="directory-reference" href="{{ route('admin.orders.details', $order->id) }}"><bdi>#{{ $order->id }}</bdi></a>@if($order->edited_status == 1)<div class="vp-muted mt-1">اتعدّل</div>@endif</td>
                        <td><bdi>{{ $order->created_at?->format('Y/m/d') }}</bdi><div class="vp-muted"><bdi>{{ $order->created_at?->format('H:i') }}</bdi></div></td>
                        <td>
                            @if($order->is_guest)<span>زائر</span>
                            @elseif($order->customer)
                                <a href="{{ route('admin.customer.accounts.index', ['page' => 'list', 'customer_id' => $order->customer_id]) }}">{{ trim($order->customer->f_name.' '.$order->customer->l_name) ?: 'عميل' }}</a>
                                <div class="vp-muted"><bdi>{{ $order->customer->phone }}</bdi></div>
                            @else<span class="vp-muted">حساب محذوف</span>@endif
                        </td>
                        <td><span class="vp-amount">{{ webCurrencyConverter(amount: $total) }}</span><div class="vp-muted">{{ $order->payment_status === 'paid' ? 'مدفوع' : 'غير مدفوع' }}</div></td>
                        <td><span class="vp-chip is-{{ $tones[$order->order_status] ?? 'info' }}">{{ $statusLabels[$order->order_status] ?? $order->order_status }}</span></td>
                        <td><a class="directory-button directory-icon-action" href="{{ route('admin.orders.details', $order->id) }}" title="فتح الطلب" aria-label="فتح الطلب {{ $order->id }}"><i class="fi fi-rr-eye" aria-hidden="true"></i></a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="directory-empty"><i class="fi fi-rr-shopping-cart" aria-hidden="true"></i><strong>مفيش طلبات هنا</strong><span>غيّر الحالة أو البحث.</span></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="directory-pagination"><div class="directory-page-size"><span>{{ $orders->firstItem() ?? 0 }}–{{ $orders->lastItem() ?? 0 }} / {{ number_format($orders->total()) }}</span></div>{{ $orders->links() }}</div>
    </section>
</div>
@endsection

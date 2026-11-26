@extends('layouts.admin.app')

@section('title', ($seller?->shop?->name ?: 'التاجر').' · المعاملات')

@section('content')
<?php
    $current = in_array(request('status'), ['disburse', 'hold'], true) ? request('status') : 'all';
    $tabs = ['all' => 'الكل', 'hold' => 'معلقة', 'disburse' => 'اتصرفت'];
    $methods = ['cash_on_delivery' => 'الدفع عند الاستلام', 'offline_payment' => 'تحويل يدوي', 'pay_by_wallet' => 'رصيد المحفظة',
        'purchase_wallet' => 'رصيد المحفظة', 'wallet' => 'رصيد المحفظة', 'digital_payment' => 'دفع إلكتروني'];
?>
<div class="content container-fluid vendor-profile-page" dir="rtl">
    @include('admin-views.vendor.profile._page-head', ['seller' => $seller, 'vendorTabActive' => 'transaction'])

    <nav class="vp-summary" aria-label="حالة المعاملات">
        @foreach($tabs as $value => $label)
            <a href="{{ route('admin.vendors.view', array_filter(['id' => $seller->id, 'tab' => 'transaction', 'status' => $value === 'all' ? null : $value, 'searchValue' => request('searchValue')])) }}"
               @class(['is-active' => $current === $value]) @if($current === $value) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <section class="directory-panel" aria-label="معاملات التاجر">
        <div class="directory-toolbar">
            <div class="directory-table-heading"><h2>المعاملات</h2><span>{{ number_format($transactions->total()) }}</span></div>
            <form method="get" action="{{ url()->current() }}" class="vp-search" role="search">
                @if($current !== 'all')<input type="hidden" name="status" value="{{ $current }}">@endif
                <input class="form-control" type="search" name="searchValue" value="{{ request('searchValue') }}" placeholder="رقم الطلب أو رقم المعاملة" aria-label="بحث في المعاملات">
                <button class="directory-button is-primary" type="submit"><i class="fi fi-rr-search" aria-hidden="true"></i>بحث</button>
            </form>
        </div>
        <div class="directory-scroll" tabindex="0" role="region" aria-label="جدول المعاملات">
            <table class="directory-table">
                <thead><tr><th scope="col">#</th><th scope="col">الطلب</th><th scope="col">العميل</th><th scope="col">رقم المعاملة</th><th scope="col">قيمة الطلب</th><th scope="col">نصيب التاجر</th><th scope="col">نسبة الشركة</th><th scope="col">طريقة الدفع</th><th scope="col">الحالة</th></tr></thead>
                <tbody>
                @forelse($transactions as $transaction)
                    @php($order = $transaction->order)
                    <tr>
                        <td class="directory-row-number">{{ $transactions->firstItem() + $loop->index }}</td>
                        <td><a class="directory-reference" href="{{ route('admin.orders.details', $transaction->order_id) }}"><bdi>#{{ $transaction->order_id }}</bdi></a></td>
                        <td>{{ $order?->is_guest ? 'زائر' : ($order?->customer ? trim($order->customer->f_name.' '.$order->customer->l_name) : 'حساب محذوف') }}</td>
                        <td><bdi class="vp-muted">{{ $transaction->transaction_id ?: '—' }}</bdi></td>
                        <td><span class="vp-amount">{{ webCurrencyConverter(amount: (float) $transaction->order_amount) }}</span></td>
                        <td><span class="vp-amount">{{ webCurrencyConverter(amount: (float) $transaction->seller_amount) }}</span></td>
                        <td><span class="vp-amount">{{ webCurrencyConverter(amount: (float) $transaction->admin_commission) }}</span></td>
                        <td>{{ $methods[$transaction->payment_method] ?? \App\Support\AccountRecordLabels::detail($transaction->payment_method) }}</td>
                        <td><span class="vp-chip {{ $transaction->status === 'disburse' ? 'is-good' : 'is-warn' }}">{{ $transaction->status === 'disburse' ? 'اتصرفت' : 'معلقة' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="directory-empty"><i class="fi fi-rr-receipt" aria-hidden="true"></i><strong>مفيش معاملات هنا</strong><span>المعاملات بتظهر بعد تسليم طلبات التاجر.</span></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="directory-pagination"><div class="directory-page-size"><span>{{ $transactions->firstItem() ?? 0 }}–{{ $transactions->lastItem() ?? 0 }} / {{ number_format($transactions->total()) }}</span></div>{{ $transactions->links() }}</div>
    </section>
</div>
@endsection

@extends('layouts.admin.app')
@section('title', $purchaseQueue ? 'شراء الأجهزة المتخصصة' : 'فحص الأجهزة المتخصصة')
@section('content')
<div class="content container-fluid sq-page" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <h1 class="page-header-title mb-1">{{ $purchaseQueue ? 'طلبات شراء الأجهزة المتخصصة' : 'طلبات فحص الأجهزة المتخصصة' }}</h1>
            <p class="text-muted mb-0">{{ $purchaseQueue ? 'العملاء اللي استلموا التقرير الفني وطلبوا شراء الجهاز. التواصل معاهم بالرسائل.' : 'أكّد دفع رسوم الفحص، وبعدها ابعت التقرير الفني (Word أو PDF أو صورة) في رسائل العميل.' }}</p>
        </div>
        <a href="{{ route($purchaseQueue ? 'admin.orders.special.inspections' : 'admin.orders.special.device-purchases') }}" class="btn btn-outline-primary btn-sm">{{ $purchaseQueue ? 'طلبات الفحص' : 'طلبات الشراء' }}</a>
    </div>
    @if(session('success') || session('operations_success'))<div class="alert alert-success" role="status">{{ session('success') ?? session('operations_success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form method="get" class="card card-body mb-3"><div class="d-flex gap-2"><input name="q" value="{{ request('q') }}" class="form-control" maxlength="100" placeholder="الجهاز أو هاتف العميل" aria-label="بحث"><button class="btn btn-primary">بحث</button></div></form>
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0 sq-table">
        <thead><tr><th>الطلب والجهاز</th><th>العميل</th><th>{{ $purchaseQueue ? 'سعر الجهاز' : 'رسوم الفحص' }}</th><th>المرحلة</th><th>الإجراء</th></tr></thead>
        <tbody>
        @forelse($inquiries as $inquiry)
            @php($purchase = $inquiry->reportPurchase)
            @php($device = $inquiry->device)
            {{-- Every step with its time, newest first. --}}
            @php($timeline = collect([
                ['at' => $purchase->created_at, 'text' => 'العميل دفع رسوم الفحص '.webCurrencyConverter($purchase->amount).' من محفظته'],
                ['at' => $purchase->confirmed_at, 'text' => 'الإدارة أكدت الدفع والجهاز اتضاف لسلة العميل (جاري إعداد التقرير)'],
                ['at' => $purchase->report_sent_at, 'text' => 'التقرير الفني اتبعت في رسائل العميل'],
                ['at' => $purchase->purchase_requested_at, 'text' => 'العميل طلب شراء الجهاز'],
                ['at' => $purchase->report_hidden_at, 'text' => 'الإدارة شالت التقرير من رسائل العميل'],
                ['at' => $purchase->cart_removed_at, 'text' => 'الإدارة شالت الجهاز من سلة العميل'],
            ])->filter(fn ($step) => $step['at'])->sortByDesc(fn ($step) => $step['at']->getTimestamp())->values())
            <tr>
                <td>
                    <a class="fw-bold" href="{{ route('admin.operations.medical-devices.inquiry', $inquiry) }}">#{{ $inquiry->id }} · {{ $inquiry->device_name }}</a>
                    <div class="small text-muted"><bdi>{{ $inquiry->created_at?->format('Y-m-d H:i') }}</bdi></div>
                    @if($device)<a class="small" href="{{ route('admin.operations.medical-devices.edit', $device->id) }}">تفاصيل الجهاز</a>@endif
                </td>
                <td>
                    @if($inquiry->customer)<a href="{{ route('admin.customer.view', $inquiry->customer_id) }}">{{ trim($inquiry->customer->f_name.' '.$inquiry->customer->l_name) ?: 'عميل #'.$inquiry->customer_id }}</a>@else<span class="text-muted">عميل محذوف</span>@endif
                    <div class="small"><bdi>{{ $inquiry->customer?->phone }}</bdi></div>
                </td>
                <td><bdi>{{ webCurrencyConverter($purchaseQueue ? ($device?->price ?? 0) : $purchase->amount) }}</bdi></td>
                <td>
                    @if($purchase->purchase_requested_at)<span class="co-tag is-info">طلب شراء</span>
                    @elseif($purchase->report_hidden_at)<span class="co-tag is-bad">التقرير اتشال من الرسائل</span>
                    @elseif($purchase->report_sent_at)<span class="co-tag is-good">التقرير اتبعت</span>
                    @elseif($purchase->confirmed_at)<span class="co-tag is-warn">جاري إعداد التقرير</span>
                    @else<span class="co-tag is-warn">بانتظار مراجعة الدفع</span>@endif
                    @if($purchase->cart_removed_at)<div class="small text-muted">اتشال من السلة</div>@endif
                    <details class="sq-timeline"><summary>السجل الزمني ({{ $timeline->count() }})</summary>
                        <ol>@foreach($timeline as $step)<li><bdi>{{ $step['at']->format('Y-m-d H:i') }}</bdi> · {{ $step['text'] }}</li>@endforeach</ol>
                    </details>
                </td>
                <td>
                    <div class="sq-actions">
                        @if(!$purchaseQueue && !$purchase->confirmed_at)
                            <form method="post" action="{{ route('admin.orders.special.confirm-inspection', $purchase) }}" data-confirm-title="تأكيد الدفع" data-confirm-message="هيوصل للعميل تأكيد الدفع، والجهاز هيتضاف لسلته ومش هيقدر يشيله. متأكد؟" data-confirm-ok="تأكيد">@csrf<button class="btn btn-primary btn-sm">تأكيد الدفع</button></form>
                        @endif
                        @if(!$purchaseQueue && $purchase->confirmed_at && !$purchase->report_sent_at)
                            <form method="post" action="{{ route('admin.operations.medical-devices.report', $inquiry) }}" enctype="multipart/form-data" class="sq-report" data-confirm-title="إرسال التقرير الفني" data-confirm-message="التقرير هيتبعت في رسائل العميل ومش هيقدر يمسحه. متأكد؟" data-confirm-ok="إرسال">
                                @csrf
                                <input type="file" name="report" class="form-control form-control-sm" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp" aria-label="ملف التقرير الفني">
                                <button class="btn btn-primary btn-sm">إرسال التقرير</button>
                            </form>
                        @endif
                        @if($inquiry->support_ticket_id)<a href="{{ route('admin.support-ticket.singleTicket', $inquiry->support_ticket_id) }}" class="btn btn-outline-primary btn-sm">مراسلة العميل</a>@endif
                        @if($purchase->confirmed_at && !$purchase->cart_removed_at)
                            <form method="post" action="{{ route('admin.orders.special.remove-inspection-cart', $purchase) }}" data-confirm-title="إزالة من السلة" data-confirm-message="الجهاز هيتشال من سلة العميل، وسجل الفحص والدفع هيفضل محفوظ. متأكد؟" data-confirm-ok="إزالة">@csrf<button class="btn btn-outline-danger btn-sm">إزالة من السلة</button></form>
                        @endif
                        @if($purchase->report_sent_at && !$purchase->report_hidden_at)
                            <form method="post" action="{{ route('admin.orders.special.hide-inspection-report', $purchase) }}" data-confirm-title="إزالة التقرير" data-confirm-message="التقرير هيتشال من رسائل العميل، والسجل الإداري هيفضل محفوظ. متأكد؟" data-confirm-ok="إزالة">@csrf<button class="btn btn-outline-danger btn-sm">إزالة التقرير</button></form>
                        @endif
                    </div>
                </td>
            </tr>
        @empty<tr><td colspan="5" class="text-center p-5 text-muted">لا توجد طلبات في هذه القائمة.</td></tr>@endforelse
        </tbody>
    </table></div><div class="card-footer">{{ $inquiries->links() }}</div></div>
</div>
@endsection
@push('css_or_js')
<style>
.sq-page .sq-table td{font-size:13px;vertical-align:top}
.sq-page .sq-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:flex-start}
.sq-page .sq-actions form{margin:0}
.sq-page .sq-report{display:flex;flex-wrap:wrap;gap:6px;max-width:320px}
.sq-page .sq-report input{min-width:0;flex:1}
.sq-page .sq-timeline{margin-top:6px;font-size:12px}
.sq-page .sq-timeline summary{cursor:pointer;color:#2563eb;font-weight:600}
.sq-page .sq-timeline ol{margin:6px 0 0;padding-inline-start:18px;color:var(--bs-secondary-color,#5b6b80)}
.sq-page .sq-timeline li+li{margin-top:3px}
.co-tag{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:50px;font-size:11px;font-weight:700;background:rgba(100,116,139,.14);color:inherit;white-space:nowrap}
.co-tag.is-good{background:rgba(22,163,74,.14);color:#16a34a}.co-tag.is-warn{background:rgba(234,179,8,.16);color:#b98500}.co-tag.is-bad{background:rgba(220,38,38,.14);color:#dc2626}.co-tag.is-info{background:rgba(37,99,235,.14);color:#3b82f6}
</style>
@endpush

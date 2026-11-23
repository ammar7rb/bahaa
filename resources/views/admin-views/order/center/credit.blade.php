@extends('layouts.admin.app')
@section('title', 'طلبات الائتمان')
@section('content')
<div class="content container-fluid sq-page" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <h1 class="page-header-title mb-1">طلبات الائتمان</h1>
            <p class="text-muted mb-0">طلبات العملاء من صفحات «اشترِ الآن وادفع لاحقًا». الرد بيوصل للعميل كرسالة.</p>
        </div>
        <a href="{{ route('admin.orders.center') }}" class="btn btn-outline-primary btn-sm">مركز الطلبات</a>
    </div>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form method="get" class="card card-body mb-3"><div class="d-flex gap-2"><input name="q" value="{{ request('q') }}" class="form-control" maxlength="100" placeholder="اسم العميل أو هاتفه" aria-label="بحث"><button class="btn btn-primary">بحث</button></div></form>
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0 sq-table">
        <thead><tr><th>الطلب</th><th>العميل</th><th>الحالة والقرار</th><th>الرد</th></tr></thead>
        <tbody>
        @forelse($tickets as $ticket)
            @php($decisionLabel = ['approved' => 'مقبول', 'rejected' => 'مرفوض', 'needs_information' => 'مطلوب استكمال'][$ticket->review_status] ?? null)
            {{-- The request and every message after it, newest first. --}}
            @php($timeline = $ticket->conversations->map(fn ($message) => ['at' => $message->created_at, 'text' => ($message->admin_message ? 'الإدارة: '.$message->admin_message : 'العميل: '.$message->customer_message)])
                ->push(['at' => $ticket->created_at, 'text' => 'العميل طلب تفعيل «اشترِ الآن وادفع لاحقًا»'])
                ->filter(fn ($step) => $step['at'])->sortByDesc(fn ($step) => $step['at']->getTimestamp())->values())
            <tr>
                <td>#{{ $ticket->id }}<div class="small text-muted"><bdi>{{ $ticket->created_at?->format('Y-m-d H:i') }}</bdi></div></td>
                <td>
                    @if($ticket->customer)<a href="{{ route('admin.customer.view', $ticket->customer_id) }}">{{ trim($ticket->customer->f_name.' '.$ticket->customer->l_name) ?: 'عميل #'.$ticket->customer_id }}</a>@else<span class="text-muted">عميل محذوف</span>@endif
                    <div class="small"><bdi>{{ $ticket->customer?->phone }}</bdi></div>
                </td>
                <td>
                    <span class="co-tag {{ ['approved' => 'is-good', 'rejected' => 'is-bad'][$ticket->review_status] ?? 'is-warn' }}">{{ $decisionLabel ?? 'بانتظار قرار' }}</span>
                    @if($ticket->reviewed_at)<div class="small text-muted"><bdi>{{ $ticket->reviewed_at->format('Y-m-d H:i') }}</bdi></div>@endif
                    <details class="sq-timeline"><summary>السجل الزمني ({{ $timeline->count() }})</summary>
                        <ol>@foreach($timeline as $step)<li><bdi>{{ $step['at']->format('Y-m-d H:i') }}</bdi> · {{ \Illuminate\Support\Str::limit((string) $step['text'], 160) }}</li>@endforeach</ol>
                    </details>
                </td>
                <td>
                    @if($ticket->reviewed_at)<div class="small mb-2">{{ $ticket->review_note }}</div>@endif
                    @if(!$ticket->reviewed_at || $ticket->review_status === 'needs_information')
                        <form method="post" action="{{ route('admin.orders.special.credit-decision', $ticket->id) }}" class="sq-reply" data-confirm-title="إرسال الرد" data-confirm-message="الرسالة هتوصل للعميل والقرار هيتسجل. متأكد؟" data-confirm-ok="إرسال">
                            @csrf
                            <select name="decision" class="form-control form-control-sm" required aria-label="القرار"><option value="approved">مقبول</option><option value="rejected">مرفوض</option><option value="needs_information">مطلوب استكمال</option></select>
                            <textarea name="message" class="form-control form-control-sm" rows="2" maxlength="2000" required placeholder="رسالة الرد للعميل" aria-label="رسالة الرد"></textarea>
                            <button class="btn btn-primary btn-sm">إرسال الرد</button>
                        </form>
                    @endif
                    <a href="{{ route('admin.support-ticket.singleTicket', $ticket->id) }}" class="small">فتح المحادثة</a>
                </td>
            </tr>
        @empty<tr><td colspan="4" class="text-center p-5 text-muted">لا توجد طلبات ائتمان.</td></tr>@endforelse
        </tbody>
    </table></div><div class="card-footer">{{ $tickets->links() }}</div></div>
</div>
@endsection
@push('css_or_js')
<style>
.sq-page .sq-table td{font-size:13px;vertical-align:top}
.sq-page .sq-reply{display:flex;flex-direction:column;gap:6px;max-width:340px;margin-bottom:6px}
.sq-page .sq-timeline{margin-top:6px;font-size:12px;max-width:420px}
.sq-page .sq-timeline summary{cursor:pointer;color:#2563eb;font-weight:600}
.sq-page .sq-timeline ol{margin:6px 0 0;padding-inline-start:18px;color:var(--bs-secondary-color,#5b6b80)}
.sq-page .sq-timeline li+li{margin-top:3px}
.co-tag{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:50px;font-size:11px;font-weight:700;background:rgba(100,116,139,.14);color:inherit;white-space:nowrap}
.co-tag.is-good{background:rgba(22,163,74,.14);color:#16a34a}.co-tag.is-warn{background:rgba(234,179,8,.16);color:#b98500}.co-tag.is-bad{background:rgba(220,38,38,.14);color:#dc2626}
</style>
@endpush

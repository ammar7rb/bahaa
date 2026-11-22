@extends('layouts.admin.app')
@section('title', 'مديونيات إلغاء التجار')
@section('content')
<div class="content container-fluid" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><h1 class="page-header-title mb-1">مديونيات إلغاء التجار</h1><p class="text-muted mb-0">رسوم إلغاء التجار التي لم تُخصم من رصيدهم وسُجّلت عليهم كمديونية.</p></div>
        <nav class="oc-tabs" aria-label="أقسام الإلغاءات"><a href="{{ route('admin.orders.cancellations') }}">الإلغاءات</a><a class="is-on" aria-current="page" href="{{ route('admin.orders.cancellations.seller-debts') }}">مديونيات التجار</a></nav></div>
    <style>.oc-tabs{display:inline-flex;gap:4px;padding:4px;border-radius:12px;background:#e9eef6}.oc-tabs a{padding:8px 16px;border-radius:9px;color:#5d6f88;font-weight:700;font-size:14px;text-decoration:none}.oc-tabs a.is-on{background:#fff;color:#1a428a;box-shadow:0 2px 6px rgba(23,41,66,.1)}[data-bs-theme="dark"] .oc-tabs{background:#1c2738}[data-bs-theme="dark"] .oc-tabs a.is-on{background:#162131;color:#cfe0fb}</style>
    <form method="get" class="card card-body mb-3"><div class="d-flex gap-2"><input name="seller_id" type="number" min="1" value="{{ request('seller_id') }}" class="form-control" placeholder="رقم التاجر"><button class="btn btn-primary">بحث</button></div></form>
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>التاجر</th><th>الطلب والحصة</th><th>رسوم الإلغاء</th><th>خُصم من المتاح</th><th>المديونية</th><th>السبب والتاريخ</th></tr></thead><tbody>
    @forelse($debts as $debt)
        <tr><td>{{ $sellers->get($debt->seller_id)?->shop?->name ?? '#'.$debt->seller_id }}</td><td><a href="{{ route('admin.orders.details', $debt->order_id) }}">#{{ $debt->order_id }}</a> · #{{ $debt->order_work_item_id }}</td><td>{{ webCurrencyConverter($debt->fee_amount) }}</td><td>{{ webCurrencyConverter($debt->seller_debited_amount) }}</td><td><strong>{{ webCurrencyConverter($debt->seller_debt_amount) }}</strong></td><td>{{ $debt->reason }}<div class="small text-muted">{{ $debt->created_at }}</div></td></tr>
    @empty<tr><td colspan="6" class="text-center p-5">لا توجد مديونيات إلغاء مسجلة.</td></tr>@endforelse
    </tbody></table></div><div class="card-footer">{{ $debts->links() }}</div></div>
</div>
@endsection

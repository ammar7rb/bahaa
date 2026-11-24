@extends('layouts.admin.app')
@section('title', 'سحب الأموال ومدد الصرف')
@section('content')
@include('admin-views.partials._sigma-pages-style')
@php
    $statusNames = ['pending' => 'مستني اعتمادك', 'approved' => 'معتمد ومستني الصرف', 'completed' => 'اتصرف', 'rejected' => 'مرفوض ورجع للمحفظة'];
    $statusTone = ['pending' => 'is-warn', 'approved' => 'is-info', 'completed' => 'is-ok', 'rejected' => 'is-bad'];
    $canEdit = \App\Utils\Helpers::module_permission_check('business_settings');
@endphp
<main class="content container-fluid sp-page" id="withdrawals-page" dir="rtl">
    <div class="sp-head">
        <div>
            <h1 class="d-flex align-items-center gap-2">سحب الأموال ومدد الصرف
                <span class="sp-help">
                    <button type="button" class="sp-help-btn" aria-label="طلب سحب العميل بيمشي إزاي" aria-describedby="withdrawal-help">?</button>
                    <span class="sp-help-panel" role="tooltip" id="withdrawal-help">
                        <strong class="d-block mb-2">طلب سحب العميل بيمشي إزاي</strong>
                        <ul class="sp-explain">
                                        <li><i class="fi fi-rr-wallet" aria-hidden="true"></i><span><strong>العميل بيطلب السحب:</strong> المبلغ بيتحجز من محفظته فورًا، والرسوم بتتحسب بالنسبة الحالية وبتتثبت على الطلب ده حتى لو غيّرت النسبة بعدين.</span></li>
                                        <li><i class="fi fi-rr-check" aria-hidden="true"></i><span><strong>أنت بتعتمد الطلب:</strong> بيتحدد ميعاد الصرف بعد <strong data-mirror="days">{{ $withdrawalDays }}</strong> يوم من الاعتماد، والعميل بيوصله إشعار بالميعاد.</span></li>
                                        <li><i class="fi fi-rr-bank" aria-hidden="true"></i><span><strong>لما الميعاد ييجي:</strong> بتحوّل للعميل الصافي (المبلغ ناقص الرسوم) وتكتب رقم التحويل. قبل الميعاد السيستم مش هيسمح بتسجيل الصرف.</span></li>
                                        <li><i class="fi fi-rr-undo" aria-hidden="true"></i><span><strong>لو رفضت:</strong> في أي وقت قبل الصرف، المبلغ كله بيرجع لمحفظة العميل من غير رسوم.</span></li>
                                    </ul>
                    </span>
                </span>
            </h1>
            <p>هنا بتحدد الرسوم اللي بتتخصم لما العميل يسحب فلوس من محفظته، والمدة اللي بعدها الفلوس بتتصرف للعميل وللتاجر، وبتراجع طلبات سحب العملاء.</p>
        </div>
        <div class="sp-facts">
            <span class="sp-fact is-warn"><strong>{{ (int) ($counts['pending']->total ?? 0) }}</strong> مستني اعتمادك</span>
            <span class="sp-fact"><strong>{{ (int) ($counts['approved']->total ?? 0) }}</strong> معتمد</span>
            <span class="sp-fact is-ok"><strong>{{ $dueCount }}</strong> جه ميعاد صرفه</span>
        </div>
    </div>

    @if(session('success'))<div role="status" class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div role="alert" class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @if($canEdit)
    <form class="sp-surface" method="post" action="{{ route('admin.customer-withdrawals.settings') }}" data-withdrawal-settings>
        @csrf
        <header><div><h2>الرسوم والمدد</h2><p>العميل والتاجر بيشوفوا المدة دي وهما بيطلبوا السحب.</p></div></header>
        <div class="sp-body">
            <h3 class="h6 fw-bold mb-3">العملاء</h3>
            <div class="sp-fields">
                <label class="sp-field" for="withdrawal-percent">رسوم السحب
                    <span class="sp-unit"><input class="form-control" id="withdrawal-percent" name="fee_percent" type="number" min="0" max="100" step="0.01" value="{{ old('fee_percent', $feePercent) }}" required data-fee><span aria-hidden="true">%</span></span>
                    <small data-fee-example></small>
                </label>
                <label class="sp-field" for="withdrawal-days">ميعاد الصرف بعد الاعتماد
                    <span class="sp-unit"><input class="form-control" id="withdrawal-days" name="days" type="number" min="15" max="30" value="{{ old('days', $withdrawalDays) }}" required data-days><span aria-hidden="true">يوم</span></span>
                    <small>من 15 لـ 30 يوم.</small>
                </label>
            </div>
        </div>
        <div class="sp-body">
            <h3 class="h6 fw-bold mb-3">التجار</h3>
            <div class="sp-fields">
                <label class="sp-field" for="seller-sales-days">صرف فلوس المبيعات
                    <span class="sp-unit"><input class="form-control" id="seller-sales-days" name="seller_sales_days" type="number" min="1" max="30" value="{{ old('seller_sales_days', $sellerSalesDays) }}" required><span aria-hidden="true">يوم</span></span>
                    <small>لما التاجر يطلب سحب أرباح مبيعاته وتعتمده، بيتصرف بعد المدة دي. من 1 لـ 30 يوم.</small>
                </label>
                <label class="sp-field" for="seller-operating-days">استرداد رصيد المدفوعات
                    <span class="sp-unit"><input class="form-control" id="seller-operating-days" name="seller_operating_days" type="number" min="15" max="30" value="{{ old('seller_operating_days', $sellerOperatingDays) }}" required><span aria-hidden="true">يوم</span></span>
                    <small>الرصيد اللي التاجر شحنه عشان يدفع منه الباقات والإعلانات، لو طلب يسترده. من 15 لـ 30 يوم.</small>
                </label>
            </div>
            <p class="sp-hint mt-3">طلبات التجار نفسها بتتراجع من <a href="{{ route('admin.seller-payouts.index') }}">صرف أموال التجار</a>، ومدة تسوية المبيعات قبل ما تبقى قابلة للسحب من <a href="{{ route('admin.business-settings.vendor-settings.settlement') }}">مدد التسوية</a>.</p>
            <div class="sp-actions"><button class="btn btn-primary" type="submit">حفظ الرسوم والمدد</button></div>
        </div>
    </form>
    @endif

    <section class="sp-surface">
        <header>
            <div><h2>طلبات سحب العملاء</h2></div>
            <nav class="sp-seg" aria-label="فلترة الطلبات">
                <a href="{{ route('admin.customer-withdrawals.index') }}" class="text-decoration-none"><span @if(!$status) style="background:var(--sp-surface);color:var(--sp-express)" aria-current="page" @endif>الكل</span></a>
                @foreach($statusNames as $key => $name)
                    <a href="{{ route('admin.customer-withdrawals.index', ['status' => $key]) }}" class="text-decoration-none"><span @if($status === $key) style="background:var(--sp-surface);color:var(--sp-express)" aria-current="page" @endif>{{ $name }} ({{ (int) ($counts[$key]->total ?? 0) }})</span></a>
                @endforeach
            </nav>
        </header>
        <div class="sp-table-wrap">
            <table class="sp-table">
                <thead><tr><th>الطلب والعميل</th><th>المبلغ</th><th>الحالة</th><th>المطلوب منك</th></tr></thead>
                <tbody>
                @forelse($withdrawals as $row)
                    <tr>
                        <td style="min-width:190px">
                            <div class="sp-cell-title">#{{ $row->id }} · {{ trim($row->f_name.' '.$row->l_name) ?: 'عميل' }}</div>
                            <div class="sp-cell-sub"><bdi>{{ $row->phone }}</bdi> · {{ \App\Services\AdministrativeReferenceService::format('customer', $row->customer_id) }}</div>
                            <div class="sp-cell-sub">{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('Y-m-d H:i') }}</div>
                        </td>
                        <td style="min-width:170px">
                            <div class="sp-num">{{ webCurrencyConverter($row->net_amount) }} <small class="text-muted fw-normal">صافي</small></div>
                            <div class="sp-cell-sub">طلب {{ webCurrencyConverter($row->amount) }} − رسوم {{ (float) $row->fee_percent }}% ({{ webCurrencyConverter($row->fee_amount) }})</div>
                        </td>
                        <td style="min-width:170px">
                            <span class="sp-badge {{ $statusTone[$row->status] ?? '' }}">{{ $statusNames[$row->status] ?? $row->status }}</span>
                            @if($row->due_at && $row->status === 'approved')<div class="sp-cell-sub mt-1">ميعاد الصرف {{ \Illuminate\Support\Carbon::parse($row->due_at)->format('Y-m-d') }}</div>@endif
                            @if($row->reference)<div class="sp-cell-sub mt-1">رقم التحويل <bdi>{{ $row->reference }}</bdi></div>@endif
                            @if($row->admin_note)<div class="sp-cell-sub mt-1">{{ $row->admin_note }}</div>@endif
                        </td>
                        <td style="min-width:300px">
                            @if(in_array($row->status, ['pending', 'approved'], true))
                                @php
                                    $isDue = $row->status === 'approved' && $row->due_at && now()->gte(\Illuminate\Support\Carbon::parse($row->due_at));
                                @endphp
                                <form method="post" action="{{ route('admin.customer-withdrawals.review', $row->id) }}" class="d-grid gap-2">
                                    @csrf
                                    @if($row->status === 'approved')
                                        <input class="form-control form-control-sm" name="reference" maxlength="191" placeholder="رقم التحويل بعد ما تحوّل للعميل" aria-label="رقم التحويل للطلب {{ $row->id }}">
                                    @endif
                                    <input class="form-control form-control-sm" name="note" maxlength="1000" placeholder="ملاحظة (مطلوبة لو هترفض)" aria-label="ملاحظة للطلب {{ $row->id }}">
                                    <div class="d-flex flex-wrap gap-2">
                                        @if($row->status === 'pending')
                                            <button class="btn btn-sm btn-success" name="decision" value="approve">اعتماد</button>
                                        @else
                                            <button class="btn btn-sm btn-primary" name="decision" value="complete" @disabled(!$isDue) title="{{ $isDue ? '' : 'لسه ميعاد الصرف ماجاش' }}">تسجيل إنه اتصرف</button>
                                        @endif
                                        <button class="btn btn-sm btn-outline-danger" name="decision" value="reject">رفض ورجوع المبلغ</button>
                                    </div>
                                </form>
                            @else
                                <span class="sp-cell-sub">مفيش حاجة مطلوبة.</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="sp-empty"><i class="fi fi-rr-wallet" aria-hidden="true"></i>مفيش طلبات سحب {{ $status ? 'بالحالة دي' : 'لسه' }}.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($withdrawals->hasPages())<div class="sp-body">{{ $withdrawals->links() }}</div>@endif
    </section>
</main>
@endsection
@push('script')
<script>
(function () {
    var form = document.querySelector('#withdrawals-page [data-withdrawal-settings]');
    if (!form) return;
    var fee = form.querySelector('[data-fee]'), example = form.querySelector('[data-fee-example]');
    var days = form.querySelector('[data-days]'), mirror = document.querySelector('#withdrawals-page [data-mirror="days"]');
    function render() {
        var p = Math.min(100, Math.max(0, parseFloat(fee.value) || 0));
        example.textContent = 'مثال: لو العميل سحب 1000 ج.م، هيوصله ' + (1000 - 1000 * p / 100).toLocaleString('ar-EG', {maximumFractionDigits: 2}) + ' ج.م.';
        if (mirror && days.value) mirror.textContent = days.value;
    }
    fee.addEventListener('input', render); days.addEventListener('input', render); render();
})();
</script>
@endpush

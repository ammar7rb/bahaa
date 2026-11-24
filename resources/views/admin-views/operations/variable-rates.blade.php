@extends('layouts.admin.app')
@section('title', 'غرامة إلغاء التاجر بعد القبول')
@section('content')
<main class="content container-fluid sigma-simple-settings" dir="rtl">
    <a class="ss-back" href="{{ route('admin.settings.index') }}"><i class="fi fi-rr-angle-small-right" aria-hidden="true"></i> الإعدادات</a>
    <h1 class="ss-title">غرامة إلغاء التاجر بعد القبول</h1>
    <p class="ss-sub">لو التاجر قبل الطلب وبعدين ألغاه، بيتخصم عليه المبلغ ده. الرفض قبل القبول ببلاش، وإلغاء العميل أو الإدارة مالوش غرامة.</p>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <form class="ss-card" method="post" action="{{ route('admin.operations.variable-rates.update') }}">
        @csrf
        <label class="ss-switch"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $penalty['enabled']))> <span>تفعيل الغرامة</span></label>
        <div class="ss-grid">
            <label>طريقة الحساب
                <select class="form-control" name="mode" id="penalty-mode">
                    <option value="fixed" @selected(old('mode', $penalty['mode']) === 'fixed')>مبلغ ثابت</option>
                    <option value="percentage" @selected(old('mode', $penalty['mode']) === 'percentage')>نسبة من مستحق التاجر</option>
                </select>
            </label>
            <label data-penalty="fixed">المبلغ (ج.م)
                <input class="form-control" name="fixed_amount" type="number" min="0" max="999999999.99" step="0.01" value="{{ old('fixed_amount', (float) $penalty['fixed_amount']) }}">
            </label>
            <label data-penalty="percentage">النسبة (%)
                <input class="form-control" name="percentage" type="number" min="0" max="100" step="0.01" value="{{ old('percentage', (float) $penalty['percentage']) }}">
            </label>
        </div>
        <p class="ss-note">بتتخصم من رصيد مدفوعات التاجر، ولو الرصيد مش كفاية الباقي بيتسجل دين عليه. التعديل بيسري على الإلغاءات الجاية بس.</p>
        <button class="btn btn-primary">حفظ</button>
    </form>
    <p class="ss-note">سعر المساحات الإعلانية الإضافية في <a href="{{ route('admin.vendors.extra-ads.index') }}">سعر الإعلان الإضافي</a>.</p>
</main>
<style>
.sigma-simple-settings{max-width:820px}
.sigma-simple-settings .ss-back{display:inline-flex;align-items:center;gap:4px;font-size:13px;margin-bottom:8px}
.sigma-simple-settings .ss-title{font-size:22px;font-weight:800;margin:0 0 6px}
.sigma-simple-settings .ss-sub{color:var(--bs-secondary-color,#5b6b80);margin:0 0 16px}
.sigma-simple-settings .ss-card{display:flex;flex-direction:column;gap:14px;padding:20px;border:1px solid var(--bs-border-color,#e3eaf4);border-radius:16px;background:var(--bs-body-bg,#fff)}
.sigma-simple-settings .ss-card .btn{align-self:flex-start;min-width:120px}
.sigma-simple-settings .ss-switch{display:flex;align-items:center;gap:8px;font-weight:700;margin:0}
.sigma-simple-settings .ss-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px}
.sigma-simple-settings .ss-grid label{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:700;margin:0}
.sigma-simple-settings .ss-note{font-size:13px;color:var(--bs-secondary-color,#5b6b80);margin:8px 0 0}
</style>
@endsection
@push('script')
<script>
(function () {
    // Only one calculation method applies: show the field that matches the chosen method.
    var mode = document.getElementById('penalty-mode');
    if (!mode) return;
    var sync = function () {
        document.querySelectorAll('[data-penalty]').forEach(function (field) { field.hidden = field.dataset.penalty !== mode.value; });
    };
    mode.addEventListener('change', sync); sync();
})();
</script>
@endpush

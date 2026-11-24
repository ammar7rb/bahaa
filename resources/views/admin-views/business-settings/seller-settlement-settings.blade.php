@extends('layouts.admin.app')

@section('title', 'مدد تسوية مستحقات التجار')

@section('content')
@php
    $settlementHoldDays = min(15, (int) (getWebConfig(name: 'seller_settlement_hold_days') ?? 15));
    $settlementWorkingDays = getWebConfig(name: 'seller_settlement_working_days');
    $settlementWorkingDays = is_string($settlementWorkingDays) ? json_decode($settlementWorkingDays, true) : $settlementWorkingDays;
    $settlementWorkingDays = is_array($settlementWorkingDays) ? $settlementWorkingDays : [0, 1, 2, 3, 4];
    $settlementHolidays = getWebConfig(name: 'seller_settlement_holidays');
    $settlementHolidays = is_string($settlementHolidays) ? json_decode($settlementHolidays, true) : $settlementHolidays;
    $settlementHolidays = old('seller_settlement_holidays', is_array($settlementHolidays) ? implode(', ', $settlementHolidays) : '');
@endphp
<main class="content container-fluid sigma-simple-settings" dir="rtl">
    <a class="ss-back" href="{{ route('admin.settings.index') }}"><i class="fi fi-rr-angle-small-right" aria-hidden="true"></i> الإعدادات</a>
    <h1 class="ss-title">مدد تسوية مستحقات التجار</h1>
    <p class="ss-sub">بعد ما الطلب يتسلّم، فلوس التاجر بتفضل معلّقة عدد أيام العمل ده قبل ما تبقى متاحة للسحب. التاجر بيشوف تاريخ الاستحقاق بس.</p>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="ss-card" action="{{ route('admin.business-settings.vendor-settings.update-vendor-settings') }}" method="post">
        @csrf
        <input type="hidden" name="section" value="settlement">
        <div class="ss-grid">
            <label>مدة التعليق (أيام عمل)
                <input type="number" min="0" max="15" class="form-control" name="seller_settlement_hold_days" value="{{ old('seller_settlement_hold_days', $settlementHoldDays) }}" required>
                <small>أقصى حد 15 يوم عمل.</small>
            </label>
            <label>تنبيه التاجر قبل الاستحقاق بـ (أيام)
                <input type="number" min="1" max="30" class="form-control" name="seller_settlement_pre_due_alert_days" value="{{ old('seller_settlement_pre_due_alert_days', getWebConfig(name: 'seller_settlement_pre_due_alert_days') ?? 5) }}" required>
            </label>
            <label>تنبيه الإدارة لو اتأخر الصرف بـ (أيام)
                <input type="number" min="1" max="30" class="form-control" name="seller_settlement_overdue_escalation_days" value="{{ old('seller_settlement_overdue_escalation_days', getWebConfig(name: 'seller_settlement_overdue_escalation_days') ?? 2) }}" required>
            </label>
        </div>
        <fieldset>
            <legend>أيام العمل</legend>
            <div class="ss-days">
                @foreach([6 => 'السبت', 0 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة'] as $dayValue => $dayLabel)
                    <label class="ss-day"><input type="checkbox" name="seller_settlement_working_days[]" value="{{ $dayValue }}" @checked(in_array($dayValue, array_map('intval', (array) old('seller_settlement_working_days', $settlementWorkingDays)), true))> <span>{{ $dayLabel }}</span></label>
                @endforeach
            </div>
        </fieldset>
        <fieldset>
            <legend>الإجازات الرسمية</legend>
            <p class="ss-note mt-0">الأيام دي مش بتتحسب من مدة التعليق.</p>
            <div class="ss-holiday-add">
                <input type="date" class="form-control" data-holiday-date aria-label="تاريخ الإجازة">
                <button type="button" class="btn btn-outline-primary" data-holiday-add>إضافة</button>
            </div>
            <ul class="ss-chips" data-holiday-list></ul>
            <input type="hidden" name="seller_settlement_holidays" value="{{ $settlementHolidays }}" data-holiday-value>
        </fieldset>
        <button type="submit" class="btn btn-primary">حفظ</button>
    </form>
</main>
<style>
.sigma-simple-settings{max-width:860px}
.sigma-simple-settings .ss-back{display:inline-flex;align-items:center;gap:4px;font-size:13px;margin-bottom:8px}
.sigma-simple-settings .ss-title{font-size:22px;font-weight:800;margin:0 0 6px}
.sigma-simple-settings .ss-sub{color:var(--bs-secondary-color,#5b6b80);margin:0 0 16px}
.sigma-simple-settings .ss-card{display:flex;flex-direction:column;gap:18px;padding:20px;border:1px solid var(--bs-border-color,#e3eaf4);border-radius:16px;background:var(--bs-body-bg,#fff)}
.sigma-simple-settings .ss-card>.btn{align-self:flex-start;min-width:120px}
.sigma-simple-settings .ss-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px}
.sigma-simple-settings .ss-grid label{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:700;margin:0}
.sigma-simple-settings .ss-grid small,.sigma-simple-settings .ss-note{font-size:12px;font-weight:400;color:var(--bs-secondary-color,#5b6b80)}
.sigma-simple-settings fieldset legend{font-size:14px;font-weight:800;margin-bottom:8px}
.sigma-simple-settings .ss-days{display:flex;flex-wrap:wrap;gap:8px}
.sigma-simple-settings .ss-day{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:50px;margin:0;cursor:pointer}
.sigma-simple-settings .ss-day:has(input:checked){border-color:#2563eb;background:rgba(37,99,235,.08)}
.sigma-simple-settings .ss-holiday-add{display:flex;gap:8px;max-width:360px}
.sigma-simple-settings .ss-chips{display:flex;flex-wrap:wrap;gap:6px;list-style:none;padding:0;margin:10px 0 0}
.sigma-simple-settings .ss-chips li{display:inline-flex;align-items:center;gap:6px;padding:4px 6px 4px 12px;border-radius:50px;background:rgba(100,116,139,.12);font-size:13px}
.sigma-simple-settings .ss-chips button{border:0;background:transparent;color:#dc2626;font-weight:800;cursor:pointer;line-height:1}
.sigma-simple-settings .ss-empty{color:var(--bs-secondary-color,#5b6b80);font-size:13px}
</style>
@endsection
@push('script')
<script>
(function () {
    // Holidays are picked from a calendar; the hidden field keeps the saved format.
    var value = document.querySelector('[data-holiday-value]');
    var list = document.querySelector('[data-holiday-list]');
    var picker = document.querySelector('[data-holiday-date]');
    if (!value || !list || !picker) return;
    var days = value.value.split(/[\s,]+/).filter(Boolean);
    function label(day) {
        var date = new Date(day + 'T00:00:00');
        return isNaN(date) ? day : date.toLocaleDateString('ar-EG', {day: 'numeric', month: 'long', year: 'numeric'});
    }
    function render() {
        days = Array.from(new Set(days)).sort();
        value.value = days.join(', ');
        list.innerHTML = '';
        if (!days.length) { list.innerHTML = '<li class="ss-empty">مفيش إجازات مضافة.</li>'; return; }
        days.forEach(function (day) {
            var item = document.createElement('li');
            item.textContent = label(day);
            var remove = document.createElement('button');
            remove.type = 'button'; remove.textContent = '×'; remove.setAttribute('aria-label', 'حذف ' + label(day));
            remove.addEventListener('click', function () { days = days.filter(function (d) { return d !== day; }); render(); });
            item.appendChild(remove);
            list.appendChild(item);
        });
    }
    document.querySelector('[data-holiday-add]').addEventListener('click', function () {
        if (picker.value) { days.push(picker.value); picker.value = ''; render(); }
    });
    render();
})();
</script>
@endpush

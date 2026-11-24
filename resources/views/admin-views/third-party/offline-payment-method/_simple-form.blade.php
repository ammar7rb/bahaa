{{-- One simple form for adding or editing a wallet / InstaPay receiving method.
     Field keys are fixed (the apps read them); the admin only picks names in Arabic and types values. --}}
@php
    $method = $method ?? null;
    $receiving = collect($method['method_fields'] ?? [['input_name' => 'wallet_number', 'input_data' => ''], ['input_name' => 'account_holder_name', 'input_data' => '']]);
    $payer = collect($method['method_informations'] ?? [
        ['customer_input' => 'sender_name', 'customer_placeholder' => 'اكتب اسم المحوّل', 'is_required' => 1],
        ['customer_input' => 'sender_wallet_or_phone', 'customer_placeholder' => 'رقم المحفظة أو الموبايل اللي حوّلت منه', 'is_required' => 1],
    ]);
    $labels = \App\Support\PaymentFieldLabels::RECEIVING;
@endphp
<main class="content container-fluid sigma-simple-settings" dir="rtl">
    <a class="ss-back" href="{{ route('admin.third-party.offline-payment-method.index') }}"><i class="fi fi-rr-angle-small-right" aria-hidden="true"></i> جهات استلام المحفظة وInstaPay</a>
    <h1 class="ss-title">{{ $method ? 'تعديل '.$method['method_name'] : 'إضافة جهة استلام' }}</h1>
    <p class="ss-sub">البيانات دي بتظهر للعميل والتاجر وهو بيحوّل. أي تعديل بيسري على التحويلات الجديدة، والتحويلات القديمة بتفضل بالبيانات القديمة.</p>
    <form action="{{ $action }}" method="POST" id="payment-method-offline" class="ss-card" novalidate>
        @csrf
        @if($method)<input type="hidden" name="id" value="{{ $method['id'] }}">@endif
        <div class="ss-grid">
            <label>اسم الوسيلة
                <input type="text" class="form-control" name="method_name" required maxlength="255" placeholder="مثال: فودافون كاش" value="{{ $method['method_name'] ?? '' }}">
            </label>
            <label>النوع
                <select class="form-control" name="payment_channel" required>
                    <option value="wallet" @selected(($method['payment_channel'] ?? 'wallet') === 'wallet')>محفظة إلكترونية</option>
                    <option value="instapay" @selected(($method['payment_channel'] ?? '') === 'instapay')>InstaPay</option>
                    <option value="other" @selected(($method['payment_channel'] ?? '') === 'other')>أخرى (مش بتظهر في التطبيق)</option>
                </select>
            </label>
        </div>

        <fieldset>
            <legend>بيانات الاستلام</legend>
            <div class="ss-rows" data-receiving-rows>
                @foreach($receiving as $field)
                    <div class="ss-row">
                        <select class="form-control" name="input_name[]" aria-label="نوع البيان">
                            @foreach($labels as $key => $label)<option value="{{ $key }}" @selected($field['input_name'] === $key)>{{ $label }}</option>@endforeach
                            @if(!array_key_exists($field['input_name'], $labels))<option value="{{ $field['input_name'] }}" selected>{{ \App\Support\PaymentFieldLabels::label($field['input_name']) }}</option>@endif
                        </select>
                        <input type="text" class="form-control" name="input_data[]" required maxlength="255" value="{{ $field['input_data'] }}" placeholder="القيمة" aria-label="القيمة">
                        <button type="button" class="ss-remove" data-row-remove aria-label="حذف">×</button>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-receiving-add>+ إضافة بيان</button>
        </fieldset>

        <fieldset>
            <legend>اللي بيكتبه المحوّل بعد التحويل</legend>
            <ul class="ss-list">
                @foreach($payer->values() as $index => $info)
                    <li>
                        {{ \App\Support\PaymentFieldLabels::label($info['customer_input']) }}@if(!empty($info['is_required'])) <small>(مطلوب)</small>@endif
                        <input type="hidden" name="customer_input[]" value="{{ $info['customer_input'] }}">
                        <input type="hidden" name="customer_placeholder[]" value="{{ $info['customer_placeholder'] ?: \App\Support\PaymentFieldLabels::label($info['customer_input']) }}">
                        @if(!empty($info['is_required']))<input type="hidden" name="is_required[{{ $index }}]" value="on">@endif
                    </li>
                @endforeach
            </ul>
        </fieldset>

        <button type="submit" class="btn btn-primary">حفظ</button>
    </form>
</main>
<template id="ss-receiving-row">
    <div class="ss-row">
        <select class="form-control" name="input_name[]" aria-label="نوع البيان">
            @foreach($labels as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
        </select>
        <input type="text" class="form-control" name="input_data[]" required maxlength="255" placeholder="القيمة" aria-label="القيمة">
        <button type="button" class="ss-remove" data-row-remove aria-label="حذف">×</button>
    </div>
</template>
<style>
.sigma-simple-settings{max-width:860px}
.sigma-simple-settings .ss-back{display:inline-flex;align-items:center;gap:4px;font-size:13px;margin-bottom:8px}
.sigma-simple-settings .ss-title{font-size:22px;font-weight:800;margin:0 0 6px}
.sigma-simple-settings .ss-sub{color:var(--bs-secondary-color,#5b6b80);margin:0 0 16px}
.sigma-simple-settings .ss-card{display:flex;flex-direction:column;gap:18px;padding:20px;border:1px solid var(--bs-border-color,#e3eaf4);border-radius:16px;background:var(--bs-body-bg,#fff)}
.sigma-simple-settings .ss-card>.btn{align-self:flex-start;min-width:120px}
.sigma-simple-settings .ss-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
.sigma-simple-settings .ss-grid label{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:700;margin:0}
.sigma-simple-settings fieldset legend{font-size:14px;font-weight:800;margin-bottom:8px}
.sigma-simple-settings .ss-rows{display:flex;flex-direction:column;gap:8px}
.sigma-simple-settings .ss-row{display:grid;grid-template-columns:minmax(150px,220px) minmax(0,1fr) 38px;gap:8px}
.sigma-simple-settings .ss-remove{border:1px solid var(--bs-border-color,#d9e2ee);border-radius:10px;background:transparent;color:#dc2626;font-size:18px;font-weight:800}
.sigma-simple-settings .ss-list{margin:0;padding-inline-start:18px;display:flex;flex-direction:column;gap:4px}
.sigma-simple-settings .ss-list small{color:var(--bs-secondary-color,#5b6b80)}
@media(max-width:575px){.sigma-simple-settings .ss-row{grid-template-columns:1fr 38px}.sigma-simple-settings .ss-row select{grid-column:1/-1}}
</style>

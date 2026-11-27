@extends('layouts.admin.app')
@section('title', __('operations.inquiries'))
@section('content')
@php
    $customer = $inquiry->customer;
    $device = $inquiry->device;
    $statusTone = ['new' => 'is-warn', 'following_up' => 'is-info', 'closed' => 'is-good'][$inquiry->status] ?? '';
    $steps = $reportPurchase ? [
        ['العميل دفع رسوم الكشف', true, $reportPurchase->created_at],
        ['تأكيد الدفع', (bool) $reportPurchase->confirmed_at, $reportPurchase->confirmed_at],
        ['التقرير الفني اتبعت للعميل', (bool) $reportPurchase->report_sent_at, $reportPurchase->report_sent_at],
        ['العميل طلب شراء الجهاز', (bool) $reportPurchase->purchase_requested_at, $reportPurchase->purchase_requested_at],
    ] : [];
    $current = collect($steps)->search(fn ($step) => !$step[1]);
@endphp
<div class="content container-fluid operations-workspace mdi-page" dir="rtl">@include('admin-views.operations._feedback')
    <div class="mdi-top">
        <a class="mdi-back" href="{{ route('admin.operations.medical-devices.inquiries') }}"><i class="fi fi-rr-angle-small-right" aria-hidden="true"></i> {{ __('operations.inquiries') }}</a>
    </div>
    <header class="mdi-head card">
        <img class="mdi-thumb" src="{{ $device?->image_url ?? asset('assets/back-end/img/placeholder/placeholder-1-1.png') }}" alt="" width="88" height="88">
        <div class="mdi-head-text">
            <p class="mdi-kicker">طلب جهاز طبي #{{ $inquiry->id }} · {{ $inquiry->created_at->format('Y/m/d H:i') }}</p>
            <h1>{{ $inquiry->device_name }}</h1>
            <div class="mdi-chips">
                <span class="mdi-chip {{ $statusTone }}">{{ __('operations.'.$inquiry->status) }}</span>
                @if($reportPurchase)<span class="mdi-chip">رسوم الكشف <bdi>{{ webCurrencyConverter($reportPurchase->amount) }}</bdi></span>@endif
            </div>
        </div>
        <div class="mdi-head-actions">
            @if($inquiry->conversation)<a class="btn btn-primary" href="{{ route('admin.support-ticket.singleTicket', $inquiry->support_ticket_id) }}"><i class="fi fi-rr-comment" aria-hidden="true"></i> {{ __('operations.open_conversation') }}</a>@endif
            @if($device && !$device->trashed())<a class="btn btn-outline-primary" href="{{ route('admin.operations.medical-devices.edit', $inquiry->device_id) }}">{{ __('operations.device_details') }}</a>@else<span class="mdi-muted">{{ __('operations.removed_device') }}</span>@endif
        </div>
    </header>

    <div class="mdi-grid">
        <div class="mdi-main">
            <section class="card mdi-card" aria-labelledby="mdi-steps-title">
                <h2 id="mdi-steps-title">مراحل الطلب</h2>
                @if($reportPurchase)
                    <ol class="mdi-steps">
                        @foreach($steps as $index => [$label, $done, $at])
                            <li class="{{ $done ? 'is-done' : ($index === $current ? 'is-current' : '') }}" @if($index === $current) aria-current="step" @endif>
                                <span class="mdi-dot" aria-hidden="true">{{ $done ? '✓' : $index + 1 }}</span>
                                <span><strong>{{ $label }}</strong>@if($done && $at)<time>{{ $at->format('Y/m/d H:i') }}</time>@endif</span>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="mdi-muted mb-0">العميل لسه ما دفعش رسوم الكشف.</p>
                @endif
            </section>

            @if($reportPurchase)
            <section class="card mdi-card" aria-labelledby="mdi-report-title">
                <h2 id="mdi-report-title">التقرير الفني</h2>
                @if(!$reportPurchase->confirmed_at)
                    <p class="mdi-muted">أكّد دفع رسوم الكشف الأول، وبعدها تقدر تبعت التقرير.</p>
                    <a class="btn btn-outline-primary" href="{{ route('admin.orders.special.inspections') }}">مراجعة الدفع وتأكيده</a>
                @else
                    @if($reportPurchase->report_sent_at)<p class="mdi-ok"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> اتبعت تقرير يوم {{ $reportPurchase->report_sent_at->format('Y/m/d') }}. تقدر تبعت نسخة أحدث.</p>@endif
                    <form method="post" enctype="multipart/form-data" action="{{ route('admin.operations.medical-devices.report', $inquiry) }}" class="mdi-upload">@csrf
                        <label class="mdi-drop" for="mdi-report-file">
                            <i class="fi fi-rr-cloud-upload-alt" aria-hidden="true"></i>
                            <span><strong>اختار ملف التقرير</strong><small>PDF أو Word أو صورة · لحد 20 ميجا</small></span>
                            <span class="mdi-file" data-mdi-file aria-live="polite"></span>
                            <input id="mdi-report-file" type="file" name="report" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp" required>
                        </label>
                        <button class="btn btn-primary" type="submit"><i class="fi fi-rr-paper-plane" aria-hidden="true"></i> إرسال التقرير في محادثة العميل</button>
                    </form>
                @endif
            </section>
            @endif
        </div>

        <aside class="mdi-side">
            <section class="card mdi-card" aria-labelledby="mdi-customer-title">
                <h2 id="mdi-customer-title">{{ __('operations.customer') }}</h2>
                @if($customer)
                    <p class="mdi-name">{{ trim($customer->f_name.' '.$customer->l_name) ?: 'عميل' }} <bdi class="mdi-muted">{{ $customer->administrative_reference ?? '#'.$inquiry->customer_id }}</bdi></p>
                    <dl class="mdi-contact">
                        @if($customer->phone)<div><dt>الموبايل</dt><dd><a dir="ltr" href="tel:{{ $customer->phone }}">{{ $customer->phone }}</a></dd></div>@endif
                        @if($customer->email)<div><dt>الإيميل</dt><dd><a dir="ltr" href="mailto:{{ $customer->email }}">{{ $customer->email }}</a></dd></div>@endif
                    </dl>
                    <a class="btn btn-outline-secondary btn-block w-100" href="{{ route('admin.customer.view', $inquiry->customer_id) }}">{{ __('operations.customer_details') }}</a>
                @else
                    <p class="mdi-muted mb-0">العميل مش موجود.</p>
                @endif
            </section>
            <section class="card mdi-card" aria-labelledby="mdi-status-title">
                <h2 id="mdi-status-title">حالة المتابعة</h2>
                <form action="{{ route('admin.operations.medical-devices.status', $inquiry) }}" method="post" class="mdi-status" data-operations-form>@csrf
                    <label class="visually-hidden sr-only" for="mdi-status">{{ __('operations.status') }}</label>
                    <select id="mdi-status" name="status" class="form-control">@foreach(['new','following_up','closed'] as $status)<option value="{{ $status }}" @selected($inquiry->status === $status)>{{ __('operations.'.$status) }}</option>@endforeach</select>
                    <button type="submit" class="btn btn-primary">{{ __('operations.save') }}</button>
                </form>
            </section>
        </aside>
    </div>
</div>
<style>
.mdi-page{--mdi-fg:var(--v2-fg,#172942);--mdi-dim:var(--v2-fg-dim,#5a6b82);--mdi-line:var(--v2-border,#dbe4f0);--mdi-soft:var(--v2-primary-soft,#eef3fb);--mdi-primary:var(--v2-primary,#1a428a);color:var(--mdi-fg)}
.mdi-page .card{border:1px solid var(--mdi-line);border-radius:16px;box-shadow:none}
.mdi-top{margin-bottom:12px}.mdi-back{display:inline-flex;align-items:center;gap:4px;font-weight:600;text-decoration:none}
.mdi-page .mdi-head{display:flex;flex-direction:row;flex-wrap:wrap;align-items:center;justify-content:flex-start;gap:18px;padding:18px 20px;margin-bottom:18px;text-align:start}
.mdi-thumb{width:88px;height:88px;object-fit:cover;border-radius:14px;background:var(--mdi-soft);flex:none}
.mdi-head-text{flex:1 1 320px;min-width:0}
.mdi-kicker{margin:0 0 4px;font-size:13px;color:var(--mdi-dim)}
.mdi-head h1{margin:0 0 8px;font-size:20px;font-weight:800;line-height:1.5;overflow-wrap:anywhere}
.mdi-chips{display:flex;flex-wrap:wrap;gap:8px}
.mdi-chip{display:inline-flex;gap:4px;padding:3px 12px;border-radius:50px;font-size:12px;font-weight:700;background:var(--mdi-soft);color:var(--mdi-fg)}
.mdi-chip.is-warn{background:rgba(234,179,8,.16);color:#b98500}.mdi-chip.is-info{background:rgba(37,99,235,.14);color:#2563eb}.mdi-chip.is-good{background:rgba(22,163,74,.14);color:#16a34a}
.mdi-head-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.mdi-grid{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:18px;align-items:start}
.mdi-main,.mdi-side{display:grid;gap:18px}
.mdi-card{padding:18px 20px}.mdi-card h2{margin:0 0 14px;font-size:16px;font-weight:800}
.mdi-muted{color:var(--mdi-dim)}
.mdi-steps{list-style:none;margin:0;padding:0;display:grid;gap:0}
.mdi-steps li{position:relative;display:flex;gap:12px;padding-bottom:18px;color:var(--mdi-dim)}
.mdi-steps li:last-child{padding-bottom:0}
.mdi-steps li:not(:last-child)::after{content:"";position:absolute;top:32px;bottom:2px;inset-inline-start:15px;width:2px;background:var(--mdi-line)}
.mdi-steps li.is-done:not(:last-child)::after{background:#16a34a}
.mdi-dot{flex:none;display:grid;place-items:center;width:32px;height:32px;border-radius:50%;border:2px solid var(--mdi-line);font-size:13px;font-weight:800;background:var(--v2-surface,#fff)}
.mdi-steps li.is-done{color:var(--mdi-fg)}.mdi-steps li.is-done .mdi-dot{background:#16a34a;border-color:#16a34a;color:#fff}
.mdi-steps li.is-current{color:var(--mdi-primary)}.mdi-steps li.is-current .mdi-dot{border-color:var(--mdi-primary);color:var(--mdi-primary)}
.mdi-steps strong{display:block;padding-top:5px;font-weight:700}.mdi-steps time{display:block;font-size:12px;color:var(--mdi-dim)}
.mdi-ok{display:flex;gap:6px;align-items:center;color:#16a34a;font-weight:600}
.mdi-upload{display:grid;gap:12px}
.mdi-drop{position:relative;display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin:0;padding:18px;border:2px dashed var(--mdi-line);border-radius:14px;cursor:pointer}
.mdi-drop:hover,.mdi-drop:focus-within{border-color:var(--mdi-primary);background:var(--mdi-soft)}
.mdi-drop>i{font-size:26px;color:var(--mdi-primary)}
.mdi-drop small{display:block;color:var(--mdi-dim);font-weight:400}
.mdi-drop input{position:absolute;inset:0;opacity:0;cursor:pointer}
.mdi-file{flex-basis:100%;font-size:13px;font-weight:700;color:var(--mdi-primary);overflow-wrap:anywhere}.mdi-file:empty{display:none}
.mdi-upload .btn{justify-self:start}
.mdi-name{margin:0 0 10px;font-weight:800;font-size:15px}
.mdi-contact{margin:0 0 14px;display:grid;gap:8px}.mdi-contact div{display:flex;justify-content:space-between;gap:10px;font-size:13px}.mdi-contact dt{color:var(--mdi-dim);font-weight:600}.mdi-contact dd{margin:0;overflow-wrap:anywhere}
.mdi-status{display:flex;gap:8px;align-items:stretch}.mdi-page .mdi-status select.form-control{flex:1 1 auto;width:auto;min-width:0;max-width:none}.mdi-status .btn{flex:none}
@media(max-width:1199px){.mdi-grid{grid-template-columns:1fr}}
</style>
<script>
document.querySelectorAll('#mdi-report-file').forEach(function (input) {
    input.addEventListener('change', function () { var out = document.querySelector('[data-mdi-file]'); if (out) out.textContent = input.files[0] ? input.files[0].name : ''; });
});
</script>
@endsection

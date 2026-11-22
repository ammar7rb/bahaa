@extends('layouts.admin.app')
@section('title', 'الإلغاءات')
@section('content')
@php
    $actorLabels = ['customer' => 'العميل', 'seller' => 'التاجر', 'admin' => 'الإدارة', 'system' => 'النظام'];
    $eventLabels = [
        'line_registered' => 'تسجيل المنتج في الطلب',
        'admin_line_reviewed' => 'مراجعة الإدارة',
        'admin_sent_line' => 'إرسال المنتج للتاجر',
        'vendor_fulfillment_rejected' => 'رفض التاجر التنفيذ',
        'vendor_fulfillment_accepted' => 'قبول التاجر التنفيذ',
        'order_status_synchronized' => 'تحديث حالة الطلب',
        'canceled' => 'إلغاء',
    ];
@endphp
<div class="content container-fluid oc-page" dir="rtl">
    <header class="oc-head">
        <div>
            <h1 class="page-header-title mb-1">الإلغاءات</h1>
            <p class="oc-sub">كل منتج أُلغي من طلب، ومن ألغاه، ورد رصيد العميل ورسوم التاجر.</p>
        </div>
        <nav class="oc-tabs" aria-label="أقسام الإلغاءات">
            <a class="is-on" aria-current="page" href="{{ route('admin.orders.cancellations') }}">الإلغاءات</a>
            <a href="{{ route('admin.orders.cancellations.seller-debts') }}">مديونيات التجار</a>
        </nav>
    </header>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="oc-bar">
        <dl class="oc-stats">
            <div><dt>منتجات ملغاة</dt><dd>{{ number_format($stats['canceled']) }}</dd></div>
            <div><dt>ردود رصيد للعملاء</dt><dd>{{ number_format($stats['refunded']) }}</dd></div>
            <div class="is-debt"><dt>مديونيات إلغاء على التجار</dt><dd><bdi>{{ webCurrencyConverter($stats['seller_debt']) }}</bdi></dd></div>
        </dl>
        <form method="get" class="oc-search" role="search">
            <label class="visually-hidden" for="oc-q">رقم الطلب</label>
            <input id="oc-q" name="q" value="{{ request('q') }}" class="form-control" inputmode="numeric" maxlength="100" placeholder="ابحث برقم الطلب">
            <button class="btn btn--primary">بحث</button>
            @if(request('q'))<a class="btn btn-outline-secondary" href="{{ route('admin.orders.cancellations') }}">مسح</a>@endif
        </form>
    </div>

    @forelse($items as $item)
        @php
            $order = $item->order;
            $customerCase = $settlements['customer:'.$item->order_id] ?? null;
            $sellerCase = $settlements['seller:'.$item->id] ?? null;
            $vendorCancel = $vendorCancellations[$item->order_detail_id] ?? null;
            $cancelEvent = ($cancellationEvents[$item->order_id] ?? collect())->first();
            $actorKey = $vendorCancel ? 'seller' : ($cancelEvent?->actor_type ?? null);
            $details = $item->line?->product_details;
            $details = is_string($details) ? (json_decode($details, true) ?: []) : (array) $details;
            $productName = $details['name'] ?? null;
            $canRefund = !$customerCase && $order?->payment_status === 'paid' && !$order?->is_guest && $order?->order_status === 'canceled'
                && $cancelEvent?->actor_type === 'customer' && (int) $cancelEvent->actor_id === (int) $order?->customer_id;
            $canCharge = !$sellerCase && ($vendorCancel || ($cancelEvent?->actor_type === 'seller' && (int) $cancelEvent->actor_id === (int) $item->seller_id));
            $canceledAt = $vendorCancel?->canceled_at ? \Carbon\Carbon::parse($vendorCancel->canceled_at) : ($cancelEvent?->created_at ?? $item->updated_at);
        @endphp
        <article class="oc-card {{ ($canRefund || $canCharge) ? 'needs-action' : '' }}">
            <header class="oc-card__head">
                <div class="oc-card__title">
                    <a href="{{ route('admin.orders.details', $item->order_id) }}">طلب <bdi>#{{ $item->order_id }}</bdi></a>
                    <span class="oc-product">{{ $productName ? \Illuminate\Support\Str::limit($productName, 60) : 'منتج #'.$item->product_id }}</span>
                </div>
                <div class="oc-card__tags">
                    @if($canRefund || $canCharge)<span class="oc-pill is-warn">يحتاج إجراء</span>@endif
                    <span class="oc-pill is-actor-{{ $actorKey ?? 'none' }}">ألغاه {{ $actorLabels[$actorKey] ?? 'غير محدد' }}</span>
                    <time class="oc-date" datetime="{{ $canceledAt?->toIso8601String() }}">{{ $canceledAt?->format('Y/m/d H:i') }}</time>
                </div>
            </header>

            <dl class="oc-facts">
                <div><dt>العميل</dt><dd>{{ trim(($order?->customer?->f_name ?? '').' '.($order?->customer?->l_name ?? '')) ?: ($order?->is_guest ? 'زائر' : '—') }}</dd></div>
                <div><dt>التاجر</dt><dd>{{ $item->seller?->shop?->name ?? '#'.$item->seller_id }}</dd></div>
                <div class="is-wide"><dt>سبب الإلغاء</dt><dd>{{ $cancelEvent?->note ?: 'لم يُذكر سبب' }}</dd></div>
            </dl>

            <div class="oc-panels">
                <section class="oc-panel" aria-label="رد رصيد العميل">
                    <h3>رد رصيد العميل
                        @if($customerCase)<span class="oc-pill is-ok">تم الرد</span>@elseif($canRefund)<span class="oc-pill is-warn">بانتظار الرد</span>@else<span class="oc-pill">غير مطلوب</span>@endif
                    </h3>
                    @if($customerCase)
                        <dl class="oc-receipt">
                            <div><dt>المبلغ المردود</dt><dd><bdi>{{ webCurrencyConverter($customerCase->refund_amount) }}</bdi></dd></div>
                            <div><dt>الرسوم</dt><dd><bdi>{{ webCurrencyConverter($customerCase->fee_amount) }}</bdi></dd></div>
                            <div><dt>الخصومات</dt><dd><bdi>{{ webCurrencyConverter($customerCase->discount_amount) }}</bdi></dd></div>
                            <div><dt>متاح للسحب من</dt><dd><bdi>{{ \Carbon\Carbon::parse($customerCase->credit_expires_at)->format('Y/m/d') }}</bdi></dd></div>
                        </dl>
                    @elseif($canRefund)
                        <p class="oc-hint">القيمة المقترحة: <strong><bdi>{{ webCurrencyConverter((float) $order->paid_amount > 0 ? min((float) ($order->init_order_amount ?: $order->order_amount), (float) $order->paid_amount) : ($order->init_order_amount ?: $order->order_amount)) }}</bdi></strong></p>
                        <form method="post" action="{{ route('admin.orders.cancellations.refund', $item->order_id) }}" class="oc-form">@csrf
                            <label>مبلغ الرد<input name="refund_amount" type="number" min="0.001" step="0.001" class="form-control" required></label>
                            <label>الرسوم<input name="fee_amount" type="number" min="0" step="0.001" value="0" class="form-control" required></label>
                            <label>الخصومات<input name="discount_amount" type="number" min="0" step="0.001" value="0" class="form-control" required></label>
                            <label>متاح للسحب من<input name="credit_expires_on" type="date" min="{{ now()->addDay()->toDateString() }}" class="form-control" required></label>
                            <label class="is-wide">سبب الإلغاء<input name="reason" maxlength="2000" class="form-control" value="{{ $cancelEvent?->note }}" required></label>
                            <button class="btn btn--primary is-wide">تسجيل رد الرصيد</button>
                        </form>
                    @else
                        <p class="oc-hint">الطلب غير مدفوع أو لم يلغه العميل، فلا يوجد رد رصيد.</p>
                    @endif
                </section>

                <section class="oc-panel" aria-label="رسوم إلغاء التاجر">
                    <h3>رسوم إلغاء التاجر
                        @if($sellerCase)<span class="oc-pill is-ok">تم التسجيل</span>@elseif($canCharge)<span class="oc-pill is-warn">بانتظار القرار</span>@else<span class="oc-pill">غير مطلوب</span>@endif
                    </h3>
                    @if($sellerCase)
                        <dl class="oc-receipt">
                            <div><dt>رسوم الإلغاء</dt><dd><bdi>{{ webCurrencyConverter($sellerCase->fee_amount) }}</bdi></dd></div>
                            <div><dt>خُصم من رصيده</dt><dd><bdi>{{ webCurrencyConverter($sellerCase->seller_debited_amount) }}</bdi></dd></div>
                            <div class="is-debt"><dt>مديونية عليه</dt><dd><bdi>{{ webCurrencyConverter($sellerCase->seller_debt_amount) }}</bdi></dd></div>
                        </dl>
                        <a class="btn btn-outline-primary btn-sm mt-2" href="{{ route('admin.orders.reassignment.show', $item->id) }}">تعيين المنتج لتاجر بديل</a>
                    @elseif($canCharge)
                        <form method="post" action="{{ route('admin.orders.cancellations.seller-fee', $item->id) }}" class="oc-form">@csrf
                            <label>رسوم الإلغاء<input name="fee_amount" type="number" min="0" step="0.001" value="{{ $vendorCancel?->fee_amount ?? 0 }}" class="form-control" required></label>
                            <label>السبب<input name="reason" maxlength="2000" class="form-control" value="{{ $cancelEvent?->note }}" required></label>
                            <button class="btn btn--primary is-wide">{{ $vendorCancel?->fee_amount !== null ? 'اعتماد الغرامة والانتقال لتاجر بديل' : 'خصم الرسوم وتسجيل المديونية' }}</button>
                            <small class="is-wide oc-note">ما لا يغطيه رصيد التاجر يُسجَّل عليه كمديونية.</small>
                        </form>
                    @else
                        <p class="oc-hint">لم يلغه التاجر، فلا توجد رسوم عليه.</p>
                    @endif
                </section>
            </div>

            @if($item->events->isNotEmpty())
                <details class="oc-log">
                    <summary>السجل الزمني ({{ $item->events->count() }})</summary>
                    <ol>
                        @foreach($item->events as $event)
                            <li><span>{{ $eventLabels[$event->event_key] ?? str_replace('_', ' ', $event->event_key) }}</span><small>{{ $actorLabels[$event->actor_type] ?? $event->actor_type }} · <bdi>{{ $event->created_at?->format('Y/m/d H:i') }}</bdi></small></li>
                        @endforeach
                    </ol>
                </details>
            @endif
        </article>
    @empty
        <div class="oc-empty">
            <i class="fi fi-rr-check-circle" aria-hidden="true"></i>
            <p>{{ request('q') ? 'لا توجد إلغاءات لهذا الطلب.' : 'لا توجد منتجات ملغاة.' }}</p>
        </div>
    @endforelse
    {{ $items->links() }}
</div>
<style>
.oc-page{--oc-ink:#172942;--oc-muted:#5d6f88;--oc-line:#e1e8f2;--oc-brand:#1a428a;--oc-soft:#f4f7fc}
.oc-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:18px}
.oc-sub{margin:0;color:var(--oc-muted);font-size:14px}
.oc-tabs{display:inline-flex;gap:4px;padding:4px;border-radius:12px;background:#e9eef6}
.oc-tabs a{padding:8px 16px;border-radius:9px;color:var(--oc-muted);font-weight:700;font-size:14px;text-decoration:none}
.oc-tabs a.is-on{background:#fff;color:var(--oc-brand);box-shadow:0 2px 6px rgba(23,41,66,.1)}
.oc-bar{display:flex;flex-wrap:wrap;gap:14px;align-items:stretch;margin-bottom:18px}
.oc-stats{display:flex;flex-wrap:wrap;gap:10px;margin:0;flex:1 1 420px}
.oc-stats>div{flex:1 1 130px;padding:12px 16px;border:1px solid var(--oc-line);border-radius:14px;background:#fff}
.oc-stats dt{font-size:12px;font-weight:600;color:var(--oc-muted)}
.oc-stats dd{margin:2px 0 0;font-size:22px;font-weight:800;color:var(--oc-ink)}
.oc-stats .is-debt dd{color:#b45309}
.oc-search{display:flex;gap:8px;align-items:center;flex:1 1 320px;padding:12px;border:1px solid var(--oc-line);border-radius:14px;background:#fff}
.oc-search .form-control{min-height:44px}
.oc-search .btn{min-height:44px;padding-inline:20px;border-radius:10px;font-weight:700}
.oc-card{margin-bottom:14px;padding:18px 20px;border:1px solid var(--oc-line);border-radius:16px;background:#fff}
.oc-card.needs-action{border-inline-start:4px solid #d97706}
.oc-card__head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px}
.oc-card__title{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 12px}
.oc-card__title a{font-size:18px;font-weight:800;color:var(--oc-brand)}
.oc-product{color:var(--oc-ink);font-weight:600}
.oc-card__tags{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.oc-date{color:var(--oc-muted);font-size:13px}
.oc-pill{display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;background:#eef2f7;color:var(--oc-muted);font-size:12px;font-weight:700;line-height:1.6}
.oc-pill.is-ok{background:#e7f6ee;color:#15803d}
.oc-pill.is-warn{background:#fff4e0;color:#b45309}
.oc-pill.is-actor-customer{background:#e8f0fd;color:#1a428a}
.oc-pill.is-actor-seller{background:#fdecec;color:#b42318}
.oc-pill.is-actor-admin{background:#f1eafd;color:#6b3fb8}
.oc-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px;margin:0 0 14px;padding:12px 14px;border-radius:12px;background:var(--oc-soft)}
.oc-facts .is-wide{grid-column:span 2}
.oc-facts dt{font-size:12px;color:var(--oc-muted);font-weight:600}
.oc-facts dd{margin:0;color:var(--oc-ink);font-weight:700;overflow-wrap:anywhere}
.oc-panels{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.oc-panel{padding:14px 16px;border:1px solid var(--oc-line);border-radius:14px}
.oc-panel h3{display:flex;justify-content:space-between;align-items:center;gap:8px;margin:0 0 10px;font-size:15px;font-weight:800;color:var(--oc-ink)}
.oc-hint{margin:0;color:var(--oc-muted);font-size:13.5px;line-height:1.8}
.oc-hint strong{color:var(--oc-ink)}
.oc-receipt{margin:0}
.oc-receipt>div{display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px dashed var(--oc-line)}
.oc-receipt>div:last-child{border-bottom:0}
.oc-receipt dt{font-weight:600;color:var(--oc-muted)}
.oc-receipt dd{margin:0;font-weight:800;color:var(--oc-ink)}
.oc-receipt .is-debt dd{color:#b45309}
.oc-form{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px}
.oc-form label{display:flex;flex-direction:column;gap:4px;margin:0;font-size:13px;font-weight:700;color:var(--oc-ink)}
.oc-form .is-wide{grid-column:1/-1}
.oc-form .btn{min-height:42px;border-radius:10px;font-weight:700}
.oc-note{color:var(--oc-muted)}
.oc-log{margin-top:14px;border-top:1px solid var(--oc-line);padding-top:10px}
.oc-log summary{cursor:pointer;font-weight:700;color:var(--oc-brand);font-size:14px}
.oc-log ol{list-style:none;margin:10px 0 0;padding:0;border-inline-start:2px solid var(--oc-line)}
.oc-log li{position:relative;display:flex;flex-wrap:wrap;justify-content:space-between;gap:4px 12px;padding:6px 14px;font-size:13.5px}
.oc-log li::before{content:"";position:absolute;inset-inline-start:-6px;top:13px;width:10px;height:10px;border-radius:50%;background:#fff;border:2px solid var(--oc-brand)}
.oc-log li small{color:var(--oc-muted)}
.oc-empty{padding:48px 20px;text-align:center;border:1px dashed var(--oc-line);border-radius:16px;background:#fff;color:var(--oc-muted)}
.oc-empty i{font-size:30px;color:#15803d}
.oc-empty p{margin:10px 0 0;font-weight:600}
@media(max-width:991px){.oc-panels{grid-template-columns:1fr}}
@media(max-width:575px){.oc-form{grid-template-columns:1fr}.oc-facts .is-wide{grid-column:auto}.oc-card{padding:14px}}
[data-bs-theme="dark"] .oc-page,.dark .oc-page{--oc-ink:#e6edf7;--oc-muted:#9fb0c8;--oc-line:#2c3a50;--oc-soft:#1c2738}
[data-bs-theme="dark"] .oc-card,[data-bs-theme="dark"] .oc-stats>div,[data-bs-theme="dark"] .oc-search,[data-bs-theme="dark"] .oc-empty,[data-bs-theme="dark"] .oc-tabs a.is-on{background:#162131}
[data-bs-theme="dark"] .oc-tabs{background:#1c2738}
</style>
@endsection

@extends('layouts.admin.app')
@section('title', 'تسوية الإلغاءات')
@section('content')
<div class="content container-fluid oc-page" dir="rtl">
    <header class="oc-head">
        <div>
            <h1 class="page-header-title mb-1">تسوية الإلغاءات</h1>
            <p class="oc-sub">رسوم إلغاء التاجر بعد قبول الطلب ثابتة من الإعدادات، والإلغاء قبل القبول بدون رسوم.</p>
        </div>
        <div class="oc-links">
            <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.vendors.accounts.index', ['page' => 'debts']) }}">مديونيات التجار</a>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.operations.variable-rates.index') }}">إعداد رسوم الإلغاء</a>
        </div>
    </header>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form method="get" class="oc-search" role="search">
        <label class="visually-hidden" for="oc-q">رقم الطلب</label>
        <input id="oc-q" name="q" value="{{ request('q') }}" class="form-control" inputmode="numeric" maxlength="100" placeholder="ابحث برقم الطلب">
        <button class="btn btn--primary">بحث</button>
        @if(request('q'))<a class="btn btn-outline-secondary" href="{{ route('admin.orders.cancellations') }}">مسح</a>@endif
    </form>

    @forelse($items as $item)
        @php
            $order = $item->order;
            $customerCase = $settlements['customer:'.$item->order_id] ?? null;
            $sellerCase = $settlements['seller:'.$item->id] ?? null;
            $vendorCase = $vendorCases[$item->order_detail_id] ?? null;
            $cancelEvent = ($cancellationEvents[$item->order_id] ?? collect())->first();
            $actor = $vendorCase ? 'seller' : ($cancelEvent?->actor_type ?? null);
            $details = $item->line?->product_details;
            $details = is_string($details) ? (json_decode($details, true) ?: []) : (array) $details;
            $productName = $details['name'] ?? ('منتج #'.$item->product_id);
            $customerName = trim(($order?->customer?->f_name ?? '').' '.($order?->customer?->l_name ?? ''));
            $reason = $vendorCase['reason'] ?? $cancelEvent?->note;
            $canceledAt = !empty($vendorCase['at']) ? \Carbon\Carbon::parse($vendorCase['at']) : ($cancelEvent?->created_at ?? $item->updated_at);
            $canRefund = !$customerCase && $order?->payment_status === 'paid' && !$order?->is_guest && $order?->order_status === 'canceled'
                && $cancelEvent?->actor_type === 'customer' && (int) $cancelEvent->actor_id === (int) $order?->customer_id;
            $needsConfirm = $vendorCase && $vendorCase['status'] === 'canceled' && !$sellerCase;
        @endphp
        <article class="oc-card {{ ($canRefund || $needsConfirm) ? 'needs-action' : '' }}">
            <div class="oc-row">
                <a class="oc-order" href="{{ route('admin.orders.details', $item->order_id) }}">طلب <bdi>#{{ $item->order_id }}</bdi></a>
                <time class="oc-date" datetime="{{ $canceledAt?->toIso8601String() }}">{{ $canceledAt?->format('Y/m/d H:i') }}</time>
            </div>

            <dl class="oc-who">
                <div><dt>المنتج</dt><dd><a href="{{ route('admin.products.view', ['addedBy' => 'vendor', 'id' => $item->product_id]) }}">{{ \Illuminate\Support\Str::limit($productName, 70) }}</a></dd></div>
                <div><dt>العميل</dt><dd>@if($order?->customer_id && !$order?->is_guest)<a href="{{ route('admin.customer.view', ['user_id' => $order->customer_id]) }}">{{ $customerName ?: 'عميل #'.$order->customer_id }}</a>@else زائر @endif</dd></div>
                <div><dt>التاجر</dt><dd>@if($item->seller_id)<a href="{{ route('admin.vendors.view', $item->seller_id) }}">{{ $item->seller?->shop?->name ?? 'تاجر #'.$item->seller_id }}</a>@else — @endif</dd></div>
            </dl>

            <div class="oc-status">
                @if($vendorCase && $vendorCase['after_acceptance'])
                    <span class="oc-pill is-bad">ألغاه التاجر بعد قبول الطلب</span>
                    <span class="oc-fee">رسوم إلغاء ثابتة <strong><bdi>{{ webCurrencyConverter($vendorCase['fee']) }}</bdi></strong></span>
                @elseif($vendorCase)
                    <span class="oc-pill is-warn">ألغاه التاجر قبل قبول الطلب</span>
                    <span class="oc-fee">إلغاء فقط، بدون رسوم</span>
                @elseif($actor === 'seller')
                    <span class="oc-pill is-warn">ألغاه التاجر</span>
                @elseif($actor === 'customer')
                    <span class="oc-pill is-info">ألغاه العميل</span>
                @elseif($actor === 'admin')
                    <span class="oc-pill">ألغته الإدارة</span>
                @else
                    <span class="oc-pill">إلغاء</span>
                @endif
                @if($reason)<span class="oc-reason">السبب: {{ \Illuminate\Support\Str::limit($reason, 140) }}</span>@endif
            </div>

            @if($needsConfirm || $sellerCase || $customerCase || $canRefund)
                <div class="oc-actions">
                    @if($needsConfirm)
                        <form method="post" action="{{ route('admin.orders.cancellations.seller-fee', $item->id) }}">@csrf
                            <button class="btn btn--primary btn-sm">{{ $vendorCase['fee'] > 0 ? 'تأكيد الإلغاء وتسجيل الرسوم' : 'تأكيد الإلغاء' }}</button>
                        </form>
                    @elseif($sellerCase)
                        <span class="oc-done">تم التأكيد@if((float) $sellerCase->seller_debt_amount > 0) · مديونية على التاجر <bdi>{{ webCurrencyConverter($sellerCase->seller_debt_amount) }}</bdi>@endif</span>
                        <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.orders.reassignment.show', $item->id) }}">تعيين المنتج لتاجر بديل</a>
                    @endif

                    @if($customerCase)
                        <span class="oc-done">تم رد <bdi>{{ webCurrencyConverter($customerCase->refund_amount) }}</bdi> للعميل</span>
                    @elseif($canRefund)
                        <details class="oc-refund">
                            <summary class="btn btn-outline-primary btn-sm">رد رصيد العميل</summary>
                            <form method="post" action="{{ route('admin.orders.cancellations.refund', $item->order_id) }}" class="oc-form">@csrf
                                <label>مبلغ الرد<input name="refund_amount" type="number" min="0.001" step="0.001" class="form-control" value="{{ (float) $order->paid_amount > 0 ? min((float) ($order->init_order_amount ?: $order->order_amount), (float) $order->paid_amount) : ($order->init_order_amount ?: $order->order_amount) }}" required></label>
                                <label>الرسوم<input name="fee_amount" type="number" min="0" step="0.001" value="0" class="form-control" required></label>
                                <label>الخصومات<input name="discount_amount" type="number" min="0" step="0.001" value="0" class="form-control" required></label>
                                <label>متاح للسحب من<input name="credit_expires_on" type="date" min="{{ now()->addDay()->toDateString() }}" class="form-control" required></label>
                                <input type="hidden" name="reason" value="{{ $reason ?: 'إلغاء من العميل' }}">
                                <button class="btn btn--primary btn-sm">تسجيل الرد</button>
                            </form>
                        </details>
                    @endif
                </div>
            @endif
        </article>
    @empty
        <div class="oc-empty"><p>{{ request('q') ? 'لا توجد إلغاءات لهذا الطلب.' : 'لا توجد منتجات ملغاة.' }}</p></div>
    @endforelse
    {{ $items->links() }}
</div>
<style>
.oc-page{--oc-ink:#172942;--oc-muted:#5d6f88;--oc-line:#e1e8f2;--oc-brand:#1a428a}
.oc-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:14px;margin-bottom:16px}
.oc-sub{margin:0;color:var(--oc-muted);font-size:14px}
.oc-links{display:flex;flex-wrap:wrap;gap:8px}
.oc-search{display:flex;gap:8px;align-items:center;max-width:560px;margin-bottom:16px}
.oc-search .form-control,.oc-search .btn{min-height:42px}
.oc-search .btn{padding-inline:18px;border-radius:10px;font-weight:700}
.oc-card{margin-bottom:12px;padding:16px 18px;border:1px solid var(--oc-line);border-radius:14px;background:#fff}
.oc-card.needs-action{border-inline-start:4px solid #d97706}
.oc-row{display:flex;justify-content:space-between;align-items:baseline;gap:10px;margin-bottom:10px}
.oc-order{font-size:17px;font-weight:800;color:var(--oc-brand)}
.oc-date{color:var(--oc-muted);font-size:13px}
.oc-who{display:grid;grid-template-columns:2fr 1fr 1fr;gap:6px 18px;margin:0 0 12px}
.oc-who dt{font-size:12px;font-weight:600;color:var(--oc-muted)}
.oc-who dd{margin:0;font-weight:700;overflow-wrap:anywhere}
.oc-who a{color:var(--oc-ink);text-decoration:underline;text-decoration-color:#c4d2e6;text-underline-offset:3px}
.oc-who a:hover{color:var(--oc-brand);text-decoration-color:currentColor}
.oc-status{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px}
.oc-pill{display:inline-flex;padding:4px 12px;border-radius:999px;background:#eef2f7;color:var(--oc-muted);font-size:13px;font-weight:700}
.oc-pill.is-bad{background:#fdecec;color:#b42318}
.oc-pill.is-warn{background:#fff4e0;color:#b45309}
.oc-pill.is-info{background:#e8f0fd;color:#1a428a}
.oc-fee{font-size:14px;color:var(--oc-ink)}
.oc-fee strong{color:#b42318}
.oc-reason{flex-basis:100%;color:var(--oc-muted);font-size:13.5px}
.oc-actions{display:flex;flex-wrap:wrap;align-items:flex-start;gap:10px 14px;margin-top:12px;padding-top:12px;border-top:1px solid var(--oc-line)}
.oc-actions .btn{border-radius:10px;font-weight:700}
.oc-done{align-self:center;color:#15803d;font-weight:700;font-size:14px}
.oc-refund summary{list-style:none}
.oc-refund summary::-webkit-details-marker{display:none}
.oc-form{display:grid;grid-template-columns:repeat(4,minmax(120px,1fr));gap:8px;align-items:end;margin-top:10px}
.oc-form label{display:flex;flex-direction:column;gap:4px;margin:0;font-size:13px;font-weight:700}
.oc-empty{padding:40px 20px;text-align:center;border:1px dashed var(--oc-line);border-radius:14px;background:#fff;color:var(--oc-muted);font-weight:600}
@media(max-width:767px){.oc-who{grid-template-columns:1fr 1fr}.oc-who>div:first-child{grid-column:1/-1}.oc-form{grid-template-columns:1fr 1fr}}
[data-bs-theme="dark"] .oc-page{--oc-ink:#e6edf7;--oc-muted:#9fb0c8;--oc-line:#2c3a50}
[data-bs-theme="dark"] .oc-card,[data-bs-theme="dark"] .oc-empty{background:#162131}
</style>
@endsection

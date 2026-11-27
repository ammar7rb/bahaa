@extends('layouts.admin.app')
@section('title', 'طلبات أجهزة الائتمان')
@section('content')
<?php
    $tabs = ['submitted' => 'محتاجة رد', 'responded' => 'اترد عليها', 'all' => 'الكل'];
    $total = (int) $counts->sum();
    $tabCount = fn ($key) => $key === 'all' ? $total : (int) ($counts[$key] ?? 0);
?>
<div class="content container-fluid credit-board" dir="rtl">
    <header class="cb-head">
        <div>
            <h1 class="h2 mb-1">طلبات أجهزة الائتمان</h1>
            <p class="text-muted mb-0">العملاء اللي طلبوا جهاز بالتقسيط من صفحة المنتج. ردّك بيوصل للعميل في محادثة الدعم.</p>
        </div>
        <a href="{{ route('admin.products.credit-listings') }}" class="btn btn-outline-primary">الأجهزة المعروضة بالائتمان</a>
    </header>

    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <div class="cb-toolbar">
        <nav class="cb-tabs" aria-label="حالة الطلبات">
            @foreach($tabs as $key => $label)
                <a href="{{ route('admin.orders.credit-devices', array_filter(['status' => $key, 'q' => request('q')])) }}" @class(['is-active' => $status === $key]) @if($status === $key) aria-current="page" @endif>
                    {{ $label }} <strong>{{ $tabCount($key) }}</strong>
                </a>
            @endforeach
        </nav>
        <form method="get" class="cb-search" role="search">
            <input type="hidden" name="status" value="{{ $status }}">
            <input class="form-control" type="search" name="q" value="{{ request('q') }}" maxlength="100" placeholder="العميل، الموبايل، الجهاز أو رقم الطلب" aria-label="بحث في طلبات الائتمان">
            <button class="btn btn-primary" type="submit">بحث</button>
        </form>
    </div>

    <div class="cb-list">
        @forelse($requests as $credit)
            <?php
                $name = trim(($credit->customer?->f_name ?? '').' '.($credit->customer?->l_name ?? '')) ?: 'عميل #'.$credit->customer_id;
                $isNew = $credit->status === 'submitted';
            ?>
            <article @class(['cb-item', 'is-new' => $isNew])>
                <img src="{{ getStorageImages(path: $credit->product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="64" height="64" loading="lazy">
                <div class="cb-main">
                    <div class="cb-top">
                        <h2>{{ $credit->product?->name ?: 'جهاز اتشال من الكتالوج' }}</h2>
                        <span @class(['cb-state', 'is-new' => $isNew])>{{ $isNew ? 'محتاج رد' : 'اترد عليه' }}</span>
                    </div>
                    <dl class="cb-facts">
                        <div><dt>العميل</dt><dd><a href="{{ route('admin.customer.accounts.index', ['page' => 'list', 'customer_id' => $credit->customer_id]) }}">{{ $name }}</a></dd></div>
                        <div><dt>الموبايل</dt><dd><bdi dir="ltr">{{ $credit->customer?->phone ?: '—' }}</bdi></dd></div>
                        <div><dt>السعر وقت الطلب</dt><dd><bdi>{{ webCurrencyConverter(amount: (float) $credit->requested_product_price) }}</bdi></dd></div>
                        <div><dt>اتطلب في</dt><dd><time datetime="{{ $credit->created_at?->toIso8601String() }}">{{ $credit->created_at?->format('Y/m/d H:i') }}</time></dd></div>
                        <div><dt>رقم الطلب</dt><dd><bdi dir="ltr">{{ $credit->reference }}</bdi></dd></div>
                    </dl>
                    <p class="cb-message">{{ $credit->customer_message ?: 'العميل ماكتبش رسالة.' }}</p>

                    @if($isNew)
                        <form class="cb-reply" method="post" action="{{ route('admin.products.credit-requests.respond', $credit->id) }}" data-cb-reply>
                            @csrf
                            <label for="response-{{ $credit->id }}">ردّك على العميل</label>
                            <textarea id="response-{{ $credit->id }}" name="response" class="form-control" maxlength="189" rows="2" required placeholder="مثلًا: محتاجين صورة البطاقة وإثبات دخل عشان نكمل الطلب"></textarea>
                            <div class="cb-reply__foot">
                                <small data-cb-left>189 حرف متاح</small>
                                @if($credit->support_ticket_id)<a href="{{ route('admin.support-ticket.singleTicket', $credit->support_ticket_id) }}">فتح المحادثة</a>@endif
                                <button class="btn btn-primary" type="submit">إرسال الرد</button>
                            </div>
                        </form>
                    @else
                        <div class="cb-answer">
                            <p>{{ $credit->admin_response }}</p>
                            <small>{{ $credit->responder?->name ?: 'موظف #'.$credit->responded_by_admin_id }} · {{ $credit->responded_at?->format('Y/m/d H:i') }}@if($credit->support_ticket_id) · <a href="{{ route('admin.support-ticket.singleTicket', $credit->support_ticket_id) }}">المحادثة</a>@endif</small>
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <div class="cb-empty">
                <strong>{{ $status === 'submitted' ? 'مفيش طلبات مستنية رد' : 'مفيش طلبات هنا' }}</strong>
                <span>أول ما عميل يطلب جهاز بالائتمان هيظهر هنا.</span>
            </div>
        @endforelse
    </div>
    @if($requests->hasPages())<div class="mt-3">{{ $requests->links() }}</div>@endif
</div>
@endsection

@push('css_or_js')
<style>
.credit-board .cb-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:18px}
.credit-board .cb-toolbar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}
.credit-board .cb-tabs{display:flex;flex-wrap:wrap;gap:8px}
.credit-board .cb-tabs a{display:flex;align-items:center;gap:8px;padding:8px 14px;border:1px solid var(--v2-border,#dbe4f0);border-radius:50px;background:var(--v2-surface,#fff);color:var(--v2-fg,#33475f);font-weight:600;text-decoration:none}
.credit-board .cb-tabs strong{min-width:24px;padding:1px 7px;border-radius:50px;background:var(--v2-primary-soft,#eef3fb);color:var(--v2-fg,#172942);font-size:12px;text-align:center}
.credit-board .cb-tabs a.is-active{background:var(--v2-primary,#1a428a);border-color:var(--v2-primary,#1a428a);color:#fff}
.credit-board .cb-tabs a.is-active strong{background:var(--v2-surface,#fff);color:var(--v2-primary,#1a428a)}
.credit-board .cb-search{display:flex;gap:8px;flex:1 1 300px;max-width:460px}
.credit-board .cb-list{display:grid;gap:12px}
.credit-board .cb-item{display:grid;grid-template-columns:64px minmax(0,1fr);gap:16px;padding:18px;border:1px solid var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff)}
.credit-board .cb-item.is-new{border-inline-start:4px solid var(--v2-primary,#1a428a)}
.credit-board .cb-item>img{width:64px;height:64px;object-fit:contain;border:1px solid var(--v2-border,#dbe4f0);border-radius:12px;background:var(--v2-surface,#fff)}
.credit-board .cb-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px}
.credit-board .cb-top h2{margin:0;font-size:16px;font-weight:800;color:var(--v2-fg,#172942)}
.credit-board .cb-state{padding:3px 12px;border-radius:50px;background:#e1f4e8;color:#14603a;font-size:12px;font-weight:700}
.credit-board .cb-state.is-new{background:#fff3dd;color:#7a4b00}
.credit-board .cb-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px 18px;margin:0 0 10px}
.credit-board .cb-facts dt{font-size:12px;font-weight:600;color:var(--v2-fg-dim,#5a6b82)}
.credit-board .cb-facts dd{margin:2px 0 0;font-weight:700;color:var(--v2-fg,#172942)}
.credit-board .cb-message{margin:0 0 12px;padding:10px 12px;border-radius:10px;background:var(--v2-primary-softer,#fafcff);color:var(--v2-fg,#33475f);white-space:pre-line}
.credit-board .cb-reply label{display:block;margin-bottom:6px;font-weight:700;color:var(--v2-fg,#172942)}
.credit-board .cb-reply__foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:12px;margin-top:8px}
.credit-board .cb-reply__foot small{margin-inline-end:auto;color:var(--v2-fg-dim,#5a6b82)}
.credit-board .cb-answer{padding:10px 12px;border:1px solid #cfe6d8;border-radius:10px;background:#f3faf5}
.credit-board .cb-answer p{margin:0 0 4px;color:var(--v2-fg,#172942)}
.credit-board .cb-answer small{color:var(--v2-fg-dim,#5a6b82)}
.credit-board .cb-empty{display:flex;flex-direction:column;gap:4px;padding:48px 20px;border:1px dashed var(--v2-border,#dbe4f0);border-radius:14px;background:var(--v2-surface,#fff);text-align:center;color:var(--v2-fg-dim,#5a6b82)}
.credit-board .cb-empty strong{color:var(--v2-fg,#172942)}
@media(max-width:575px){.credit-board .cb-item{grid-template-columns:1fr}.credit-board .cb-item>img{width:52px;height:52px}}
</style>
@endpush

@push('script')
<script>
document.querySelectorAll('.credit-board [data-cb-reply]').forEach(function (form) {
    var field = form.querySelector('textarea');
    var left = form.querySelector('[data-cb-left]');
    field.addEventListener('input', function () { left.textContent = (189 - field.value.length) + ' حرف متاح'; });
    form.addEventListener('submit', function (event) {
        if (form.dataset.sent) { event.preventDefault(); return; }
        if (!window.confirm('الرد ده هيتبعت للعميل ومش هينفع يتعدل. تبعته؟')) { event.preventDefault(); return; }
        form.dataset.sent = '1';
        form.querySelector('button[type=submit]').disabled = true;
    });
});
</script>
@endpush

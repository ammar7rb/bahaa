@extends('layouts.vendor.app')
@section('title','إضافة المنتج لمساحة إعلانية')
@push('css_or_js')
<link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-order-lock.css') }}?v={{ filemtime(public_path('assets/back-end/css/vendor-order-lock.css')) }}">
@endpush
@section('content')
<div class="content container-fluid" dir="rtl">
    <section class="vo-unlock" aria-labelledby="vo-unlock-title">
        <h1 id="vo-unlock-title">إضافة المنتج لمساحة إعلانية</h1>
        @if($quote['already_unlocked'] ?? false)
            <p>تفاصيل الطلب متاحة بالفعل.</p>
            <a class="btn btn-primary" href="{{ route('vendor.orders.list', ['status' => 'all']) }}">ارجع للطلبات</a>
        @else
            <p>المنتج هيتحط في مساحة إعلانية، وتفاصيل الطلب هتظهر لك كاملة.</p>
            @if((int) $quote['extra_count'] === 0)
                <div class="vo-unlock__free"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> عندك مساحة فاضية؛ الإضافة من غير أي رسوم.</div>
            @else
                <dl class="vo-unlock__facts">
                    <div><dt>مساحات إضافية مطلوبة</dt><dd>{{ $quote['extra_count'] }}</dd></div>
                    <div><dt>سعر المساحة</dt><dd><bdi>{{ number_format((float) $quote['unit_price'], 2) }} ج.م</bdi></dd></div>
                    <div><dt>الإجمالي</dt><dd><bdi>{{ number_format((float) $quote['total'], 2) }} ج.م</bdi></dd></div>
                    <div><dt>يُخصم من رصيد المدفوعات</dt><dd><bdi>{{ number_format((float) $quote['wallet_debit'], 2) }} ج.م</bdi></dd></div>
                    @if((float) $quote['debt'] > 0)<div><dt>يُسجَّل مديونية</dt><dd><bdi>{{ number_format((float) $quote['debt'], 2) }} ج.م</bdi></dd></div>@endif
                </dl>
                <p class="mb-3">مساحاتك كلها مشغولة، فهتتضاف مساحة إضافية لحد نهاية باقتك. المديونية بتتسدد من الإيداع الجاي.</p>
            @endif
            <form method="post" action="{{ route('vendor.fulfillment.unlock', $id) }}" class="vo-unlock__actions">
                @csrf
                <input type="hidden" name="token" value="{{ $quote['token'] }}">
                <button class="btn btn-primary">{{ (int) $quote['extra_count'] === 0 ? 'أضف المنتج وافتح الطلب' : 'أضف المساحة وافتح الطلب' }}</button>
                <a class="btn btn-outline-secondary" href="{{ url()->previous() }}">رجوع</a>
            </form>
            <small>فتح التفاصيل مش معناه قبول الطلب؛ تقدر ترفضه قبل القبول من غير غرامة.</small>
        @endif
    </section>
</div>
@endsection

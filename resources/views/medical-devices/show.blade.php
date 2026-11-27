@extends(theme_base_path() === 'default' ? 'layouts.front-end.app' : 'theme-views.layouts.app')
@section('title', $device->name)
@include('medical-devices._styles')
@section('content')
<main class="container medical-device-catalog" dir="rtl">
<nav class="medical-device-crumbs" aria-label="breadcrumb"><a href="{{ route('medical-devices-accessories') }}">{{ __('operations.medical_devices') }}</a><span aria-hidden="true">/</span><span>{{ $device->name }}</span></nav>
@if(session('device_inquiry_id'))<div class="alert alert-success" role="status">تم استلام طلب الفحص وخصم الرسوم من محفظتك. هيوصلك التقرير الفني في الرسائل. <a href="{{ route('support-ticket.index', session('device_conversation_id')) }}">{{ __('operations.open_conversation') }}</a></div>@endif
@if(session('purchase_message'))<div class="alert alert-success" role="status">{{ session('purchase_message') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@php
    $origin = $device->origin_country ? (collect(COUNTRIES)->firstWhere('code', $device->origin_country)['name'] ?? $device->origin_country) : null;
    $gallery = collect($device->images ?? [])->map(fn ($image) => \Illuminate\Support\Facades\Storage::disk('public')->url($image))->values();
    $customer = auth('customer')->user();
    $fee = (float) $device->report_price;
    $balance = $customer ? (float) $customer->wallet_balance : 0.0;
    $specs = collect(preg_split('/\r\n|\r|\n/', (string) $device->specifications))->map(fn ($line) => trim($line))->filter()->values();
    $cartState = $deviceCart['state'] ?? 'unavailable';
    // With the cart available the last step is buying through it; otherwise the old purchase request stays.
    $viaCart = in_array($cartState, ['available', 'in_cart', 'ordered', 'sold_out'], true);
    if ($reportPurchase) {
        $reportReady = $reportPurchase->report_sent_at && !$reportPurchase->report_hidden_at;
        $step = $viaCart ? ($cartState === 'ordered' ? 5 : 4)
            : ($reportPurchase->purchase_requested_at ? 4 : ($reportReady ? 3 : ($reportPurchase->confirmed_at ? 2 : 1)));
        if (!$reportReady && $viaCart) $step = $reportPurchase->confirmed_at ? 2 : 1;
    }
@endphp
<div class="medical-device-detail">
    <section class="medical-device-gallery" aria-label="{{ $device->name }}">
        <div class="medical-device-stage"><img src="{{ $device->image_url }}" id="medical-device-main" class="medical-device-main-image" alt="{{ $device->name }}" width="600" height="450"></div>
        @if($gallery->count() > 1)<div class="medical-device-images">@foreach($gallery as $index => $url)<button type="button" class="medical-device-thumb{{ $index === 0 ? ' is-active' : '' }}" data-src="{{ $url }}" aria-label="{{ $device->name }} {{ $index + 1 }}"><img src="{{ $url }}" alt="" loading="lazy" width="80" height="80"></button>@endforeach</div>@endif
    </section>
    <section class="medical-device-info">
        <div class="md-tags">
            @if($device->device_condition)<span class="medical-device-chip medical-device-chip--{{ $device->device_condition === 'new' ? 'new' : 'used' }}">{{ $device->device_condition === 'new' ? 'جديد' : 'مستعمل' }}</span>@endif
            @if($origin)<span class="md-tag"><i class="fi fi-rr-world" aria-hidden="true"></i> صناعة {{ $origin }}</span>@endif
        </div>
        <h1 class="md-title">{{ $device->name }}</h1>
        @if($device->price !== null)<p class="md-price"><span>سعر الجهاز</span><bdi>{{ webCurrencyConverter($device->price) }}</bdi></p>@endif

        <div class="md-fee" aria-labelledby="md-fee-title">
            @if($reportPurchase)
                <h2 id="md-fee-title" class="md-fee-title">طلب الفحص بتاعك</h2>
                <ol class="md-steps">
                    @foreach([1 => 'يتم مراجعة طلبك', 2 => 'جاري إعداد التقرير الفني', 3 => 'التقرير الفني وصلك في الرسائل', 4 => $viaCart ? 'إضافة الجهاز للسلة والدفع' : 'طلب الشراء اتبعت'] as $index => $label)
                        <li class="{{ $index < $step ? 'is-done' : ($index === $step ? 'is-current' : '') }}" @if($index === $step) aria-current="step" @endif>{{ $label }}</li>
                    @endforeach
                </ol>
                @if($viaCart && $step >= 4)
                    @include('medical-devices._cart-action', ['device' => $device, 'cartState' => $cartState])
                @elseif($step === 4)<p class="md-fee-note">تم استلام طلبكم وسيتم التواصل معكم في أقرب وقت.</p>
                @elseif($step === 3)<form action="{{ route('medical-devices.purchase-request', $device) }}" method="post">@csrf<button type="submit" class="btn btn-primary medical-device-cta">طلب شراء الجهاز</button></form>@endif
            @elseif($fee > 0)
                <div class="md-fee-head">
                    <span class="md-fee-icon" aria-hidden="true"><i class="fi fi-rr-stethoscope"></i></span>
                    <div><h2 id="md-fee-title" class="md-fee-title">سعر الكشف والتقرير الفني</h2><p class="md-fee-note">فريقنا بيفحص الجهاز ويبعتلك تقرير فني مفصل عن حالته في الرسائل.</p></div>
                </div>
                <p class="md-fee-amount"><bdi>{{ webCurrencyConverter($fee) }}</bdi><small>بيتخصم من محفظة الموقع</small></p>
                <form action="{{ route('medical-devices.inquire', $device) }}" method="post" id="medical-device-inquiry">@csrf<input type="hidden" name="report_price" value="{{ $device->report_price }}">
                    <button type="{{ $customer ? 'button' : 'submit' }}" class="btn btn-primary medical-device-cta" @if($customer) data-md-open @endif><i class="fi fi-rr-file-medical-alt" aria-hidden="true"></i> اطلب الكشف والتقرير الفني</button>
                </form>
                @guest('customer')<p class="md-fee-note">{{ __('operations.sign_in_hint') }}</p>@endguest
            @else
                <p class="md-fee-note">الكشف والتقرير الفني مش متاحين للطلب حاليًا.</p>
            @endif
        </div>

        @if($device->description)<div class="medical-device-block"><h2>الوصف</h2><p class="medical-device-copy">{{ $device->description }}</p></div>@endif
        @if($specs->isNotEmpty())<div class="medical-device-block"><h2>{{ __('operations.specifications') }}</h2><ul class="md-specs">@foreach($specs as $spec)<li>{{ $spec }}</li>@endforeach</ul></div>@endif
    </section>
</div>

@if($customer && !$reportPurchase && $fee > 0)
<dialog class="md-dialog" id="md-confirm" aria-labelledby="md-confirm-title">
    <div class="md-dialog-body">
        <header><h2 id="md-confirm-title">تأكيد طلب الكشف</h2><button type="button" class="md-close" data-md-close aria-label="إغلاق">&times;</button></header>
        <dl class="md-sum">
            <div><dt>سعر الكشف</dt><dd><bdi>{{ webCurrencyConverter($fee) }}</bdi></dd></div>
            <div><dt>رصيد محفظتك</dt><dd><bdi>{{ webCurrencyConverter($balance) }}</bdi></dd></div>
            @if($balance >= $fee)<div class="is-total"><dt>رصيدك بعد الخصم</dt><dd><bdi>{{ webCurrencyConverter($balance - $fee) }}</bdi></dd></div>@endif
        </dl>
        @if($balance >= $fee)
            <p class="md-dialog-note">هيتم خصم <bdi>{{ webCurrencyConverter($fee) }}</bdi> من محفظتك، وبعدها يتم مراجعة طلبك ويوصلك التقرير الفني في الرسائل.</p>
            <footer><button type="button" class="btn btn-outline-secondary" data-md-close>إلغاء</button><button type="submit" form="medical-device-inquiry" class="btn btn-primary" data-md-submit>تأكيد وخصم من المحفظة</button></footer>
        @else
            <p class="md-dialog-warn" role="alert">رصيدك مش مكفي. اشحن محفظتك بـ <bdi>{{ webCurrencyConverter($fee - $balance) }}</bdi> على الأقل وارجع اطلب الكشف.</p>
            <footer><button type="button" class="btn btn-outline-secondary" data-md-close>إلغاء</button><a class="btn btn-primary" href="{{ route('wallet') }}">اشحن محفظتك</a></footer>
        @endif
    </div>
</dialog>
@endif
</main>@endsection
@push('script')<script>
document.querySelectorAll('.medical-device-thumb').forEach(function(b){b.addEventListener('click',function(){var m=document.getElementById('medical-device-main');if(m){m.src=b.dataset.src;}document.querySelectorAll('.medical-device-thumb').forEach(function(x){x.classList.remove('is-active');});b.classList.add('is-active');});});
(function(){
    var form=document.getElementById('medical-device-inquiry'), dialog=document.getElementById('md-confirm'), opener=document.querySelector('[data-md-open]');
    if(opener && dialog && dialog.showModal){
        opener.addEventListener('click',function(){dialog.showModal();});
        dialog.querySelectorAll('[data-md-close]').forEach(function(b){b.addEventListener('click',function(){dialog.close();});});
        dialog.addEventListener('close',function(){opener.focus();});
    }
    if(!form) return;
    form.addEventListener('submit',function(event){var b=document.querySelector('[data-md-submit]')||form.querySelector('button');if(b.disabled){event.preventDefault();return;}b.disabled=true;b.setAttribute('aria-busy','true');});
    window.addEventListener('pageshow',function(){document.querySelectorAll('[data-md-submit], #medical-device-inquiry button').forEach(function(b){b.disabled=false;b.removeAttribute('aria-busy');});});
})();
</script>@endpush

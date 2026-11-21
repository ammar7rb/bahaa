{{-- Buy now, pay later: what it is, how it works, the credit check, then the products. --}}
@php($bnplAr = getLanguageCode(country_code: getDefaultLanguage()) === 'ar')
<section class="bnpl-intro" aria-labelledby="bnpl-intro-title">
    <div class="bnpl-intro__main">
        <h2 id="bnpl-intro-title">{{ $bnplAr ? 'اشترِ المستلزمات والأجهزة اللي محتاجها، وقسّط ثمنها براحتك' : 'Get the supplies and devices you need, and pay in installments' }}</h2>
        @if(trim(strip_tags((string) $businessPage?->description)) !== '')
            <div class="bnpl-intro__copy">{!! $businessPage->description !!}</div>
        @endif
        <ol class="bnpl-steps">
            <li><span class="bnpl-steps__num">1</span><div><strong>{{ $bnplAr ? 'اطلب التحقق من الحد الائتماني' : 'Request a credit check' }}</strong><small>{{ $bnplAr ? 'بضغطة واحدة من حسابك.' : 'One tap from your account.' }}</small></div></li>
            <li><span class="bnpl-steps__num">2</span><div><strong>{{ $bnplAr ? 'اختر المنتج واطلب الائتمان' : 'Pick a product and request credit' }}</strong><small>{{ $bnplAr ? 'من المنتجات المتاحة بالتقسيط تحت.' : 'From the installment products below.' }}</small></div></li>
            <li><span class="bnpl-steps__num">3</span><div><strong>{{ $bnplAr ? 'فريق الائتمان يتواصل معك' : 'Our credit team contacts you' }}</strong><small>{{ $bnplAr ? 'ونتفق على خطة السداد المناسبة.' : 'And agrees the right payment plan.' }}</small></div></li>
        </ol>
    </div>
    <aside class="bnpl-check" aria-label="{{ $bnplAr ? 'التحقق من الحد الائتماني' : 'Credit check' }}">
        <span class="bnpl-check__icon" aria-hidden="true"><i class="bi bi-shield-check"></i></span>
        <h3>{{ $bnplAr ? 'اعرف حدك الائتماني' : 'Know your credit limit' }}</h3>
        <ul class="bnpl-check__list">
            <li><i class="bi bi-check2" aria-hidden="true"></i>{{ $bnplAr ? 'الطلب من حسابك بضغطة واحدة' : 'Request it from your account in one tap' }}</li>
            <li><i class="bi bi-check2" aria-hidden="true"></i>{{ $bnplAr ? 'فريق الائتمان بيراجع طلبك ويتواصل معاك' : 'Our credit team reviews it and contacts you' }}</li>
            <li><i class="bi bi-check2" aria-hidden="true"></i>{{ $bnplAr ? 'خطة السداد بتتحدد معاك' : 'The payment plan is agreed with you' }}</li>
        </ul>
        @include('theme-views.partials._care-credit-request')
    </aside>
</section>
@include('theme-views.partials._care-credit-products')
<style>
.care-bnpl-page .bnpl-intro{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(280px,1fr);gap:20px;align-items:start;margin-top:24px;text-align:start}
.care-bnpl-page .bnpl-intro__main{padding:clamp(22px,3vw,34px);border:1px solid #dce4ef;border-radius:22px;background:#fff}
.care-bnpl-page .bnpl-eyebrow{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:50px;background:#eaf1fb;color:#1a428a;font-size:13px;font-weight:700}
.care-bnpl-page .bnpl-intro h2{margin:0 0 10px;font-size:clamp(22px,2.4vw,30px);font-weight:800;line-height:1.5;color:#172942}
.care-bnpl-page .bnpl-intro__copy{color:#52627a;font-size:16px;line-height:1.9;max-width:62ch}
.care-bnpl-page .bnpl-intro__copy p{margin:0 0 6px}
.care-bnpl-page .bnpl-steps{list-style:none;margin:20px 0 0;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.care-bnpl-page .bnpl-steps li{display:flex;gap:10px;align-items:flex-start;padding:14px;border-radius:16px;background:#f4f8fd}
.care-bnpl-page .bnpl-steps__num{display:grid;place-items:center;flex:0 0 32px;width:32px;height:32px;border-radius:50%;background:#1a428a;color:#fff;font-weight:800}
.care-bnpl-page .bnpl-steps div{display:flex;flex-direction:column;gap:2px;min-width:0}
.care-bnpl-page .bnpl-steps strong{font-size:14px;color:#172942;line-height:1.5}
.care-bnpl-page .bnpl-steps small{font-size:12px;color:#52627a}
.care-bnpl-page .bnpl-check{position:sticky;top:96px;padding:24px;border-radius:22px;background:linear-gradient(160deg,#173556,#1f4b80);color:#fff}
.care-bnpl-page .bnpl-check__icon{display:grid;place-items:center;width:52px;height:52px;border-radius:16px;background:rgba(255,255,255,.14);font-size:24px}
.care-bnpl-page .bnpl-check h3{margin:14px 0 10px;font-size:20px;font-weight:800;color:#fff}
.care-bnpl-page .bnpl-check__list{list-style:none;margin:0 0 18px;padding:0;display:grid;gap:8px}
.care-bnpl-page .bnpl-check__list li{display:flex;align-items:center;gap:8px;color:#d9e6f4;font-size:14px}
.care-bnpl-page .bnpl-check__list .bi{color:#7dd3a8;font-size:18px}
.care-bnpl-page .bnpl-check .care-credit-action{margin:0}
.care-bnpl-page .bnpl-check .care-credit-cta{width:100%;min-height:52px;border:0;border-radius:14px;background:#fff;color:#173556;font-weight:800;font-size:16px}
.care-bnpl-page .bnpl-check .care-credit-cta:hover{background:#eaf1fb;color:#173556}
.care-bnpl-page .bnpl-check .care-credit-signup{margin:12px 0 0;font-size:13px;line-height:1.7;color:#d9e6f4}
.care-bnpl-page .bnpl-check .care-credit-status{margin:12px 0 0;padding:12px;border-radius:12px;background:rgba(255,255,255,.12);color:#fff;font-size:14px;line-height:1.7}
@media(max-width:991px){.care-bnpl-page .bnpl-intro{grid-template-columns:minmax(0,1fr)}.care-bnpl-page .bnpl-check{position:static}}
@media(max-width:575px){.care-bnpl-page .bnpl-steps{grid-template-columns:minmax(0,1fr)}}
</style>

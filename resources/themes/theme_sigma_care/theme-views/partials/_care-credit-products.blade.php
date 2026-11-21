@php
    try {
        $creditProducts = \App\Models\Product::query()
            ->where('added_by', 'admin')->where('status', 1)->where('request_status', 1)
            ->where('is_credit_listing', true)->latest('id')->limit(48)->get();
    } catch (\Throwable $creditProductsError) {
        report($creditProductsError);
        $creditProducts = collect();
    }
    $creditCustomer = auth('customer')->check();
@endphp
<section class="care-credit-products" id="credit-products" aria-labelledby="care-credit-products-title">
    <div class="care-credit-products__head">
        <div>
            <h2 id="care-credit-products-title">منتجات متاحة بالتقسيط</h2>
            <p>اختر المنتج واضغط «طلب ائتمان»، وفريق الائتمان هيتواصل معاك بعد مراجعة الطلب.</p>
        </div>
        @if($creditProducts->isNotEmpty())<span class="care-credit-products__count">{{ $creditProducts->count() }} منتج</span>@endif
    </div>

    @if(session('credit_request_notice'))
        <div class="alert alert-info care-credit-products__notice" role="status">{{ session('credit_request_notice') }}</div>
    @endif

    @if($creditProducts->isEmpty())
        <div class="care-credit-products__empty"><i class="bi bi-box-seam" aria-hidden="true"></i><p>مفيش منتجات تقسيط متاحة دلوقتي. تقدر تطلب التحقق من حدك الائتماني وهنتواصل معاك.</p></div>
    @else
        <div class="care-credit-products__grid">
            @foreach($creditProducts as $creditProduct)
                <article class="care-credit-card">
                    <a href="{{ route('product', $creditProduct->slug) }}" class="care-credit-card__imglink" tabindex="-1" aria-hidden="true">
                        <img class="care-credit-card__img" loading="lazy" width="300" height="300" src="{{ getStorageImages(path: $creditProduct->thumbnail_full_url, type: 'product') }}" alt="">
                        <span class="care-credit-card__badge">بالتقسيط</span>
                    </a>
                    <div class="care-credit-card__body">
                        <h3 class="care-credit-card__name"><a href="{{ route('product', $creditProduct->slug) }}">{{ $creditProduct->name }}</a></h3>
                        <p class="care-credit-card__price"><small>السعر</small> <bdi>{{ webCurrencyConverter(amount: $creditProduct->unit_price) }}</bdi></p>
                        <a class="btn btn-primary care-credit-card__cta" href="{{ route('product', $creditProduct->slug) }}">طلب ائتمان</a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
<style>
    .care-credit-products{margin-top:28px;padding:clamp(20px,3vw,32px);border:1px solid #dce4ef;border-radius:22px;background:#fff;text-align:start}
    .care-credit-products__head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:18px}
    .care-credit-products__head h2{font-size:clamp(20px,2.2vw,26px);font-weight:800;margin:0 0 4px;color:#172942}
    .care-credit-products__head p{color:#52627a;margin:0;font-size:15px}
    .care-credit-products__count{padding:4px 12px;border-radius:50px;background:#eaf1fb;color:#1a428a;font-weight:700;font-size:13px}
    .care-credit-products__grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:16px}
    .care-credit-card{display:flex;flex-direction:column;border:1px solid #e3e9f2;border-radius:18px;overflow:hidden;background:#fff;transition:border-color .16s,box-shadow .2s}
    .care-credit-card:hover{border-color:#b9cdea;box-shadow:0 12px 28px -18px rgba(16,42,90,.45)}
    .care-credit-card__imglink{position:relative;display:block;padding:14px;background:#f5f8fd}
    .care-credit-card__img{display:block;width:100%;aspect-ratio:1;object-fit:contain}
    .care-credit-card__badge{position:absolute;top:12px;inset-inline-start:12px;padding:3px 10px;border-radius:50px;background:#1a428a;color:#fff;font-size:12px;font-weight:700}
    .care-credit-card__body{display:flex;flex-direction:column;gap:8px;padding:14px;flex:1}
    .care-credit-card__name{font-size:15px;font-weight:700;margin:0;line-height:1.6;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
    .care-credit-card__name a{color:#172942;text-decoration:none}
    .care-credit-card__name a:hover{color:#1a428a}
    .care-credit-card__price{margin:0;font-weight:800;font-size:18px;color:#1a428a}
    .care-credit-card__price small{font-size:12px;font-weight:600;color:#64748b}
    .care-credit-card__cta{margin-top:auto;min-height:44px;border-radius:12px;font-weight:700}
    .care-credit-products__empty{display:flex;flex-direction:column;align-items:center;gap:8px;padding:32px;text-align:center;color:#52627a}
    .care-credit-products__empty .bi{font-size:34px;color:#9fb6d8}
    .care-credit-products__empty p{margin:0}
    @media(max-width:575px){.care-credit-products__grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.care-credit-card__body{padding:10px}}
</style>

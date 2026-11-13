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
        <h2 id="care-credit-products-title">منتجات متاحة بالتقسيط والدفع لاحقًا</h2>
        <p>اختر المنتج واضغط «طلب ائتمان»، وسيتواصل معك فريق الائتمان بعد مراجعة الطلب. إرسال الطلب لا يعني الموافقة على التمويل.</p>
    </div>

    @if(session('credit_request_notice'))
        <div class="alert alert-info care-credit-products__notice" role="status">{{ session('credit_request_notice') }}</div>
    @endif

    @if($creditProducts->isEmpty())
        <p class="care-credit-products__empty">لا توجد منتجات ائتمان متاحة حاليًا. يمكنك إرسال طلب التحقق من الحد الائتماني وسنتواصل معك.</p>
    @else
        <div class="care-credit-products__grid">
            @foreach($creditProducts as $creditProduct)
                <article class="care-credit-card">
                    <img class="care-credit-card__img" loading="lazy" width="300" height="300"
                         src="{{ getStorageImages(path: $creditProduct->thumbnail_full_url, type: 'product') }}"
                         alt="{{ $creditProduct->name }}">
                    <div class="care-credit-card__body">
                        <h3 class="care-credit-card__name">{{ $creditProduct->name }}</h3>
                        <p class="care-credit-card__price">{{ webCurrencyConverter(amount: $creditProduct->unit_price) }}</p>
                        @if($creditCustomer)
                            <details class="care-credit-card__request">
                                <summary class="btn btn-primary w-100">طلب ائتمان</summary>
                                <form method="post" action="{{ route('credit-requests.store', $creditProduct->id) }}" class="care-credit-card__form">
                                    @csrf
                                    <label class="form-label" for="credit-msg-{{ $creditProduct->id }}">ملاحظة للإدارة (اختياري)</label>
                                    <textarea class="form-control" id="credit-msg-{{ $creditProduct->id }}" name="message" maxlength="189" rows="2" placeholder="مثال: أرغب في التقسيط على 6 أشهر"></textarea>
                                    <button type="submit" class="btn btn-primary w-100">إرسال طلب الائتمان</button>
                                </form>
                            </details>
                        @else
                            <button class="btn btn-primary w-100" type="button" data-bs-toggle="modal" data-bs-target="#registerModal">طلب ائتمان</button>
                            <small class="care-credit-card__hint">سجّل الدخول أو أنشئ حسابًا لإرسال الطلب.</small>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
<style>
    .care-credit-products{margin-top:2rem;text-align:start}
    .care-credit-products__head h2{font-size:1.4rem;font-weight:700;margin-bottom:.35rem}
    .care-credit-products__head p{color:#5b6b82;margin-bottom:1rem}
    .care-credit-products__grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:1rem}
    .care-credit-card{display:flex;flex-direction:column;border:1px solid #e3e9f2;border-radius:14px;overflow:hidden;background:#fff;box-shadow:0 2px 10px rgba(16,42,90,.06)}
    .care-credit-card__img{width:100%;aspect-ratio:1;object-fit:cover;background:#f3f6fb}
    .care-credit-card__body{display:flex;flex-direction:column;gap:.5rem;padding:.9rem;flex:1}
    .care-credit-card__name{font-size:1rem;font-weight:600;margin:0}
    .care-credit-card__price{font-weight:700;color:#1b428a;margin:0 0 .25rem}
    .care-credit-card__request{margin-top:auto}
    .care-credit-card__request summary{list-style:none;cursor:pointer}
    .care-credit-card__request summary::-webkit-details-marker{display:none}
    .care-credit-card__form{display:flex;flex-direction:column;gap:.5rem;margin-top:.6rem}
    .care-credit-card__hint{color:#5b6b82}
    .care-credit-products__empty{color:#5b6b82}
</style>

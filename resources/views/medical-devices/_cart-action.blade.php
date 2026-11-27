{{-- Buying a reported device through the normal cart. Needs $device and $cartState (MedicalDeviceCartService::state). --}}
<div class="md-cart-action">
    @if($cartState === 'available')
        <p class="md-cart-price"><span>سعر الجهاز</span><bdi>{{ webCurrencyConverter((float) $device->price) }}</bdi></p>
        <div class="md-cart-buttons">
            <form action="{{ route('medical-devices.add-to-cart', $device->id) }}" method="post" data-md-cart>@csrf<input type="hidden" name="go" value="checkout">
                <button type="submit" class="btn btn-primary md-cart-btn"><i class="fi fi-rr-shopping-cart-add" aria-hidden="true"></i> أضف الجهاز لسلة المشتريات</button>
            </form>
        </div>
        <p class="md-cart-note">هيتضاف للسلة وتكمّل الدفع عادي زي أي طلب.</p>
    @elseif($cartState === 'in_cart')
        <p class="md-cart-ok"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> الجهاز في سلة المشتريات.</p>
        <a class="btn btn-primary md-cart-btn" href="{{ route('shop-cart') }}"><i class="fi fi-rr-shopping-cart" aria-hidden="true"></i> كمّل الدفع</a>
    @elseif($cartState === 'ordered')
        <p class="md-cart-ok"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> طلبت الجهاز.</p>
        <a class="btn btn-outline-primary md-cart-btn" href="{{ route('account-oder') }}">تابع طلبك</a>
    @elseif($cartState === 'sold_out')
        <p class="md-cart-note">الجهاز ده اتباع. تواصل مع فريق الدعم لو محتاج جهاز زيه.</p>
    @endif
</div>
@once
<style>
.md-cart-action{display:grid;gap:.6rem}
.md-cart-price{display:flex;justify-content:space-between;align-items:baseline;gap:1rem;margin:0;padding:.6rem .9rem;border-radius:10px;background:#f4f7fb}
.md-cart-price span{color:#5b6b82;font-weight:600;font-size:.9rem}.md-cart-price bdi{font-size:1.25rem;font-weight:800;color:#1a428a}
.md-cart-buttons form{margin:0}
.md-cart-btn{display:flex;align-items:center;justify-content:center;gap:.5rem;width:100%;min-height:46px;border-radius:10px;font-weight:700;text-decoration:none}
.md-cart-action .btn-primary{background:#1a428a;border-color:#1a428a;color:#fff}
.md-cart-note{margin:0;font-size:.85rem;line-height:1.8;color:#5b6b82}
.md-cart-ok{display:flex;align-items:center;gap:.4rem;margin:0;color:#14803c;font-weight:700}
</style>
<script>
document.addEventListener('submit', function (event) {
    var form = event.target.closest('[data-md-cart]'); if (!form) return;
    var button = form.querySelector('button'); if (button.disabled) { event.preventDefault(); return; }
    button.disabled = true; button.setAttribute('aria-busy', 'true');
});
</script>
@endonce

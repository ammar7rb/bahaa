{{-- Packages are paid from the payments balance only. Transfers only top up that balance (on the payments balance page), then the vendor pays here. --}}
@php
    $pkgPrice = (float) $package->package_price;
    $pkgEnough = $operatingBalance >= $pkgPrice;
    $pkgShortfall = max(0, $pkgPrice - $operatingBalance);
@endphp
<dialog id="package-payment-{{ $package->id }}" class="vendor-payment-dialog pkg-pay" aria-labelledby="payment-title-{{ $package->id }}">
    <header class="vendor-payment-dialog-header"><h2 id="payment-title-{{ $package->id }}" data-payment-title>الاشتراك في {{ $package->name }}</h2><div class="vendor-payment-header-actions"><button type="button" class="vendor-payment-back" data-payment-back hidden></button><button type="button" data-payment-close aria-label="إغلاق">&times;</button></div></header>
    <div class="vendor-payment-options" hidden></div>
    <dl class="pkg-pay__receipt">
        <div><dt>سعر الباقة</dt><dd><bdi>{{ webCurrencyConverter(amount: $pkgPrice) }}</bdi></dd></div>
        <div><dt>رصيد المدفوعات الحالي</dt><dd><bdi>{{ webCurrencyConverter(amount: $operatingBalance) }}</bdi></dd></div>
        @if($pkgEnough)
            <div class="pkg-pay__total"><dt>الرصيد بعد الدفع</dt><dd><bdi>{{ webCurrencyConverter(amount: $operatingBalance - $pkgPrice) }}</bdi></dd></div>
        @else
            <div class="pkg-pay__total is-short"><dt>المبلغ الناقص</dt><dd><bdi>{{ webCurrencyConverter(amount: $pkgShortfall) }}</bdi></dd></div>
        @endif
    </dl>
    @if($pkgEnough)
        <form method="post" action="{{ route('vendor.packages.pay') }}">@csrf
            <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="package_id" value="{{ $package->id }}">
            <input type="hidden" name="expected_package_price" value="{{ number_format($pkgPrice, 2, '.', '') }}">
            <input type="hidden" name="payment_method" value="operating_balance">
            <button class="btn btn--primary pkg-pay__cta" @disabled($summary['pending_review'])>ادفع {{ webCurrencyConverter(amount: $pkgPrice) }} من رصيد المدفوعات</button>
        </form>
        <p class="pkg-pay__note">يتم خصم المبلغ وتفعيل الباقة فورًا.</p>
    @else
        <ol class="pkg-pay__steps">
            <li>اشحن رصيد المدفوعات بمبلغ <bdi>{{ webCurrencyConverter(amount: $pkgShortfall) }}</bdi> على الأقل عن طريق إنستا باي أو المحفظة الإلكترونية.</li>
            <li>بعد تأكيد الشحن ارجع هنا وادفع الباقة من الرصيد.</li>
        </ol>
        <a class="btn btn--primary pkg-pay__cta" href="{{ route('vendor.balance.payments') }}">شحن رصيد المدفوعات</a>
    @endif
</dialog>
@once
<style>
.pkg-pay{max-width:520px}
.pkg-pay .vendor-payment-dialog-header h2{font-size:21px}
.pkg-pay__receipt{display:grid;gap:0;margin:0 0 18px;border:1px solid #e1e8f2;border-radius:16px;overflow:hidden}
.pkg-pay__receipt>div{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:14px 18px;border-bottom:1px solid #edf1f7}
.pkg-pay__receipt>div:last-child{border-bottom:0}
.pkg-pay__receipt dt{margin:0;font-weight:600;color:#52627a}
.pkg-pay__receipt dd{margin:0;font-weight:800;font-size:16px;color:#172942}
.pkg-pay__total{background:#f1f6fd}
.pkg-pay__total dd{font-size:19px!important;color:#1a428a!important}
.pkg-pay__total.is-short{background:#fff5f0}
.pkg-pay__total.is-short dd{color:#c2410c!important}
.pkg-pay__steps{margin:0 0 18px;padding-inline-start:20px;color:#334155;line-height:1.9}
.pkg-pay__cta{display:flex;width:100%;min-height:50px;align-items:center;justify-content:center;border-radius:14px;font-size:16px;font-weight:800}
.pkg-pay__note{margin:10px 0 0;text-align:center;color:#64748b;font-size:13px}
html[data-vendor-theme="dark"] .pkg-pay__receipt dd{color:#edf3ff}
html[data-vendor-theme="dark"] .pkg-pay__total,html[data-vendor-theme="dark"] .pkg-pay__total.is-short{background:rgba(255,255,255,.05)}
</style>
@endonce

@php($eligibility = $row['fulfillment_eligibility'])
@php($fullyLocked = (bool) ($eligibility['details_locked'] ?? false))
@php($lockHasPackage = app(\App\Services\VendorFulfillmentUnlockService::class)->hasActivePackage((int) auth('seller')->id()))
@php($lockPortion = collect($eligibility['portions'] ?? [])->first(fn ($portion) => in_array($portion['status'] ?? null, ['locked', 'pending_vendor'], true)))
<section class="vo-lock" dir="rtl" aria-labelledby="vo-lock-title-{{ $row['id'] }}">
    <div class="vo-lock__head">
        <span class="vo-lock__badge" aria-hidden="true"><i class="fi fi-rr-lock"></i></span>
        <div>
            @if($lockHasPackage)
                <h3 id="vo-lock-title-{{ $row['id'] }}" class="vo-lock__title">{{ $fullyLocked ? 'عندك طلب جديد، والمنتج خارج مساحاتك الإعلانية' : 'جزء من الطلب لمنتج خارج مساحاتك الإعلانية' }}</h3>
                <p class="vo-lock__sub">أضف المنتج إلى مساحة إعلانية لتظهر لك تفاصيل الطلب كاملة.</p>
            @else
                <h3 id="vo-lock-title-{{ $row['id'] }}" class="vo-lock__title">{{ $fullyLocked ? 'عندك طلب جديد في انتظارك!' : 'جزء من الطلب في انتظار الباقة' }}</h3>
                <p class="vo-lock__sub">لازم تشترك في باقة أولًا، وبعدها تضيف المنتج لمساحة إعلانية وتفتح الطلب.</p>
            @endif
        </div>
    </div>

    <div class="vo-lock__amount">
        <span>{{ $fullyLocked ? 'إجمالي الطلب المستحق لك' : 'إجمالي الجزء المخفي' }}</span>
        <strong><bdi>{{ webCurrencyConverter($eligibility['restricted_amount']) }}</bdi></strong>
    </div>

    <div class="vo-lock__preview" aria-hidden="true">
        <div class="vo-lock__skeleton">
            <div class="vo-lock__row"><i></i><b style="width:46%"></b><b style="width:18%"></b></div>
            <div class="vo-lock__row"><i></i><b style="width:58%"></b><b style="width:14%"></b></div>
            <div class="vo-lock__row"><i></i><b style="width:38%"></b><b style="width:20%"></b></div>
            <div class="vo-lock__row vo-lock__row--wide"><b style="width:70%"></b></div>
            <div class="vo-lock__row vo-lock__row--wide"><b style="width:52%"></b></div>
        </div>
        <div class="vo-lock__veil"><span class="vo-lock__veil-icon"><i class="fi fi-rr-lock"></i></span><strong>التفاصيل مخفية</strong><small>المنتجات • بيانات العميل • عنوان التسليم</small></div>
    </div>


    <div class="vo-lock__actions">
        @if($lockHasPackage && $lockPortion)
            <a class="vo-lock__cta" href="{{ route('vendor.fulfillment.quote', $lockPortion['id']) }}">أضف المنتج لمساحة إعلانية وافتح الطلب</a>
            <a class="vo-lock__link" href="{{ route('vendor.packages.slots') }}">إدارة المساحات الإعلانية</a>
            <small class="vo-lock__note">لو مساحاتك كلها مشغولة، هتقدر تضيف مساحة إضافية بمبلغ يظهر لك قبل التأكيد.</small>
        @else
            <a class="vo-lock__cta" href="{{ route('vendor.packages.index') }}">اشترك في باقة</a>
        @endif
    </div>
</section>

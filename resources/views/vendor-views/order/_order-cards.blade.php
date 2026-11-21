{{-- Vendor order list: one large card per order, details open on the order page. --}}
@php
    $vcStatus = ['pending' => 'بانتظار المراجعة', 'confirmed' => 'تم التأكيد', 'processing' => 'جارٍ التجهيز', 'out_for_delivery' => 'في الطريق', 'delivered' => 'تم التسليم', 'canceled' => 'ملغي', 'returned' => 'مرتجع', 'failed' => 'تعذّر التسليم'];
    $vcPortion = ['available' => 'بانتظار قرارك', 'accepted' => 'جارٍ التجهيز', 'preparing' => 'جارٍ التجهيز', 'ready' => 'جاهز للتسليم', 'shipping' => 'في الطريق', 'delivered' => 'تم التسليم', 'rejected' => 'مرفوض', 'canceled' => 'ملغي', 'reassigned' => 'أُعيد تعيينه', 'locked' => 'مقفول', 'pending_vendor' => 'معلق من جهتك'];
@endphp
<div class="vc-list">
@foreach($orders as $row)
    @php
        $vcLocked = (bool) ($row['details_locked'] ?? false);
        $vcEligibility = $row['fulfillment_eligibility'] ?? null;
        $vcPortions = collect($vcEligibility['portions'] ?? []);
        $vcPortionStatus = $vcPortions->pluck('status')->first(fn ($s) => !in_array($s, ['rejected', 'canceled', 'reassigned'], true)) ?? $vcPortions->pluck('status')->first();
        $vcLabel = $vcLocked ? 'مقفول' : ($vcPortionStatus ? ($vcPortion[$vcPortionStatus] ?? $vcPortionStatus) : ($vcStatus[$row['order_status']] ?? $row['order_status']));
        $vcTone = $vcLocked ? 'lock' : (in_array($vcPortionStatus ?? $row['order_status'], ['delivered'], true) ? 'good' : (in_array($vcPortionStatus ?? $row['order_status'], ['rejected', 'canceled', 'returned', 'failed'], true) ? 'bad' : (($vcPortionStatus ?? '') === 'available' ? 'warn' : 'info')));
        $vcGoods = $vcLocked ? null : (float) ($row['vendor_procurement_amount'] ?? $row['total_product_price'] ?? 0);
        $vcShipping = $vcLocked ? null : (float) ($row['shipping_seller_entitlement'] ?? 0);
        $vcTotal = $vcLocked ? (float) ($row['restricted_amount'] ?? $row['order_amount'] ?? 0) : $vcGoods + $vcShipping;
        $vcLines = collect($row['order_details'] ?? []);
        $vcDate = !empty($row['forwarded_at']) ? \Carbon\Carbon::parse($row['forwarded_at']) : (!empty($row['created_at']) ? \Carbon\Carbon::parse($row['created_at']) : null);
        $vcUrl = route('vendor.orders.details', $row['id']);
    @endphp
    <article class="vc-card {{ $vcLocked ? 'is-locked' : '' }}">
        <header class="vc-band">
            <div>
                @if($vcDate)<time datetime="{{ $vcDate->toIso8601String() }}">{{ $vcDate->format('Y/m/d') }}</time>@endif
                <a href="{{ $vcUrl }}"><strong>طلب <bdi dir="ltr">#{{ $row['id'] }}</bdi></strong></a>
            </div>
            <div class="vc-band__amount">
                <small>{{ $vcLocked ? 'إجمالي الطلب المستحق لك' : 'مستحقك' }}</small>
                <strong><bdi>{{ webCurrencyConverter($vcTotal) }}</bdi></strong>
                @unless($vcLocked)<small class="vc-band__split"><bdi>{{ webCurrencyConverter($vcGoods) }}</bdi> منتجات + <bdi>{{ webCurrencyConverter($vcShipping) }}</bdi> شحن</small>@endunless
            </div>
        </header>
        <dl class="vc-facts">
            <div><dt>الحالة</dt><dd><span class="vc-pill vc-pill--{{ $vcTone }}">{{ $vcLabel }}</span></dd></div>
            <div><dt>المنتجات</dt><dd>{{ $vcLocked ? 'مخفية' : $vcLines->sum('qty').' قطعة' }}</dd></div>
            @if(!$vcLocked && !empty($row['shipping_address_data']['city'] ?? $row['shipping_address_data']['state'] ?? null))<div><dt>التسليم إلى</dt><dd>{{ implode('، ', array_filter([$row['shipping_address_data']['state'] ?? '', $row['shipping_address_data']['city'] ?? ''])) }}</dd></div>@endif
        </dl>
        @if($vcLocked)
            <div class="vc-locked">
                <i class="fi fi-rr-lock" aria-hidden="true"></i>
                <span>تفاصيل الطلب مخفية — المنتج لازم يكون في مساحة إعلانية.</span>
            </div>
        @else
            <div class="vc-products">
                @foreach($vcLines->take(3) as $line)
                    <div class="vc-product">
                        <img src="{{ getStorageImages(path: data_get($line, 'product_details.thumbnail_full_url'), type: 'product') }}" alt="" width="64" height="64" loading="lazy">
                        <div><strong>{{ data_get($line, 'product_details.name', 'منتج') }}</strong><span>الكمية: {{ $line['qty'] }}@if($line['price_available'] ?? false) · سعر التوريد <bdi>{{ webCurrencyConverter($line['price']) }}</bdi>@endif</span></div>
                    </div>
                @endforeach
                @if($vcLines->count() > 3)<p class="vc-more">و{{ $vcLines->count() - 3 }} منتجات أخرى</p>@endif
            </div>
        @endif
        <footer class="vc-foot">
            <a class="vc-open" href="{{ $vcUrl }}">{{ $vcLocked ? 'افتح الطلب' : 'عرض التفاصيل' }} <i class="fi fi-rr-angle-small-left" aria-hidden="true"></i></a>
        </footer>
    </article>
@endforeach
</div>

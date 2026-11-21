{{-- One customer checkout = one order on this page, even when several vendors fulfil it. --}}
@php
    $coParts = app(\App\Services\CustomerOrderGroupService::class)->siblings($order, ['details.productAllStatus', 'seller.shop', 'customer', 'workItems']);
    $coLead = $coParts->first() ?? $order;
    $coVendorCount = $coParts->map(fn ($part) => $part->seller_is.':'.$part->seller_id)->unique()->count();
    $coPaid = $coParts->every(fn ($part) => $part->payment_status === 'paid');
    $coRejected = $coParts->contains(fn ($part) => $part->activation_status === 'offline_payment_rejected');
    $coTotal = (float) $coParts->sum('order_amount');
    $coShipping = (float) $coParts->sum('shipping_cost');
    $coLineCount = (int) $coParts->sum(fn ($part) => $part->details->count());
    $coEligibility = app(\App\Services\VendorFulfillmentEligibilityService::class);
    $coAccess = app(\App\Services\VendorAdvertisingAccessService::class);
    $coPricing = app(\App\Services\OrderVendorPricingService::class);
    $coMoney = fn ($amount) => webCurrencyConverter((float) $amount);
    $coToday = now()->startOfDay();
    $coDefaultDate = function ($part) use ($coToday) {
        $value = $part->expected_delivery_date ?: $part->shipping_eta_to;
        $parsed = $value ? \Carbon\Carbon::parse($value)->startOfDay() : null;
        return ($parsed && $parsed->gte($coToday) ? $parsed : $coToday->copy()->addDays(7))->format('Y-m-d');
    };
    $coRows = [];
    $coCounter = 0;
    foreach ($coParts as $part) {
        $pricing = $coPricing->summary($part, null, true);
        $vendor = $part->seller_is === 'seller' ? $part->seller : null;
        $slots = $coEligibility->available() && $vendor
            ? collect($pricing['lines'])->mapWithKeys(fn ($line) => [$line['line_id'] => (bool) $coEligibility->slotFor((int) $part->seller_id, (int) $line['product_id'])])
            : collect();
        $from = $coCounter + 1;
        $coCounter += max(1, count($pricing['lines']));
        $coRows[] = [
            'part' => $part, 'pricing' => $pricing, 'vendor' => $vendor, 'slots' => $slots,
            'title' => $coCounter > $from ? 'المنتجات '.$from.'–'.$coCounter : 'منتج '.$from,
            'no_package' => $vendor && $coAccess->requiresSubscription((int) $part->seller_id),
            'released' => $part->admin_order_review_status === 'approved',
            'special' => $vendor && (app(\App\Services\OrderItemReassignmentService::class)->savedChoices($part)->isNotEmpty() || $slots->unique()->count() > 1),
            'approved' => \App\Models\OrderVendorPricing::where('order_id', $part->id)->first(),
            'lines' => $part->details->keyBy('id'),
            'work' => $part->workItems->keyBy('order_detail_id'),
        ];
    }
    $coEditable = collect($coRows)->filter(fn ($row) => $row['vendor'] && !$row['released'] && !$row['special']);
    $coCanComplete = $coPaid && $coEditable->isNotEmpty() && $coEditable->every(fn ($row) => $row['pricing']['complete']);
@endphp
<form class="card mb-3 co-overview" method="post" action="{{ route('admin.orders.admin-gate.complete-checkout', $coLead->id) }}" data-co-form data-confirm-title="إتمام الطلب" data-confirm-message="هيتبعت كل منتج لتاجره بالقيم اللي أكدتها. متأكد؟" data-confirm-ok="إتمام الطلب" aria-labelledby="co-overview-title">
    @csrf
    <div class="card-body">
        <div class="co-head">
            <div>
                <h2 class="co-title" id="co-overview-title">الطلب #{{ $coLead->id }}
                    @if($coVendorCount > 1)<span class="co-tag is-info">طلب مجمّع من {{ $coVendorCount }} تجار</span>@endif
                </h2>
                <p class="co-sub">{{ $coLineCount }} {{ $coLineCount === 1 ? 'منتج' : 'منتجات' }} · الإجمالي <bdi>{{ $coMoney($coTotal) }}</bdi> (منها شحن <bdi>{{ $coMoney($coShipping) }}</bdi>)</p>
            </div>
            <div class="co-head-tags">
                @if($coPaid)
                    <span class="co-tag is-good"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> تمت الموافقة على الدفع</span>
                @elseif($coRejected)
                    <span class="co-tag is-bad"><i class="fi fi-rr-cross-circle" aria-hidden="true"></i> إثبات الدفع مرفوض</span>
                @else
                    <span class="co-tag is-warn"><i class="fi fi-rr-clock" aria-hidden="true"></i> الدفع لم يُعتمد بعد</span>
                @endif
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.payment-reviews.index', ['record_type' => 'customer_order', 'record_id' => $coLead->id]) }}"><i class="fi fi-rr-credit-card" aria-hidden="true"></i> مراجعة المدفوعات</a>
                @if($coEditable->isNotEmpty())
                    <button type="submit" class="btn btn-sm btn-primary" data-co-complete @disabled(!$coCanComplete) title="أكّد قيم كل المنتجات أولًا"><i class="fi fi-rr-paper-plane" aria-hidden="true"></i> إتمام الطلب</button>
                @endif
            </div>
        </div>
        @if($coEditable->isNotEmpty() && !$coPaid)<p class="small text-muted mb-2">اعتمد الدفع أولًا، ثم أكّد قيم كل منتج واضغط «إتمام الطلب».</p>@endif

        @foreach($coRows as $row)
            @php $part = $row['part']; @endphp
            <article class="co-part {{ $row['released'] ? 'is-sent' : '' }}" data-co-part="{{ $part->id }}" @if($row['vendor'] && !$row['released'] && !$row['special']) data-co-editable @endif>
                <header class="co-part-head">
                    <h3>{{ $row['title'] }}</h3>
                    <small class="text-muted">طلب داخلي <a href="{{ route('admin.orders.details', ['id' => $part->id, 'full' => 1]) }}">#{{ $part->id }}</a> · {{ translate($part->order_status) }}</small>
                </header>
                @foreach($row['pricing']['lines'] as $line)
                    @php $detail = $row['lines']->get($line['line_id']); @endphp
                    @php $product = $detail?->productAllStatus; @endphp
                    @php $productUrl = $product ? route('admin.products.view', ['addedBy' => $part->seller_is === 'seller' ? 'vendor' : 'in-house', 'id' => $product->id]) : null; @endphp
                    @php $paidUnit = (float) $line['selling_unit_price'] - (float) $line['product_discount'] / max(1, (int) $line['qty']); @endphp
                    <div class="co-line">
                        <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'product') }}" alt="" width="56" height="56" loading="lazy">
                        <div class="co-line-main">
                            @if($productUrl)<a class="co-line-name" href="{{ $productUrl }}" target="_blank" rel="noopener">{{ $line['name'] }}</a>@else<span class="co-line-name">{{ $line['name'] }}</span>@endif
                            <small class="co-line-vendor">التاجر: @if($row['vendor'])<a href="{{ route('admin.vendors.view', ['id' => $part->seller_id]) }}">{{ $row['vendor']->shop?->name ?? $row['vendor']->f_name }}</a> <bdi>#{{ $part->seller_id }}</bdi>@else{{ translate('inhouse') }}@endif · الكمية {{ $line['qty'] }}@if($row['work']->get($line['line_id']) && in_array($row['work']->get($line['line_id'])->status, ['awaiting_admin', 'sent_to_vendor', 'accepted', 'overdue', 'rejected'], true)) · <a href="{{ route('admin.orders.reassignment.show', $row['work']->get($line['line_id'])->id) }}">تعيين لتاجر آخر</a>@endif</small>
                            <div class="co-tags">
                                @if($row['vendor'])
                                    @if($row['no_package'])<span class="co-tag is-bad">التاجر غير مشترك في باقة</span>@else<span class="co-tag is-good">التاجر مشترك في باقة</span>@endif
                                    @if($row['slots']->get($line['line_id']))<span class="co-tag is-good">داخل مساحة إعلانية</span>@else<span class="co-tag">خارج المساحات الإعلانية</span>@endif
                                @endif
                            </div>
                        </div>
                        <dl class="co-prices">
                            <div><dt>سعر التاجر الأصلي</dt><dd>{{ $line['vendor_unit_price'] === null ? '—' : $coMoney($line['vendor_unit_price']) }}</dd></div>
                            <div><dt>سعر بيع العميل</dt><dd>{{ $coMoney($paidUnit) }}</dd></div>
                        </dl>
                    </div>
                @endforeach

                @if($row['released'])
                    <div class="co-sent"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> أُرسل للتاجر@if($row['approved']) · مستحق التاجر <bdi>{{ $coMoney($row['approved']->procurement_amount) }}</bdi>@endif · مستحق الشحن <bdi>{{ $coMoney($part->seller_shipping_allocation ?? 0) }}</bdi>@if($part->expected_delivery_date) · التسليم <bdi>{{ \Carbon\Carbon::parse($part->expected_delivery_date)->format('Y/m/d') }}</bdi>@endif</div>
                @elseif(!$row['vendor'])
                    <p class="small text-muted mb-0">منتج من متجر الشركة؛ لا يلزم إرساله لتاجر.</p>
                @elseif($row['special'])
                    <p class="small mb-0">هذا الجزء يحتاج توزيعًا مفصلًا. <a href="{{ route('admin.orders.admin-gate.show', $part->id) }}">افتح نموذج الاعتماد الكامل</a>.</p>
                @else
                    <div class="co-fields">
                        <label>مستحق التاجر
                            <span class="co-money"><input class="form-control" type="number" name="parts[{{ $part->id }}][vendor_order_amount]" min="0" step="any" required value="{{ old('parts.'.$part->id.'.vendor_order_amount', $row['approved']?->procurement_amount ?? $row['pricing']['procurement_amount']) }}"><span>ج.م</span></span>
                        </label>
                        <label>مستحق الشحن للتاجر
                            <span class="co-money"><input class="form-control" type="number" name="parts[{{ $part->id }}][shipping_seller_entitlement]" min="0" max="{{ (float) $part->shipping_cost }}" step="0.01" required value="{{ old('parts.'.$part->id.'.shipping_seller_entitlement', $part->shipping_seller_entitlement ?? $part->seller_shipping_allocation ?? 0) }}"><span>ج.م</span></span>
                        </label>
                        <label>موعد التسليم
                            <input class="form-control" type="date" name="parts[{{ $part->id }}][delivery_date]" min="{{ $coToday->format('Y-m-d') }}" required value="{{ old('parts.'.$part->id.'.delivery_date', $coDefaultDate($part)) }}">
                        </label>
                        <div class="co-confirm">
                            <button type="button" class="btn btn-outline-primary" data-co-confirm>تم</button>
                            <button type="button" class="co-edit" data-co-edit hidden title="تعديل" aria-label="تعديل القيم"><i class="fi fi-rr-edit" aria-hidden="true"></i></button>
                            <span class="co-done" data-co-done hidden><i class="fi fi-rr-check" aria-hidden="true"></i> تم التأكيد</span>
                        </div>
                    </div>
                    @if($errors->has('quick_release_'.$part->id))<div class="alert alert-danger py-2 mt-2 mb-0" role="alert">{{ $errors->first('quick_release_'.$part->id) }}</div>@endif
                @endif
            </article>
        @endforeach
    </div>
</form>
@php
    // Parts the customer canceled after paying: the company refunds them to the customer's purchase wallet.
    $coRefunds = $coParts->filter(fn ($part) => $part->order_status === 'canceled' && $part->payment_status === 'paid' && !$part->is_guest && $part->customer_id)
        ->map(function ($part) {
            $settled = \Illuminate\Support\Facades\DB::table('order_cancellation_settlements')->where('operation_key', 'customer:'.$part->id)->first();
            $byCustomer = \App\Models\OrderLogisticsEvent::where('order_id', $part->id)->where('order_status', 'canceled')->latest('id')->first();
            $amount = (float) ($part->init_order_amount ?: $part->order_amount);
            if ((float) $part->paid_amount > 0) $amount = min($amount, (float) $part->paid_amount);
            return (object) ['part' => $part, 'settled' => $settled, 'eligible' => $byCustomer?->actor_type === 'customer' && (int) $byCustomer->actor_id === (int) $part->customer_id, 'amount' => round($amount, 2)];
        });
@endphp
@if($coRefunds->isNotEmpty())
<section class="card mb-3 co-overview co-refunds" aria-labelledby="co-refunds-title">
    <div class="card-body">
        <h2 class="co-title" id="co-refunds-title">رد مبالغ الإلغاء للعميل</h2>
        <p class="co-sub mb-2">المبلغ بيتضاف لرصيد مشتريات العميل، وبيتسجل في ماليات الشركة تلقائيًا (رد + رسوم + خصم).</p>
        @if($errors->has('cancellation'))<div class="alert alert-danger py-2" role="alert">{{ $errors->first('cancellation') }}</div>@endif
        @foreach($coRefunds as $refund)
            <article class="co-part">
                <header class="co-part-head"><h3>طلب داخلي #{{ $refund->part->id }} · ملغي</h3><small class="text-muted">المدفوع <bdi>{{ $coMoney($refund->amount) }}</bdi></small></header>
                @if($refund->settled)
                    <div class="co-sent"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> تم رد <bdi>{{ $coMoney($refund->settled->refund_amount ?? 0) }}</bdi> للعميل.</div>
                @elseif(!$refund->eligible)
                    <p class="small mb-0">الإلغاء ده مش مسجّل بطلب العميل، فالرد بيتم من <a href="{{ route('admin.orders.cancellations') }}">صفحة الإلغاءات</a>.</p>
                @else
                    <form method="post" action="{{ route('admin.orders.cancellations.refund', $refund->part->id) }}" class="co-fields" data-confirm-title="رد المبلغ للعميل" data-confirm-message="هيتضاف المبلغ لرصيد مشتريات العميل ويتسجل في الماليات. متأكد؟" data-confirm-ok="رد المبلغ">
                        @csrf
                        <label>مبلغ الرد<span class="co-money"><input class="form-control" type="number" name="refund_amount" min="0.01" max="{{ $refund->amount }}" step="0.01" required value="{{ $refund->amount }}"><span>ج.م</span></span></label>
                        <label>رسوم إلغاء<span class="co-money"><input class="form-control" type="number" name="fee_amount" min="0" step="0.01" required value="0"><span>ج.م</span></span></label>
                        <input type="hidden" name="discount_amount" value="0">
                        <label>الرصيد متاح للسحب من<input class="form-control" type="date" name="credit_expires_on" min="{{ now()->addDay()->toDateString() }}" required value="{{ now()->addDay()->toDateString() }}"></label>
                        <input type="hidden" name="reason" value="إلغاء بطلب العميل — طلب #{{ $coLead->id }}">
                        <div class="co-confirm"><button class="btn btn-primary" type="submit">رد المبلغ للعميل</button></div>
                    </form>
                @endif
            </article>
        @endforeach
    </div>
</section>
@endif
@once
@push('css_or_js')
<style>
.co-overview .co-head{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start;justify-content:space-between;margin-bottom:12px}
.co-overview .co-title{display:flex;flex-wrap:wrap;align-items:center;gap:8px;font-size:20px;font-weight:800;margin:0 0 4px}
.co-overview .co-sub{margin:0;color:var(--bs-secondary-color,#5b6b80);font-size:13px}
.co-overview .co-head-tags{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.co-tag{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:50px;font-size:12px;font-weight:700;background:rgba(100,116,139,.14);color:inherit}
.co-tag.is-good{background:rgba(22,163,74,.14);color:#16a34a}.co-tag.is-warn{background:rgba(234,179,8,.16);color:#b98500}.co-tag.is-bad{background:rgba(220,38,38,.14);color:#dc2626}.co-tag.is-info{background:rgba(37,99,235,.14);color:#3b82f6}.co-tag.is-guest{background:rgba(234,179,8,.16);color:#b98500}
.co-overview .co-part{padding:14px;margin-top:12px;border:1px solid var(--bs-border-color,#e3eaf4);border-radius:14px;transition:border-color .16s}
.co-overview .co-part.is-confirmed{border-color:#16a34a}
.co-overview .co-part-head{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:baseline;margin-bottom:10px}
.co-overview .co-part-head h3{font-size:16px;font-weight:800;margin:0}
.co-overview .co-line{display:grid;grid-template-columns:56px minmax(0,1fr) auto;gap:12px;align-items:center;padding:8px 0}
.co-overview .co-line+.co-line{border-top:1px dashed var(--bs-border-color,#e3eaf4)}
.co-overview .co-line img{width:56px;height:56px;object-fit:contain;border-radius:10px;border:1px solid var(--bs-border-color,#e3eaf4);background:#fff}
.co-overview .co-line-main{min-width:0;display:flex;flex-direction:column;gap:3px}
.co-overview .co-line-name{font-weight:700;overflow-wrap:anywhere}
.co-overview .co-line-vendor{color:var(--bs-secondary-color,#5b6b80);font-size:12px}
.co-overview .co-tags{display:flex;flex-wrap:wrap;gap:4px;margin-top:2px}
.co-overview .co-prices{display:flex;gap:16px;margin:0;text-align:center}
.co-overview .co-prices dt{font-size:11px;font-weight:600;color:var(--bs-secondary-color,#5b6b80)}
.co-overview .co-prices dd{margin:2px 0 0;font-weight:800;font-variant-numeric:tabular-nums}
.co-overview .co-fields{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-top:10px;padding-top:10px;border-top:1px solid var(--bs-border-color,#e3eaf4)}
.co-overview .co-fields label{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700;min-width:160px;flex:1}
.co-overview .co-money{display:flex;align-items:center;gap:6px}
.co-overview .co-money input{min-width:0}
.co-overview .co-fields input[readonly]{background:var(--bs-tertiary-bg,#f1f5f9);opacity:.85}
.co-overview .co-confirm{display:flex;align-items:center;gap:8px;min-height:38px}
.co-overview .co-confirm .btn{min-width:80px}
.co-overview .co-edit{display:inline-grid;place-items:center;width:38px;height:38px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:10px;background:transparent;color:inherit;cursor:pointer}
.co-overview .co-edit:hover{border-color:#2563eb;color:#2563eb}
.co-overview .co-done{color:#16a34a;font-weight:700;font-size:13px}
.co-overview .co-sent{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:8px;color:#16a34a;font-weight:700;font-size:13px}
@media(max-width:767px){.co-overview .co-line{grid-template-columns:48px minmax(0,1fr)}.co-overview .co-prices{grid-column:1/-1;justify-content:flex-start;text-align:start}}
</style>
@endpush
@push('script')
<script>
(function () {
    var form = document.querySelector('[data-co-form]');
    if (!form) return;
    var complete = form.querySelector('[data-co-complete]');
    var paid = complete && !complete.disabled;
    var parts = Array.prototype.slice.call(form.querySelectorAll('[data-co-editable]'));
    function refresh() {
        if (!complete) return;
        complete.disabled = !paid || !parts.every(function (part) { return part.classList.contains('is-confirmed'); });
    }
    function setLocked(part, locked) {
        part.classList.toggle('is-confirmed', locked);
        part.querySelectorAll('input').forEach(function (input) { input.readOnly = locked; });
        part.querySelector('[data-co-confirm]').hidden = locked;
        part.querySelector('[data-co-edit]').hidden = !locked;
        part.querySelector('[data-co-done]').hidden = !locked;
        refresh();
    }
    parts.forEach(function (part) {
        part.querySelector('[data-co-confirm]').addEventListener('click', function () {
            var invalid = Array.prototype.find.call(part.querySelectorAll('input'), function (input) { return !input.checkValidity(); });
            if (invalid) { invalid.reportValidity(); return; }
            setLocked(part, true);
        });
        part.querySelector('[data-co-edit]').addEventListener('click', function () { setLocked(part, false); part.querySelector('input').focus(); });
    });
    refresh();
    form.addEventListener('submit', function (event) {
        if (complete && complete.disabled && form.dataset.sigmaConfirmed !== '1') { event.preventDefault(); }
    }, true);
    form.addEventListener('sigma:confirmed', function () {
        if (complete) { complete.textContent = 'جارٍ الإرسال…'; setTimeout(function () { complete.disabled = true; }, 0); }
    });
})();
</script>
@endpush
@endonce

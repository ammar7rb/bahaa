{{-- One customer checkout = one order on this page, even when several vendors fulfil it. --}}
@php
    $coParts = app(\App\Services\CustomerOrderGroupService::class)->siblings($order, ['details.productAllStatus', 'seller.shop', 'customer', 'workItems']);
    $coLead = $coParts->first() ?? $order;
    // A part whose products all moved to another vendor is shown once: on the new vendor's part, with the vendor change.
    $coGroups = app(\App\Services\CustomerOrderGroupService::class);
    $coAll = $coParts;
    $coParts = $coParts->reject(fn ($part) => $coGroups->movedAway($part))->values();
    if ($coParts->isEmpty()) $coParts = $coAll;
    $coMoves = \Illuminate\Support\Facades\Schema::hasTable('order_reassignment_transfers')
        ? \Illuminate\Support\Facades\DB::table('order_reassignment_transfers')->whereIn('order_detail_id', $coParts->flatMap->details->pluck('id')->all() ?: [0])
            ->orderBy('id')->get(['order_detail_id', 'source_seller_id', 'target_seller_id'])->groupBy('order_detail_id') : collect();
    $coMoveShops = \App\Models\Shop::query()->whereIn('seller_id', $coMoves->flatten()->pluck('source_seller_id')->unique()->all() ?: [0])->pluck('name', 'seller_id');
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
    // Vendor payout date: delivery date + the settlement hold (working days, max 15). The admin can change it.
    $coSettlement = app(\App\Services\SellerSettlementService::class);
    $coPayoutDate = fn (string $delivery) => $coSettlement->calculateDueAt(\Carbon\Carbon::parse($delivery))->format('Y-m-d');
    $coCommission = app(\App\Services\SellerCommissionService::class);
    $coCodes = \App\Support\OrderItemCode::forParts($coParts);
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
        $approvedPricing = \App\Models\OrderVendorPricing::where('order_id', $part->id)->first();
        $coRows[] = [
            'part' => $part, 'pricing' => $pricing, 'vendor' => $vendor, 'slots' => $slots,
            'title' => $coCounter > $from ? 'المنتجات '.$from.'–'.$coCounter : 'منتج '.$from,
            'no_package' => $vendor && $coAccess->requiresSubscription((int) $part->seller_id),
            'released' => $part->admin_order_review_status === 'approved',
            'special' => $vendor && (app(\App\Services\OrderItemReassignmentService::class)->savedChoices($part)->isNotEmpty() || $slots->unique()->count() > 1),
            'approved' => $approvedPricing,
            'lines' => $part->details->keyBy('id'),
            'work' => $part->workItems->keyBy('order_detail_id'),
            // Once released, the rate frozen at release is the one that will come off the vendor's dues.
            'rate' => $vendor ? (float) ($approvedPricing?->snapshot['company_commission_rate'] ?? $coCommission->getSummary($vendor)['effective_rate']) : 0.0,
        ];
    }
    $coStops = app(\App\Services\OrderCancellationCaseService::class)->labels($coParts->flatMap->workItems);
    $coVendorStop = ['رفضه التاجر قبل القبول', 'ألغاه التاجر بعد القبول', 'ألغاه التاجر'];
    $coCanContact = \App\Utils\Helpers::module_permission_check('people');
    $coCustomerCanceled = false;
    $coStoppedParts = $coParts->filter(fn ($part) => $part->workItems->contains(fn ($work) => in_array($coStops->get($work->id), array_merge($coVendorStop, ['ألغاه العميل']), true)));
    // Per part: what the customer paid, whether it was refunded, and whether the customer canceled it.
    $coRefunds = $coParts->filter(fn ($part) => $part->payment_status === 'paid' && !$part->is_guest && $part->customer_id)
        ->mapWithKeys(function ($part) {
            $settled = \Illuminate\Support\Facades\DB::table('order_cancellation_settlements')->where('operation_key', 'customer:'.$part->id)->first();
            $byCustomer = \App\Models\OrderLogisticsEvent::where('order_id', $part->id)->where('order_status', 'canceled')->latest('id')->first();
            $amount = (float) ($part->init_order_amount ?: $part->order_amount);
            if ((float) $part->paid_amount > 0) $amount = min($amount, (float) $part->paid_amount);
            return [$part->id => (object) ['part' => $part, 'settled' => $settled, 'amount' => round($amount, 2),
                'eligible' => $part->order_status === 'canceled' && $byCustomer?->actor_type === 'customer' && (int) $byCustomer->actor_id === (int) $part->customer_id]];
        });
    // "رد المبلغ بالكامل": everything not refunded yet, while nothing has shipped.
    $coAdminRefunds = \App\Models\OrderAdminPurchaseRefund::query()->whereIn('order_id', $coParts->pluck('id'))
        ->where('reason', \App\Services\AdminCheckoutCancellationService::REASON)->get();
    $coFullRefund = $coRefunds->reject(fn ($refund) => $refund->settled || $coAdminRefunds->contains('order_id', $refund->part->id))->sum('amount');
    $coCancelDays = app(\App\Services\AdminCheckoutCancellationService::class)->defaultDays();
    $coShipped = $coParts->contains(fn ($part) => in_array($part->order_status, ['out_for_delivery', 'delivered', 'returned'], true));
    $coHasCustomer = $coLead->customer_id && !$coLead->is_guest;
    $coEditable = collect($coRows)->filter(fn ($row) => $row['vendor'] && !$row['released'] && !$row['special'] && $row['part']->order_status !== 'canceled');
    // Each part is sent on its own: one confirmed part is enough, the others keep waiting (e.g. for a redirect).
    $coCanComplete = $coPaid && $coEditable->contains(fn ($row) => $row['pricing']['complete']);
@endphp
@if($coAdminRefunds->isNotEmpty())
    @php
        $coPending = $coAdminRefunds->where('status', 'scheduled');
        $coFeeTotal = (float) $coAdminRefunds->sum(fn ($r) => (float) ($r->fee_amount ?? 0));
    @endphp
    <div class="co-cancel-banner {{ $coPending->isNotEmpty() ? 'is-pending' : 'is-done' }}" role="status">
        <div>
            <strong>{{ $coPending->isNotEmpty() ? 'الطلب اتلغى، والمبلغ مستني ميعاده' : 'الطلب اتلغى والمبلغ اترد للعميل' }}</strong>
            @if($coPending->isNotEmpty())
                <p>هيتضاف <bdi>{{ $coMoney($coPending->sum('amount')) }}</bdi> لمحفظة مشتريات العميل تلقائيًا يوم <bdi>{{ $coPending->max('due_at')?->format('Y-m-d') }}</bdi>@if($coFeeTotal > 0) بعد خصم مصاريف إدارية <bdi>{{ $coMoney($coFeeTotal) }}</bdi>@endif. لو عايز تضيفه بنفسك بدل التلقائي، استخدم الإيداع اليدوي.</p>
            @else
                <p>اتضاف <bdi>{{ $coMoney($coAdminRefunds->sum('amount')) }}</bdi> لمحفظة مشتريات العميل يوم <bdi>{{ $coAdminRefunds->max('completed_at')?->format('Y-m-d') }}</bdi>@if($coAdminRefunds->contains('refund_method', 'manual_deposit')) (إيداع يدوي)@endif.</p>
            @endif
        </div>
        @if($coPending->isNotEmpty() && \App\Utils\Helpers::module_permission_check('people'))
            <div class="co-cancel-actions">
                @foreach($coPending as $coPendingRefund)
                    <form method="post" action="{{ route('admin.customer-withdrawals.refunds.release', $coPendingRefund->id) }}">@csrf<button class="btn btn-sm btn-primary">أضف {{ $coMoney($coPendingRefund->amount) }} دلوقتي</button></form>
                @endforeach
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.customer-withdrawals.index', ['tab' => 'refunds']) }}#refund-{{ $coPending->first()->id }}"><i class="fi fi-rr-wallet" aria-hidden="true"></i> إيداع يدوي في محفظة العميل</a>
            </div>
        @endif
    </div>
@endif
<form class="card mb-3 co-overview" method="post" action="{{ route('admin.orders.admin-gate.complete-checkout', $coLead->id) }}" data-co-form data-confirm-title="إتمام الطلب" data-confirm-message="هيتبعت كل منتج أكّدت قيمه لتاجره. المنتجات اللي لسه ما أكّدتهاش هتفضل مستنية. متأكد؟" data-confirm-ok="إتمام الطلب" aria-labelledby="co-overview-title">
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
                    <button type="submit" class="btn btn-sm btn-primary" formnovalidate data-co-complete @disabled(!$coCanComplete) title="أكّد قيم منتج واحد على الأقل"><i class="fi fi-rr-paper-plane" aria-hidden="true"></i> <span data-co-complete-label>إتمام الطلب</span></button>
                @endif
            </div>
        </div>
        @if($coEditable->isNotEmpty() && !$coPaid)<p class="small text-muted mb-2">اعتمد الدفع أولًا، ثم أكّد قيم المنتج واضغط «إتمام الطلب». تقدر تبعت كل منتج لوحده.</p>@endif

        @foreach($coRows as $row)
            @php $part = $row['part']; @endphp
            <article class="co-part {{ $row['released'] ? 'is-sent' : '' }}" data-co-part="{{ $part->id }}" @if($coEditable->contains(fn ($editable) => $editable['part']->id === $part->id)) data-co-editable @endif>
                <header class="co-part-head">
                    <h3>{{ $row['title'] }}</h3>
                    <small class="text-muted">طلب داخلي <a href="{{ route('admin.orders.details', ['id' => $part->id, 'full' => 1]) }}">#{{ $part->id }}</a>@if($part->details->isNotEmpty()) · <bdi class="co-code" title="كود المنتج داخل الطلب">{{ $part->details->sortBy('id')->map(fn ($detail) => $coCodes->get((int) $detail->id))->filter()->implode('، ') }}</bdi>@endif · {{ translate($part->order_status) }}</small>
                </header>
                @php $vendorStops = $part->workItems->filter(fn ($work) => in_array($coStops->get($work->id), $coVendorStop, true)); @endphp
                @php $customerStop = $part->workItems->contains(fn ($work) => $coStops->get($work->id) === 'ألغاه العميل'); @endphp
                @php $partRefund = $coRefunds->get($part->id); @endphp
                @if($partRefund?->settled)
                    <div class="co-sent"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> تم رد <bdi>{{ $coMoney($partRefund->settled->refund_amount ?? 0) }}</bdi> لرصيد مشتريات العميل.</div>
                @elseif($vendorStops->isNotEmpty())
                    {{-- The customer is never told about a vendor's cancellation; the administration routes it to another vendor. --}}
                    <div class="co-flag" role="alert">
                        @php $flagLabel = ['رفضه التاجر قبل القبول' => 'إلغاء من التاجر قبل قبول الطلب', 'ألغاه التاجر بعد القبول' => 'إلغاء من التاجر بعد قبول الطلب'][$coStops->get($vendorStops->first()->id)] ?? 'إلغاء من التاجر'; @endphp
                        <span class="co-flag-text"><span class="co-flag-mark" title="العميل مش هيوصله إشعار" aria-hidden="true">!</span> {{ $flagLabel }}</span>
                        <div class="co-alert-actions">
                            @foreach($vendorStops as $work)
                                <a class="btn btn-sm btn-warning" href="{{ route('admin.orders.reassignment.show', $work->id) }}"><i class="fi fi-rr-shuffle" aria-hidden="true"></i> توجيه لتاجر آخر@if($vendorStops->count() > 1) <bdi>{{ $coCodes->get((int) $work->order_detail_id) }}</bdi>@endif</a>
                            @endforeach
                            @if($coCanContact && $part->seller_is === 'seller')<button type="submit" class="btn btn-sm btn-outline-primary" form="co-contact-vendor-{{ $part->id }}" formnovalidate><i class="fi fi-rr-comment" aria-hidden="true"></i> تواصل مع التاجر</button>@endif
                        </div>
                    </div>
                @elseif($customerStop)
                    @php $coCustomerCanceled = true; @endphp
                    <div class="co-alert is-customer" role="status">
                        <div><i class="fi fi-rr-cross-circle" aria-hidden="true"></i> <b>العميل ألغى الطلب</b>
                            <small class="d-block">تواصل مع التاجر ومع العميل لو محتاج توضيح.</small></div>
                        @if($coCanContact)
                            <div class="co-alert-actions">
                                @if($part->seller_is === 'seller')<button type="submit" class="btn btn-sm btn-outline-primary" form="co-contact-vendor-{{ $part->id }}" formnovalidate><i class="fi fi-rr-comment" aria-hidden="true"></i> تواصل مع التاجر</button>@endif
                                @if($coHasCustomer)<button type="button" class="btn btn-sm btn-outline-primary" onclick="document.getElementById('co-contact-customer').showModal()"><i class="fi fi-rr-user" aria-hidden="true"></i> تواصل مع العميل</button>@endif
                            </div>
                        @endif
                    </div>
                    @if($partRefund?->eligible)
                        <div class="co-fields co-refund-fields">
                            <label>مبلغ الرد<span class="co-money"><input class="form-control" form="co-refund-{{ $part->id }}" type="number" name="refund_amount" min="0.01" max="{{ $partRefund->amount }}" step="0.01" required value="{{ $partRefund->amount }}"><span>ج.م</span></span></label>
                            <label>رسوم إلغاء<span class="co-money"><input class="form-control" form="co-refund-{{ $part->id }}" type="number" name="fee_amount" min="0" step="0.01" required value="0"><span>ج.م</span></span></label>
                            <label>الرصيد متاح للسحب من<input class="form-control" form="co-refund-{{ $part->id }}" type="date" name="credit_expires_on" min="{{ now()->addDay()->toDateString() }}" required value="{{ now()->addDay()->toDateString() }}"></label>
                            <div class="co-confirm"><button class="btn btn-primary" type="submit" form="co-refund-{{ $part->id }}">رد مبلغ الجزء ده</button></div>
                        </div>
                    @endif
                @endif
                @foreach($row['pricing']['lines'] as $line)
                    @php $detail = $row['lines']->get($line['line_id']); @endphp
                    @php $product = $detail?->productAllStatus; @endphp
                    @php $productUrl = $product ? route('admin.products.view', ['addedBy' => $part->seller_is === 'seller' ? 'vendor' : 'in-house', 'id' => $product->id]) : null; @endphp
                    @php $paidUnit = (float) $line['selling_unit_price'] - (float) $line['product_discount'] / max(1, (int) $line['qty']); @endphp
                    <div class="co-line">
                        @php $lineImage = getStorageImages(path: $product?->thumbnail_full_url, type: 'product'); @endphp
                        <a class="co-line-img" href="{{ $lineImage }}" target="_blank" rel="noopener" title="عرض الصورة كاملة"><img src="{{ $lineImage }}" alt="{{ $line['name'] }}" width="88" height="88" loading="lazy"></a>
                        <div class="co-line-main">
                            <span class="co-qty" title="الكمية المطلوبة">الكمية <b>{{ $line['qty'] }}</b></span>
                            @if($productUrl)<a class="co-line-name" href="{{ $productUrl }}" target="_blank" rel="noopener">{{ $line['name'] }}</a>@else<span class="co-line-name">{{ $line['name'] }}</span>@endif
                            @php $lineMoves = $coMoves->get($line['line_id'], collect()); @endphp
                            @if($lineMoves->isNotEmpty())
                                {{-- Proof of the vendor change: every earlier vendor, then the current one. --}}
                                <small class="co-line-moves" title="المنتج اتوجّه من تاجر لتاجر">@foreach($lineMoves as $move)<a href="{{ route('admin.vendors.view', ['id' => $move->source_seller_id]) }}"><s>{{ $coMoveShops->get($move->source_seller_id) ?? 'تاجر' }}</s> <bdi>#{{ $move->source_seller_id }}</bdi></a> <i class="fi fi-rr-arrow-left" aria-label="اتحوّل إلى"></i> @endforeach<b>{{ $row['vendor']?->shop?->name ?? 'تاجر' }}</b></small>
                            @endif
                            <small class="co-line-vendor">التاجر: @if($row['vendor'])<a href="{{ route('admin.vendors.view', ['id' => $part->seller_id]) }}">{{ $row['vendor']->shop?->name ?? $row['vendor']->f_name }}</a> <bdi>#{{ $part->seller_id }}</bdi>@else{{ translate('inhouse') }}@endif @if($row['work']->get($line['line_id']) && in_array($row['work']->get($line['line_id'])->status, ['awaiting_admin', 'sent_to_vendor', 'accepted', 'overdue', 'rejected'], true)) · <a href="{{ route('admin.orders.reassignment.show', $row['work']->get($line['line_id'])->id) }}">تعيين لتاجر آخر</a>@endif</small>
                            @php $lineGroup = app(\App\Services\ProductGroupService::class)->groupOf((int) $line['product_id']); @endphp
                            @if($lineGroup)
                                <small class="co-line-group"><i class="fi fi-rr-users-alt" aria-hidden="true"></i> المنتج ده عند <b>{{ $lineGroup->vendors }}</b> تجار في مجموعة
                                    <a href="{{ route('admin.products.groups.show', $lineGroup->id) }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit(strip_tags($lineGroup->name), 40) }}</a>
                                    · {{ (int) $lineGroup->leader_product_id === (int) $line['product_id'] ? 'ده الإعلان الظاهر' : 'مش الإعلان الظاهر' }}@if($lineGroup->needs_admin_decision) · <b>مطلوب قرارك: التجار متساويين</b>@endif
                                    · تقدر توجّهه لأي تاجر تاني</small>
                            @endif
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
                    @php
                        $sentVendor = (float) ($row['approved']?->procurement_amount ?? 0);
                        $sentShipping = (float) ($part->seller_shipping_allocation ?? 0);
                        $sentNet = $sentVendor + $sentShipping - round($sentVendor * $row['rate'] / 100, 2);
                    @endphp
                    <div class="co-sent"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> أُرسل للتاجر@if($row['approved']) · مستحق التاجر <bdi>{{ $coMoney($sentVendor) }}</bdi>@endif · مستحق الشحن <bdi>{{ $coMoney($sentShipping) }}</bdi>@if($row['approved']) · الإجمالي بعد خصم نسبة الشركة <bdi>{{ $coMoney($sentNet) }}</bdi>@endif @if($part->expected_delivery_date) · أقصى موعد للتسليم <bdi>{{ \Carbon\Carbon::parse($part->expected_delivery_date)->format('Y/m/d') }}</bdi>@endif @if($part->sales_settlement_due_at) · سداد المستحقات <bdi>{{ $part->sales_settlement_due_at->format('Y/m/d') }}</bdi>@endif</div>
                @elseif(!$row['vendor'])
                    <p class="small text-muted mb-0">منتج من متجر الشركة؛ لا يلزم إرساله لتاجر.</p>
                @elseif($row['special'])
                    <p class="small mb-0">هذا الجزء يحتاج توزيعًا مفصلًا. <a href="{{ route('admin.orders.admin-gate.show', $part->id) }}">افتح نموذج الاعتماد الكامل</a>.</p>
                @else
                    @php $deliveryDefault = old('parts.'.$part->id.'.delivery_date', $coDefaultDate($part)); @endphp
                    <div class="co-fields" data-co-rate="{{ $row['rate'] }}">
                        <label>مستحق التاجر
                            <span class="co-money"><input class="form-control" type="number" name="parts[{{ $part->id }}][vendor_order_amount]" min="0" step="any" required value="{{ old('parts.'.$part->id.'.vendor_order_amount', $row['approved']?->procurement_amount ?? $row['pricing']['procurement_amount']) }}"><span>ج.م</span></span>
                        </label>
                        <label>مستحق الشحن للتاجر
                            <span class="co-money"><input class="form-control" type="number" name="parts[{{ $part->id }}][shipping_seller_entitlement]" min="0" max="{{ (float) $part->shipping_cost }}" step="0.01" required value="{{ old('parts.'.$part->id.'.shipping_seller_entitlement', $part->shipping_seller_entitlement ?? $part->seller_shipping_allocation ?? 0) }}"><span>ج.م</span></span>
                        </label>
                        <div class="co-net">
                            <span>الإجمالي بعد خصم نسبة الشركة@if($row['rate'] > 0) <small>({{ rtrim(rtrim(number_format($row['rate'], 2), '0'), '.') }}%)</small>@endif</span>
                            <output data-co-net>—</output>
                        </div>
                        <label>أقصى موعد للتسليم
                            <input class="form-control" type="date" name="parts[{{ $part->id }}][delivery_date]" min="{{ $coToday->format('Y-m-d') }}" required value="{{ old('parts.'.$part->id.'.delivery_date', $deliveryDefault) }}" data-co-delivery>
                        </label>
                        <label>تاريخ سداد المستحقات
                            <input class="form-control" type="date" name="parts[{{ $part->id }}][payout_date]" min="{{ $coToday->format('Y-m-d') }}" required value="{{ old('parts.'.$part->id.'.payout_date', $coPayoutDate($deliveryDefault)) }}" data-co-payout title="محسوب تلقائيًا من موعد التسليم + مدة تعليق المبيعات، وتقدر تعدّله">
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
        @if($coHasCustomer && ($coFullRefund > 0 || $coCanContact))
            <footer class="co-footer">
                @if($errors->has('cancellation'))<div class="alert alert-danger py-2 mb-2 w-100" role="alert">{{ $errors->first('cancellation') }}</div>@endif
                <div class="co-alert-actions">
                    @if($coFullRefund > 0 && !$coShipped)
                        <button type="button" class="btn btn-outline-danger" onclick="document.getElementById('co-cancel-order').showModal()"><i class="fi fi-rr-cross-circle" aria-hidden="true"></i> إلغاء الطلب</button>
                    @endif
                    @if($coCanContact)<button type="button" class="btn btn-outline-primary" onclick="document.getElementById('co-contact-customer').showModal()"><i class="fi fi-rr-user" aria-hidden="true"></i> تواصل مع العميل</button>@endif
                </div>
                @if($coFullRefund > 0 && $coShipped)<small class="text-muted">إلغاء الطلب كله مش متاح لأن فيه منتج اتشحن أو اتسلّم.</small>@endif
            </footer>
        @endif
        @if($coCanContact && $coHasCustomer)
            @php
                // The administration sees the customer's replies right here, without
                // going through Settings → support.
                $coChats = \App\Models\SupportTicket::query()->where('customer_id', $coLead->customer_id)
                    ->where(fn ($q) => $q->whereNull('purpose')->orWhere('purpose', '!=', 'account_activation'))
                    ->with(['conversations' => fn ($q) => $q->latest('id')->limit(1)])
                    ->latest('updated_at')->limit(3)->get();
            @endphp
            @if($coChats->isNotEmpty())
                <section class="co-chats" aria-labelledby="co-chats-title">
                    <h4 id="co-chats-title">محادثات العميل</h4>
                    @foreach($coChats as $chat)
                        @php
                            $last = $chat->conversations->first();
                            $fromCustomer = $last && !$last->admin_id;
                            $unread = $fromCustomer && (int) $last->id > (int) ($chat->admin_read_message_id ?? 0);
                        @endphp
                        <a class="co-chat {{ $unread ? 'is-unread' : '' }}" href="{{ route('admin.support-ticket.singleTicket', $chat->id) }}">
                            <span class="co-chat-subject">{{ $chat->subject }} @if($unread)<span class="badge bg-danger">رد جديد</span>@endif</span>
                            <span class="co-chat-last">{{ $last ? ($fromCustomer ? 'العميل: ' : 'إنت: ').\Illuminate\Support\Str::limit($last->customer_message ?: $last->admin_message, 90) : '' }}</span>
                            <span class="co-chat-time"><bdi>{{ optional($last?->created_at ?? $chat->updated_at)->format('Y-m-d H:i') }}</bdi></span>
                        </a>
                    @endforeach
                </section>
            @endif
        @endif
    </div>
</form>
@if($coHasCustomer && $coFullRefund > 0 && !$coShipped)
    <dialog id="co-cancel-order" class="co-dialog" aria-labelledby="co-cancel-order-title" dir="rtl">
        <form method="post" action="{{ route('admin.orders.cancel-checkout', $coLead->id) }}" data-co-cancel data-paid="{{ round((float) usdToDefaultCurrency($coFullRefund), 2) }}">
            @csrf
            <h3 id="co-cancel-order-title">إلغاء الطلب #{{ $coLead->id }}</h3>
            <p class="text-muted small">كل منتج لسه ما اتلغاش هيتلغي، والعميل دفع <bdi>{{ $coMoney($coFullRefund) }}</bdi>. حدد المصاريف الإدارية اللي هتتخصم، وبعد كام يوم يوصل الباقي لمحفظة مشترياته. العميل هيوصله إشعار بالمبلغ والميعاد.</p>
            <label class="form-label" for="co-cancel-fee">المصاريف الإدارية (ج.م)</label>
            <input id="co-cancel-fee" class="form-control" type="number" name="fee" min="0" max="{{ round((float) usdToDefaultCurrency($coFullRefund), 2) }}" step="0.01" value="0" data-co-cancel-fee>
            <label class="form-label mt-2" for="co-cancel-days">يوصل المحفظة بعد</label>
            <div class="input-group"><input id="co-cancel-days" class="form-control" type="number" name="days" min="0" max="60" value="{{ $coCancelDays }}" required><span class="input-group-text">يوم</span></div>
            <label class="form-label mt-2" for="co-cancel-note">ملاحظة <small class="text-muted">(اختياري، بتتسجل مع الإلغاء)</small></label>
            <input id="co-cancel-note" class="form-control" name="note" maxlength="1000">
            <p class="co-cancel-net mt-3 mb-0">هيترد للعميل: <strong data-co-cancel-net>{{ $coMoney($coFullRefund) }}</strong></p>
            <div class="d-flex gap-2 justify-content-end mt-3">
                <button type="button" class="btn btn-outline-secondary" onclick="this.closest('dialog').close()">رجوع</button>
                <button type="submit" class="btn btn-danger">إلغاء الطلب</button>
            </div>
        </form>
    </dialog>
@endif
@foreach($coRefunds->filter(fn ($refund) => $refund->eligible && !$refund->settled) as $refund)
    <form method="post" action="{{ route('admin.orders.cancellations.refund', $refund->part->id) }}" id="co-refund-{{ $refund->part->id }}" hidden data-confirm-title="رد المبلغ للعميل" data-confirm-message="هيتضاف المبلغ لرصيد مشتريات العميل ويتسجل في الماليات. متأكد؟" data-confirm-ok="رد المبلغ">
        @csrf<input type="hidden" name="discount_amount" value="0"><input type="hidden" name="reason" value="إلغاء بطلب العميل — طلب #{{ $coLead->id }}">
    </form>
@endforeach
@if($coCanContact)
    @foreach($coParts as $part)
        @if($part->seller_is === 'seller' && $coStoppedParts->contains('id', $part->id))
            <form method="post" action="{{ route('admin.vendor-support.order') }}" id="co-contact-vendor-{{ $part->id }}" hidden>@csrf<input type="hidden" name="order_id" value="{{ $part->id }}"></form>
        @endif
    @endforeach
    @if($coHasCustomer)
        <dialog id="co-contact-customer" class="co-dialog" aria-labelledby="co-contact-customer-title" dir="rtl">
            <form method="post" action="{{ route('admin.support-ticket.start') }}">
                @csrf
                <input type="hidden" name="customer_id" value="{{ $coLead->customer_id }}">
                <h3 id="co-contact-customer-title">تواصل مع العميل</h3>
                <label class="form-label" for="co-contact-subject">الموضوع</label>
                <input id="co-contact-subject" class="form-control" name="subject" maxlength="100" required value="بخصوص طلبك #{{ $coLead->id }}">
                <label class="form-label mt-2" for="co-contact-message">أول رسالة</label>
                <textarea id="co-contact-message" class="form-control" name="message" rows="3" maxlength="189" required>بخصوص طلبك #{{ $coLead->id }}، حابين نتواصل معاك بخصوص أحد منتجاته.</textarea>
                <div class="d-flex gap-2 justify-content-end mt-3">
                    <button type="button" class="btn btn-outline-secondary" onclick="this.closest('dialog').close()">رجوع</button>
                    <button class="btn btn-primary">فتح المحادثة</button>
                </div>
            </form>
        </dialog>
    @endif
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
.co-alert{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;padding:10px 14px;margin:0 0 10px;border-radius:12px;border:1px solid transparent}
.co-alert small{font-weight:400;opacity:.85}
.co-alert.is-vendor{background:rgba(234,88,12,.1);border-color:rgba(234,88,12,.35);color:#9a3412}
.co-alert.is-customer{background:rgba(37,99,235,.08);border-color:rgba(37,99,235,.25);color:#1e3a8a}
.co-alert-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.co-flag{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 0 10px;padding:6px 10px;border-radius:12px;background:rgba(234,88,12,.08)}
.co-flag-text{display:inline-flex;align-items:center;gap:8px;font-weight:700;font-size:13px;color:#9a3412}
.co-overview .co-chats{margin-top:14px;padding-top:12px;border-top:1px solid var(--bs-border-color,#e3eaf4)}
.co-overview .co-chats h4{margin:0 0 8px;font-size:14px;font-weight:700}
.co-overview .co-chat{display:grid;grid-template-columns:1fr auto;gap:2px 12px;padding:9px 12px;border-radius:10px;border:1px solid var(--bs-border-color,#e3eaf4);margin-bottom:6px;color:inherit;text-decoration:none}
.co-overview .co-chat:hover{border-color:#1a428a}
.co-overview .co-chat.is-unread{background:#fff7e8;border-color:#f0c36d}
.co-overview .co-chat-subject{font-weight:700}
.co-overview .co-chat-last{grid-column:1;color:#5b6b82;font-size:13px}
.co-overview .co-chat-time{grid-row:1/3;grid-column:2;align-self:center;color:#7a879a;font-size:12px}
.co-overview .co-footer{display:flex;flex-wrap:wrap;justify-content:flex-end;align-items:center;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid var(--bs-border-color,#e3eaf4)}
.co-overview .co-refund-fields{margin-top:0;padding-top:0;border-top:0;margin-bottom:10px}
.co-flag-mark{display:inline-grid;place-items:center;width:26px;height:26px;border-radius:50%;background:#f97316;color:#fff;font-weight:900;cursor:help}
.co-decision{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px}
.co-dialog{width:min(460px,calc(100vw - 32px));padding:20px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:16px}
.co-dialog::backdrop{background:rgba(15,23,42,.5)}
.co-cancel-banner{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;padding:14px 18px;border-radius:14px;border:1px solid var(--bs-border-color,#d9e2ee)}
.co-cancel-banner.is-pending{background:#fff7e8;border-color:#f3d9a4}
.co-cancel-banner.is-done{background:#e8f6ee;border-color:#b9e2c9}
.co-cancel-banner p{margin:4px 0 0;font-size:13px}
.co-cancel-actions{display:flex;flex-wrap:wrap;gap:8px}
:root[data-ba-admin-theme="dark"] .co-cancel-banner.is-pending{background:rgba(242,180,90,.12);border-color:rgba(242,180,90,.35)}
:root[data-ba-admin-theme="dark"] .co-cancel-banner.is-done{background:rgba(95,211,156,.12);border-color:rgba(95,211,156,.35)}
.co-cancel-net{font-size:14px}
.co-dialog h3{font-size:17px;font-weight:800;margin:0 0 10px}
.co-overview .co-part-head{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:baseline;margin-bottom:10px}
.co-overview .co-part-head h3{font-size:16px;font-weight:800;margin:0}
.co-overview .co-line{display:grid;grid-template-columns:88px minmax(0,1fr) auto;gap:14px;align-items:center;padding:10px 0}
.co-overview .co-line+.co-line{border-top:1px dashed var(--bs-border-color,#e3eaf4)}
.co-overview .co-line img{width:88px;height:88px;object-fit:contain;border-radius:12px;border:1px solid var(--bs-border-color,#e3eaf4);background:#fff;display:block}
.co-overview .co-line-img:hover img{border-color:#2563eb}
.co-overview .co-qty{display:inline-flex;align-items:center;gap:6px;align-self:flex-start;margin-bottom:4px;padding:2px 12px;border-radius:50px;background:#1e3a8a;color:#fff;font-size:12px}
.co-overview .co-qty b{font-size:15px}
.co-overview .co-line-main{min-width:0;display:flex;flex-direction:column;gap:3px}
.co-overview .co-line-name{font-weight:700;overflow-wrap:anywhere}
.co-overview .co-code{display:inline-block;font-family:ui-monospace,Consolas,monospace;font-size:12px;font-weight:700;color:#2563eb;direction:ltr;unicode-bidi:isolate}
.co-overview .co-line-moves{display:flex;flex-wrap:wrap;align-items:center;gap:6px;font-size:12px;color:#9a3412}
.co-overview .co-line-moves a{color:inherit}.co-overview .co-line-moves i{display:inline-flex;color:#f97316}
.co-overview .co-line-vendor{color:var(--bs-secondary-color,#5b6b80);font-size:12px}
.co-overview .co-line-group{display:flex;flex-wrap:wrap;align-items:center;gap:4px;font-size:12px;color:#1d4ed8}.co-overview .co-line-group a{color:inherit;font-weight:700}
.co-overview .co-tags{display:flex;flex-wrap:wrap;gap:4px;margin-top:2px}
.co-overview .co-prices{display:flex;gap:16px;margin:0;text-align:center}
.co-overview .co-prices dt{font-size:11px;font-weight:600;color:var(--bs-secondary-color,#5b6b80)}
.co-overview .co-prices dd{margin:2px 0 0;font-weight:800;font-variant-numeric:tabular-nums}
.co-overview .co-fields{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-top:10px;padding-top:10px;border-top:1px solid var(--bs-border-color,#e3eaf4)}
.co-overview .co-fields label{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700;min-width:160px;flex:1}
.co-overview .co-money{display:flex;align-items:center;gap:6px}
.co-overview .co-money input{min-width:0}
.co-overview .co-fields input[readonly]{background:var(--bs-tertiary-bg,#f1f5f9);opacity:.85}
.co-overview .co-net{display:flex;flex-direction:column;gap:4px;min-width:160px;flex:1;font-size:12px;font-weight:700}
.co-overview .co-net output{display:flex;align-items:center;min-height:38px;padding:0 12px;border-radius:10px;background:rgba(37,99,235,.08);border-inline-start:3px solid #2563eb;font-size:15px;font-weight:800;font-variant-numeric:tabular-nums}
.co-overview .co-net small{font-weight:600;color:var(--bs-secondary-color,#5b6b80)}
.co-overview .co-confirm{display:flex;align-items:center;gap:8px;min-height:38px}
.co-overview .co-confirm .btn{min-width:80px}
.co-overview .co-edit{display:inline-grid;place-items:center;width:38px;height:38px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:10px;background:transparent;color:inherit;cursor:pointer}
.co-overview .co-edit:hover{border-color:#2563eb;color:#2563eb}
.co-overview .co-done{color:#16a34a;font-weight:700;font-size:13px}
.co-overview .co-sent{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:8px;color:#16a34a;font-weight:700;font-size:13px}
@media(max-width:767px){.co-overview .co-line{grid-template-columns:72px minmax(0,1fr)}.co-overview .co-line img{width:72px;height:72px}.co-overview .co-prices{grid-column:1/-1;justify-content:flex-start;text-align:start}}
</style>
@endpush
@push('script')
<script>
(function () {
    // Cancel dialog: show what reaches the customer after the administrative fee.
    var cancel = document.querySelector('[data-co-cancel]');
    if (!cancel) return;
    var paid = parseFloat(cancel.dataset.paid) || 0, fee = cancel.querySelector('[data-co-cancel-fee]'), net = cancel.querySelector('[data-co-cancel-net]');
    fee.addEventListener('input', function () {
        var value = Math.min(paid, Math.max(0, parseFloat(fee.value) || 0));
        net.textContent = (paid - value).toLocaleString('ar-EG', {maximumFractionDigits: 2}) + ' ج.م';
    });
})();
(function () {
    var form = document.querySelector('[data-co-form]');
    if (!form) return;
    var complete = form.querySelector('[data-co-complete]');
    var paid = complete && !complete.disabled;
    var parts = Array.prototype.slice.call(form.querySelectorAll('[data-co-editable]'));
    function refresh() {
        if (!complete) return;
        var confirmed = parts.filter(function (part) { return part.classList.contains('is-confirmed'); }).length;
        complete.disabled = !paid || confirmed === 0;
        var label = complete.querySelector('[data-co-complete-label]');
        if (label) label.textContent = confirmed > 0 && confirmed < parts.length ? 'إرسال ' + confirmed + ' من ' + parts.length : 'إتمام الطلب';
    }
    function setLocked(part, locked) {
        part.classList.toggle('is-confirmed', locked);
        part.querySelectorAll('input').forEach(function (input) { input.readOnly = locked; });
        part.querySelector('[data-co-confirm]').hidden = locked;
        part.querySelector('[data-co-edit]').hidden = !locked;
        part.querySelector('[data-co-done]').hidden = !locked;
        refresh();
    }
    function money(value) { return (Math.round(value * 100) / 100).toLocaleString('ar-EG', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' ج.م'; }
    parts.forEach(function (part) {
        var fields = part.querySelector('[data-co-rate]');
        var net = part.querySelector('[data-co-net]');
        var vendorInput = part.querySelector('input[name$="[vendor_order_amount]"]');
        var shippingInput = part.querySelector('input[name$="[shipping_seller_entitlement]"]');
        var delivery = part.querySelector('[data-co-delivery]');
        var payout = part.querySelector('[data-co-payout]');
        function updateNet() {
            if (!net) return;
            var rate = parseFloat(fields.dataset.coRate) || 0;
            var vendor = parseFloat(vendorInput.value) || 0;
            var shipping = parseFloat(shippingInput.value) || 0;
            net.textContent = money(vendor + shipping - Math.round(vendor * rate) / 100);
        }
        [vendorInput, shippingInput].forEach(function (input) { input && input.addEventListener('input', updateNet); });
        updateNet();
        if (delivery && payout) {
            var lastDelivery = delivery.value;
            payout.addEventListener('input', function () { payout.dataset.coManual = '1'; });
            delivery.addEventListener('change', function () {
                // Keep the same gap between delivery and payout unless the admin set the payout date by hand.
                if (payout.dataset.coManual !== '1' && lastDelivery && delivery.value && payout.value) {
                    var gap = (new Date(payout.value) - new Date(lastDelivery));
                    payout.value = new Date(new Date(delivery.value).getTime() + gap).toISOString().slice(0, 10);
                }
                lastDelivery = delivery.value;
                payout.min = delivery.value || payout.min;
            });
        }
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
        // Only confirmed parts are sent; the others keep waiting (each was validated by its own "تم").
        parts.forEach(function (part) {
            if (!part.classList.contains('is-confirmed')) part.querySelectorAll('input').forEach(function (input) { input.disabled = true; });
        });
        if (complete) { complete.textContent = 'جارٍ الإرسال…'; setTimeout(function () { complete.disabled = true; }, 0); }
    });
})();
</script>
@endpush
@endonce

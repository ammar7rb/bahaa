{{-- One customer checkout = one order on this page, even when several vendors fulfil it. --}}
@php
    $coGroups = app(\App\Services\CustomerOrderGroupService::class);
    $coParts = $coGroups->siblings($order, ['details', 'seller.shop', 'customer']);
    $coLead = $coParts->first() ?? $order;
    $coCustomer = $coLead->customer;
    $coCustomerPackage = $coCustomer ? app(\App\Services\AdminDashboardSummary::class)->subscriptions('customer')->where('customer_id', $coCustomer->id)->exists() : null;
    $coPaid = $coParts->every(fn ($part) => $part->payment_status === 'paid');
    $coRejected = $coParts->contains(fn ($part) => $part->activation_status === 'offline_payment_rejected');
    $coTotal = (float) $coParts->sum('order_amount');
    $coShipping = (float) $coParts->sum('shipping_cost');
    $coLines = (int) $coParts->sum(fn ($part) => $part->details->count());
    $coEligibility = app(\App\Services\VendorFulfillmentEligibilityService::class);
    $coAccess = app(\App\Services\VendorAdvertisingAccessService::class);
    $coPricing = app(\App\Services\OrderVendorPricingService::class);
    $coMoney = fn ($amount) => webCurrencyConverter((float) $amount);
@endphp
<section class="card mb-3 co-overview" aria-labelledby="co-overview-title">
    <div class="card-body">
        <div class="co-head">
            <div>
                <h2 class="co-title" id="co-overview-title">الطلب #{{ $coLead->id }}</h2>
                <p class="co-sub">{{ $coLines }} {{ $coLines === 1 ? 'منتج' : 'منتجات' }}@if($coParts->count() > 1) · {{ $coParts->count() }} شحنات من تجار مختلفين@endif · الإجمالي <bdi>{{ $coMoney($coTotal) }}</bdi> (منها شحن <bdi>{{ $coMoney($coShipping) }}</bdi>)</p>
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
            </div>
        </div>

        @if($coCustomer)
            <div class="co-customer">
                <div><strong>{{ trim($coCustomer->f_name.' '.$coCustomer->l_name) ?: 'عميل #'.$coCustomer->id }}</strong> <small class="text-muted"><bdi>{{ $coCustomer->phone }}</bdi></small></div>
                @if($coCustomerPackage)
                    <span class="co-tag is-good">مشترك في باقة</span>
                @else
                    <span class="co-tag is-bad"><i class="fi fi-rr-triangle-warning" aria-hidden="true"></i> العميل ليس مشتركًا في باقة</span>
                @endif
                @if($coCustomer->onboarding_journey === 'checkout_first')<span class="co-tag is-guest">حساب زائر</span>@endif
            </div>
        @endif

        @foreach($coParts as $part)
            @php
                $partPricing = $coPricing->summary($part, null, true);
                $partVendor = $part->seller_is === 'seller' ? $part->seller : null;
                $partNoPackage = $partVendor && $coAccess->requiresSubscription((int) $part->seller_id);
                $partReleased = $part->admin_order_review_status === 'approved';
                $partChoices = app(\App\Services\OrderItemReassignmentService::class)->savedChoices($part);
                $partSlots = $coEligibility->available() && $partVendor
                    ? collect($partPricing['lines'])->mapWithKeys(fn ($line) => [$line['line_id'] => (bool) $coEligibility->slotFor((int) $part->seller_id, (int) $line['product_id'])])
                    : collect();
                $partMixed = $partSlots->unique()->count() > 1;
                $approved = \App\Models\OrderVendorPricing::where('order_id', $part->id)->first();
            @endphp
            <article class="co-part" aria-labelledby="co-part-{{ $part->id }}">
                <header class="co-part-head">
                    <div>
                        <h3 id="co-part-{{ $part->id }}">{{ $coParts->count() > 1 ? 'شحنة '.$loop->iteration.' · ' : '' }}<a href="{{ route('admin.orders.details', $part->id) }}">#{{ $part->id }}</a></h3>
                        <small class="text-muted">{{ translate($part->order_status) }}</small>
                    </div>
                    <div class="co-vendor">
                        <i class="fi fi-rr-shop" aria-hidden="true"></i>
                        @if($partVendor)
                            <a href="{{ route('admin.vendors.view', ['id' => $part->seller_id]) }}">{{ $partVendor->shop?->name ?? 'تاجر #'.$part->seller_id }}</a>
                            @if($partNoPackage)<span class="co-tag is-bad">التاجر غير مشترك في باقة</span>@else<span class="co-tag is-good">مشترك في باقة</span>@endif
                        @else
                            <span>{{ translate('inhouse') }}</span>
                        @endif
                    </div>
                </header>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-2 co-lines">
                        <thead><tr><th>المنتج</th><th>الكمية</th><th>السعر الأصلي</th><th>سعر العميل</th>@if($partVendor)<th>مساحة إعلانية</th>@endif</tr></thead>
                        <tbody>
                        @foreach($partPricing['lines'] as $line)
                            @php $paidUnit = $line['qty'] > 0 ? ((float) $line['selling_unit_price'] - (float) $line['product_discount'] / max(1, $line['qty'])) : (float) $line['selling_unit_price']; @endphp
                            <tr>
                                <td>{{ $line['name'] }}</td>
                                <td>{{ $line['qty'] }}</td>
                                <td>{{ $line['vendor_unit_price'] === null ? '—' : $coMoney($line['vendor_unit_price']) }}</td>
                                <td>{{ $coMoney($paidUnit) }}</td>
                                @if($partVendor)<td>@if($partSlots->get($line['line_id']))<span class="co-tag is-good">داخل مساحة إعلانية</span>@else<span class="co-tag">خارج المساحات</span>@endif</td>@endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if($partReleased)
                    <div class="co-sent"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> أُرسل للتاجر@if($approved) · المنتجات <bdi>{{ $coMoney($approved->procurement_amount) }}</bdi>@endif · الشحن <bdi>{{ $coMoney($part->seller_shipping_allocation ?? 0) }}</bdi></div>
                @elseif(!$partVendor)
                    <p class="small text-muted mb-0">منتج من متجر الشركة؛ لا يلزم إرساله لتاجر.</p>
                @elseif($partChoices->isNotEmpty() || $partMixed)
                    <p class="small mb-0">هذه الشحنة تحتاج توزيعًا مفصلًا. <a href="{{ route('admin.orders.admin-gate.show', $part->id) }}">افتح نموذج الاعتماد الكامل</a>.</p>
                @else
                    <form class="co-release" method="post" action="{{ route('admin.orders.admin-gate.quick-release', $part->id) }}">
                        @csrf
                        <label>سعر المنتجات للتاجر
                            <span class="co-money"><input class="form-control" type="number" name="vendor_order_amount" min="0" step="any" required value="{{ old('vendor_order_amount', $approved?->procurement_amount ?? $partPricing['procurement_amount']) }}"><span>ج.م</span></span>
                        </label>
                        <label>سعر الشحن للتاجر
                            <span class="co-money"><input class="form-control" type="number" name="shipping_seller_entitlement" min="0" max="{{ (float) $part->shipping_cost }}" step="0.01" required value="{{ old('shipping_seller_entitlement', $part->shipping_seller_entitlement ?? $part->seller_shipping_allocation ?? 0) }}"><span>ج.م</span></span>
                        </label>
                        <button class="btn btn-primary" type="submit" @disabled($part->payment_status !== 'paid' || !$partPricing['complete'])>تم</button>
                    </form>
                    @if($part->payment_status !== 'paid')<p class="small text-muted mt-1 mb-0">اعتمد الدفع أولًا ثم أرسل الطلب للتاجر.</p>@endif
                    @if($errors->has('quick_release_'.$part->id))<div class="alert alert-danger py-2 mt-2 mb-0" role="alert">{{ $errors->first('quick_release_'.$part->id) }}</div>@endif
                @endif
            </article>
        @endforeach
    </div>
</section>
@once
@push('css_or_js')
<style>
.co-overview .co-head{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start;justify-content:space-between;margin-bottom:12px}
.co-overview .co-title{font-size:20px;font-weight:800;margin:0 0 4px}
.co-overview .co-sub{margin:0;color:var(--bs-secondary-color,#5b6b80);font-size:13px}
.co-overview .co-head-tags{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.co-tag{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:50px;font-size:12px;font-weight:700;background:#eef2f8;color:#334155}
.co-tag.is-good{background:#e4f6ec;color:#16653c}.co-tag.is-warn{background:#fff3d6;color:#8a5a00}.co-tag.is-bad{background:#fdecea;color:#b42318}.co-tag.is-guest{background:#fff3d6;color:#8a5a00}
.co-overview .co-customer{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:10px 12px;margin-bottom:12px;border:1px solid var(--bs-border-color,#e3eaf4);border-radius:12px}
.co-overview .co-part{padding:12px;margin-top:12px;border:1px solid var(--bs-border-color,#e3eaf4);border-radius:14px}
.co-overview .co-part-head{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center;margin-bottom:8px}
.co-overview .co-part-head h3{font-size:15px;font-weight:800;margin:0}
.co-overview .co-vendor{display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:13px}
.co-overview .co-lines th{font-size:12px;color:var(--bs-secondary-color,#5b6b80);font-weight:700}
.co-overview .co-release{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
.co-overview .co-release label{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700;min-width:180px;flex:1}
.co-overview .co-money{display:flex;align-items:center;gap:6px}
.co-overview .co-money input{min-width:0}
.co-overview .co-release .btn{min-width:96px;min-height:38px}
.co-overview .co-sent{display:flex;gap:6px;align-items:center;color:#16653c;font-weight:700;font-size:13px}
</style>
@endpush
@endonce

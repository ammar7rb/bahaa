{{-- Vendor delivery proof and dues: the countdown runs from delivery; on the due date the administration reviews and approves the payout here. --}}
@php
    // Every vendor order in this checkout: the simple page opens on the checkout, not one vendor order.
    $dpOrders = app(\App\Services\CustomerOrderGroupService::class)->siblings($order)->keyBy('id');
    $dpProofs = \Illuminate\Support\Facades\Schema::hasTable('order_shipping_proofs')
        ? \App\Models\OrderShippingProof::query()->whereIn('order_id', $dpOrders->keys())->where('shipping_status', 'delivered')->latest('id')->get() : collect();
    $dpSettlements = \Illuminate\Support\Facades\Schema::hasTable('seller_settlements')
        ? \App\Models\SellerSettlement::query()->whereIn('order_id', $dpOrders->keys())->get()->keyBy('order_id') : collect();
    // Vendor orders that have a proof or dues to look at.
    $dpShown = $dpOrders->keys()->filter(fn ($id) => $dpProofs->contains('order_id', $id) || $dpSettlements->has($id))->values();
    $dpSettlementService = app(\App\Services\SellerSettlementService::class);
    $dpCustomers = [
        'confirmed' => ['العميل أكد الاستلام', 'is-good'], 'pending' => ['العميل لسه ما أكدش الاستلام', 'is-warn'],
        'expired' => ['انتهت مهلة تأكيد العميل', ''], 'auto_confirmed' => ['اتأكد تلقائيًا بعد انتهاء المهلة', 'is-good'],
        'not_applicable' => ['مفيش تأكيد مطلوب من العميل', ''],
    ];
    $dpReview = ['pending' => ['مستني مراجعتك', 'is-warn'], 'approved' => ['معتمد', 'is-good'], 'rejected' => ['مرفوض', 'is-bad']];
@endphp
@if($dpShown->isNotEmpty())
<section class="card mb-3 dp-card" id="delivery-proof" dir="rtl" aria-labelledby="dp-title">
    <div class="card-body">
        <header class="dp-head">
            <h3 id="dp-title"><i class="fi fi-rr-box-check" aria-hidden="true"></i> إثبات التسليم ومستحقات التاجر</h3>
        </header>
        @foreach($dpShown as $dpOrderId)
        <?php
            $dpOrderProofs = $dpProofs->where('order_id', $dpOrderId);
            $dpPart = $dpOrders->get($dpOrderId);
            $dpSettlement = $dpSettlements->get($dpOrderId);
            $dpPayable = $dpSettlement ? $dpSettlementService->payableAt($dpSettlement, $dpPart) : null;
            $dpConfirm = (string) ($dpPart?->customer_delivery_confirmation_status ?: 'not_applicable');
            $dpCustomer = $dpCustomers[$dpConfirm] ?? [$dpConfirm, ''];
        ?>
        <div class="dp-order">
        <div class="dp-row dp-order-head">
            @if($dpOrders->count() > 1)<strong>طلب داخلي <a href="{{ route('admin.orders.details', ['id' => $dpOrderId, 'full' => 1]) }}">#{{ $dpOrderId }}</a>@if($dpPart?->seller?->shop) · {{ $dpPart->seller->shop->name }}@endif</strong>@endif
            <span class="dp-chip {{ $dpCustomer[1] }}">{{ $dpCustomer[0] }}@if($dpConfirm === 'pending' && $dpPart?->customer_delivery_confirmation_due_at) · لحد {{ $dpPart->customer_delivery_confirmation_due_at->format('Y/m/d') }}@endif</span>
        </div>
        <p class="dp-dues">
            @if(!$dpSettlement)
                مستحقات التاجر هتتسجل لما الطلب يتسلّم.
            @elseif($dpSettlement->status === \App\Models\SellerSettlement::STATUS_RELEASED)
                مستحقات التاجر ({{ webCurrencyConverter((float) $dpSettlement->amount) }}) اتصرفت@if($dpSettlement->released_at) يوم {{ $dpSettlement->released_at->format('Y/m/d') }}@endif.
            @elseif($dpSettlement->status !== \App\Models\SellerSettlement::STATUS_HELD)
                مستحقات التاجر ({{ webCurrencyConverter((float) $dpSettlement->amount) }}): {{ $dpSettlement->status === \App\Models\SellerSettlement::STATUS_DISPUTED ? 'موقوفة للمراجعة' : 'اتلغت' }}.
            @elseif($dpPayable && $dpPayable->isPast() && $dpSettlementService->needsAdminRelease($dpSettlement))
                <strong>ميعاد مستحقات التاجر ({{ webCurrencyConverter((float) $dpSettlement->amount) }}) جه يوم {{ $dpPayable->format('Y/m/d') }} — مستنية اعتمادك للصرف.</strong>
                {{ $dpOrderProofs->isNotEmpty() ? 'راجع الإثبات تحت.' : 'التاجر ما رفعش إثبات تسليم.' }}
            @elseif($dpPayable)
                مستحقات التاجر ({{ webCurrencyConverter((float) $dpSettlement->amount) }}) ميعادها يوم <strong>{{ $dpPayable->format('Y/m/d') }}</strong>@if($dpSettlementService->needsAdminRelease($dpSettlement))، ووقتها هتراجع وتعتمد الصرف@endif.
            @else
                مستحقات التاجر ({{ webCurrencyConverter((float) $dpSettlement->amount) }}) لسه من غير ميعاد.
            @endif
        </p>
        @if($dpSettlement && $dpSettlement->status === \App\Models\SellerSettlement::STATUS_HELD && $dpPayable?->isPast())
            <form method="post" action="{{ route('admin.vendors.financial-center.settlements.release', $dpSettlement->id) }}" class="dp-release">
                @csrf
                <button class="btn btn-success" type="submit" onclick="return confirm('صرف مستحقات التاجر لرصيده المتاح؟')"><i class="fi fi-rr-money-check-edit" aria-hidden="true"></i> اعتماد صرف المستحقات</button>
            </form>
        @endif
        @if($dpOrderProofs->isEmpty())<p class="dp-muted dp-none">التاجر ما رفعش إثبات تسليم للطلب ده.</p>@endif
        <div class="dp-list">
            @foreach($dpOrderProofs as $proof)
                <?php
                    [$dpLabel, $dpTone] = $dpReview[$proof->review_status ?: 'pending'] ?? [$proof->review_status, ''];
                    $dpUrl = route('admin.orders.shipping-proofs.preview', $proof->id);
                    $dpMime = (string) $proof->mime_type;
                ?>
                <article class="dp-item">
                    <a class="dp-media" href="{{ $dpUrl }}" target="_blank" rel="noopener" aria-label="فتح الإثبات في صفحة جديدة">
                        @if(str_starts_with($dpMime, 'image/'))<img src="{{ $dpUrl }}" alt="إثبات التسليم" loading="lazy">
                        @elseif(str_starts_with($dpMime, 'video/'))<video src="{{ $dpUrl }}" muted preload="metadata"></video>
                        @else<span><i class="fi fi-rr-document" aria-hidden="true"></i>{{ $proof->original_name ?: 'ملف' }}</span>@endif
                    </a>
                    <div class="dp-info">
                        <div class="dp-row"><span class="dp-chip {{ $dpTone }}">{{ $dpLabel }}</span><time>{{ $proof->created_at?->format('Y/m/d H:i') }}</time></div>
                        @if($proof->note)<p>ملاحظة التاجر: {{ $proof->note }}</p>@endif
                        @if($proof->review_note && $proof->review_status !== 'pending')<p class="dp-muted">ملاحظتك: {{ $proof->review_note }}</p>@endif
                        <div class="dp-links"><a href="{{ $dpUrl }}" target="_blank" rel="noopener">عرض</a><a href="{{ route('admin.orders.shipping-proofs.download', $proof->id) }}">تحميل</a></div>
                        @if($proof->review_status !== 'approved')
                            <form method="post" action="{{ route('admin.orders.shipping-proofs.review', $proof->id) }}" class="dp-actions">
                                @csrf
                                <input class="form-control" name="review_note" maxlength="1000" placeholder="سبب الرفض (لو هترفض)" aria-label="ملاحظة على الإثبات">
                                <button class="btn btn-primary" name="review_status" value="approved" type="submit" onclick="return confirm('اعتماد الإثبات؟')">اعتماد الإثبات</button>
                                @if($proof->review_status !== 'rejected')<button class="btn btn-outline-danger" name="review_status" value="rejected" type="submit" onclick="var n=this.form.review_note;if(!n.value.trim()){n.focus();alert('اكتب سبب الرفض عشان يوصل للتاجر.');return false;}return true;">رفض</button>@endif
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        </div>
        @endforeach
    </div>
</section>
<style>
.dp-card .dp-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:8px}
.dp-card .dp-head h3{margin:0;font-size:17px;font-weight:800;display:flex;align-items:center;gap:8px}
.dp-card .dp-order+.dp-order{margin-top:18px;padding-top:16px;border-top:1px dashed var(--v2-border,#dbe4f0)}
.dp-card .dp-order-head{margin-bottom:8px}
.dp-card .dp-dues{margin:0 0 14px;padding:10px 14px;border-radius:12px;background:var(--v2-primary-soft,#eef3fb)}
.dp-card .dp-release{margin:-4px 0 14px}
.dp-card .dp-none{margin:0}
.dp-card .dp-list{display:grid;gap:12px}
.dp-card .dp-item{display:grid;grid-template-columns:160px minmax(0,1fr);gap:16px;padding:12px;border:1px solid var(--v2-border,#dbe4f0);border-radius:14px}
.dp-card .dp-media{display:grid;place-items:center;width:160px;height:120px;overflow:hidden;border-radius:10px;background:var(--v2-surface-2,#f4f7fb);color:inherit;text-decoration:none}
.dp-card .dp-media img,.dp-card .dp-media video{width:100%;height:100%;object-fit:cover}
.dp-card .dp-media span{display:flex;flex-direction:column;align-items:center;gap:6px;padding:8px;font-size:12px;text-align:center;overflow-wrap:anywhere}
.dp-card .dp-info{display:flex;flex-direction:column;gap:6px;min-width:0}
.dp-card .dp-info p{margin:0}
.dp-card .dp-row{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
.dp-card .dp-row time,.dp-card .dp-muted{font-size:12px;color:var(--v2-fg-dim,#5a6b82)}
.dp-card .dp-links{display:flex;gap:14px;font-size:13px}
.dp-card .dp-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:4px}
.dp-card .dp-actions .form-control{flex:1 1 220px;max-width:360px}
.dp-card .dp-chip{display:inline-flex;padding:3px 10px;border-radius:50px;font-size:12px;font-weight:700;background:var(--v2-chip,#edf2fa)}
.dp-card .dp-chip.is-good{background:rgba(22,163,74,.14);color:#16a34a}
.dp-card .dp-chip.is-warn{background:rgba(234,179,8,.16);color:#b98500}
.dp-card .dp-chip.is-bad{background:rgba(220,38,38,.14);color:#dc2626}
@media(max-width:575px){.dp-card .dp-item{grid-template-columns:1fr}.dp-card .dp-media{width:100%}}
</style>
@endif

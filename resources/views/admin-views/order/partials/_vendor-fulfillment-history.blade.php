@if(\Illuminate\Support\Facades\Schema::hasColumn('vendor_fulfillment_requests','accepted_at'))
@once
<style>
.afh{direction:rtl;font-size:13px;color:#192e4a}
.afh-card{border:1px solid #dce5f0;border-radius:14px;background:#fff;padding:18px;margin-bottom:16px}
.afh-card.is-closed{border-color:#f3d2d2;background:#fffbfb}
.afh-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}
.afh-head h4{margin:0;font-size:15px;font-weight:700}
.afh-pill{display:inline-flex;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:700;background:#e8f0fd;color:#204b91}
.afh-pill.is-danger{background:#fde8e8;color:#b42318}.afh-pill.is-success{background:#e5f6ec;color:#17733d}
.afh-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin:0 0 14px}
.afh-grid div{background:#f6f8fc;border-radius:10px;padding:10px 12px}
.afh-grid dt{font-size:11px;color:#64748b;font-weight:500;margin-bottom:4px}
.afh-grid dd{margin:0;font-weight:700;font-size:13px;overflow-wrap:anywhere}
.afh-note{background:#f6f8fc;border-radius:10px;padding:10px 12px;margin-bottom:10px;line-height:1.8}
.afh-refund{border:2px solid #f0b429;background:#fffaf0;border-radius:14px;padding:16px;margin:14px 0}
.afh-refund h5{margin:0 0 6px;font-size:15px;font-weight:800;color:#7a4b00}
.afh-refund p{margin:0 0 12px;color:#7a4b00;line-height:1.8}
.afh-refund.is-done{border-color:#22a06b;background:#f1fbf5}.afh-refund.is-done h5,.afh-refund.is-done p{color:#17733d}
.afh-refund-lines{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-bottom:10px}
.afh-refund label{display:block;font-size:12px;font-weight:600;margin-bottom:6px}
.afh-methods{display:flex;gap:14px;flex-wrap:wrap;margin:6px 0 10px}
.afh-methods label{display:flex;gap:6px;align-items:center;font-weight:600;margin:0}
.afh-actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.afh details{margin-top:10px}.afh summary{cursor:pointer;font-weight:700;color:#204b91}
.afh-timeline{list-style:none;padding:0;margin:10px 0 0;border-inline-start:2px solid #dce5f0}
.afh-timeline li{position:relative;padding:4px 14px 8px}
.afh-timeline li::before{content:"";position:absolute;inset-inline-start:-6px;top:9px;width:10px;height:10px;border-radius:50%;background:#204b91}
.afh-timeline time{color:#64748b;font-size:11px;display:block}
</style>
@endonce
<div class="afh">
@if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if($errors->has('refund') || $errors->has('fulfillment'))<div class="alert alert-danger" role="alert">{{ $errors->first('refund') ?: $errors->first('fulfillment') }}</div>@endif
@foreach($fulfillmentRequests as $requestPart)
@php
    $afhClosed = in_array($requestPart->status, ['rejected','canceled','reassigned'], true);
    $portionReview = \Illuminate\Support\Facades\DB::table('vendor_fulfillment_financial_reviews')->where('request_id',$requestPart->id)->first();
    $penaltyRule = $requestPart->penalty_rule_snapshot;
    $afhRefunds = \App\Models\RefundRequest::where('fulfillment_request_id', $requestPart->id)->get();
    $afhRefunded = (float) $afhRefunds->where('status','refunded')->sum('amount');
    $afhSuggested = ($portionReview && $order->payment_status === 'paid')
        ? app(\App\Services\VendorFulfillmentRefundService::class)->suggested($requestPart, $order) : [];
    $afhLines = \App\Models\OrderDetail::whereIn('id', array_keys($afhSuggested))->get()->keyBy('id');
@endphp
<section class="afh-card {{ $afhClosed ? 'is-closed' : '' }}">
    <header class="afh-head">
        <h4>جزء التنفيذ #{{ $requestPart->id }}</h4>
        <span class="afh-pill {{ $afhClosed ? 'is-danger' : ($requestPart->status === 'delivered' ? 'is-success' : '') }}">{{ \App\Services\VendorFulfillmentDecisionService::LABELS[$requestPart->status] ?? $requestPart->status }}</span>
    </header>
    <dl class="afh-grid">
        <div><dt>إتاحة التفاصيل للتاجر</dt><dd>{{ $requestPart->unlocked_at ?? 'لم تتح' }}</dd></div>
        <div><dt>قبول التاجر</dt><dd>{{ $requestPart->accepted_at ?? 'لم يقبل' }}</dd></div>
        @if($requestPart->rejected_at)<div><dt>الرفض قبل القبول</dt><dd>{{ $requestPart->rejected_at }}</dd></div>@endif
        @if($requestPart->canceled_at)<div><dt>الإلغاء</dt><dd>{{ $requestPart->canceled_at }}</dd></div>@endif
        @if($requestPart->decision_reason)<div><dt>السبب</dt><dd>{{ $requestPart->decision_reason }}</dd></div>@endif
        @if($penaltyRule && (float)($penaltyRule['assessed_amount'] ?? 0) > 0)
            <div><dt>غرامة على التاجر</dt><dd class="text-danger">{{ number_format((float)$penaltyRule['assessed_amount'],2) }} ج.م — محصل {{ number_format((float)($penaltyRule['wallet_collected'] ?? 0),2) }} — مديونية {{ number_format((float)($penaltyRule['debt_assessed'] ?? 0),2) }} — {{ ($penaltyRule['mode'] ?? 'fixed') === 'percentage' ? 'نسبة '.($penaltyRule['percentage'] ?? '').'٪' : 'مبلغ ثابت' }}</dd></div>
        @endif
    </dl>
    @if($requestPart->unlock_snapshot)<p class="afh-note">تخصيص المساحات: اشتراك #{{ $requestPart->unlock_snapshot['subscription_id'] ?? 0 }} — رسوم {{ $requestPart->unlock_snapshot['total'] ?? 0 }} ج.م — خصم {{ $requestPart->unlock_snapshot['wallet_debit'] ?? 0 }} — دين {{ $requestPart->unlock_snapshot['debt'] ?? 0 }}. مرجع الرسم: {{ $requestPart->unlock_snapshot['debt_charge_id'] ?? 'دون رسم إضافي' }}.</p>@endif

    @if($portionReview && $order->payment_status === 'paid')
        @if($afhSuggested)
        <div class="afh-refund" role="alert">
            <h5>مطلوب رد {{ number_format(array_sum($afhSuggested),2) }} ج.م للعميل</h5>
            <p>العميل دفع ثمن هذا الجزء و{{ $requestPart->status === 'rejected' ? 'رُفض' : 'أُلغي' }}، ولم يُرد له المبلغ بعد. الغرامة على التاجر منفصلة ولا تُخصم من مبلغ العميل.@if($afhRefunded > 0) تم رد {{ number_format($afhRefunded,2) }} ج.م سابقًا.@endif</p>
            <form method="post" action="{{ route('admin.orders.fulfillment.refund-now',$requestPart->id) }}" data-afh-refund>@csrf
                <div class="afh-refund-lines">
                    @foreach($afhSuggested as $lineId => $lineAmount)
                    <div><label for="afh-amount-{{ $lineId }}">{{ \Illuminate\Support\Str::limit(data_get(json_decode($afhLines[$lineId]->getRawOriginal('product_details') ?? '{}', true), 'name', 'منتج'), 40) }} — بند #{{ $lineId }}</label>
                        <input id="afh-amount-{{ $lineId }}" class="form-control" type="number" name="amounts[{{ $lineId }}]" min="0" step="0.01" value="{{ number_format($lineAmount,2,'.','') }}" required></div>
                    @endforeach
                </div>
                <div class="afh-methods" role="radiogroup" aria-label="طريقة الرد">
                    @unless($order->is_guest)
                        <label><input type="radio" name="method" value="purchase_wallet" checked> رصيد المشتريات للعميل (فوري)</label>
                    @endunless
                    <label><input type="radio" name="method" value="manual" @checked($order->is_guest)> تحويل يدوي (فودافون كاش/إنستا باي/بنك)</label>
                </div>
                @if($order->is_guest)
                    <p>طلب زائر: الرد يدوي فقط للمرسل الأصلي مع رقم مرجع التحويل</p>
                @endif
                <label>مرجع التحويل اليدوي (مطلوب للتحويل اليدوي فقط)<input class="form-control mb-2" name="reference" maxlength="191" @required($order->is_guest)></label>
                <label>ملاحظة الرد<input class="form-control mb-3" name="note" maxlength="1000" required value="رد مبلغ {{ $requestPart->status === 'rejected' ? 'جزء مرفوض' : 'إلغاء التاجر بعد القبول' }} — طلب #{{ $order->id }}"></label>
                <div class="afh-actions"><button class="btn btn-primary">رد المبلغ للعميل الآن</button><small class="text-muted">
                    @unless($order->is_guest)يصل العميلَ إشعار بالرد.@endunless
                    تُسجَّل المراجعة المالية تلقائيًا.
                </small></div>
            </form>
        </div>
        @endif
        @if($afhRefunds->isNotEmpty())
        <div class="afh-refund {{ $afhRefunded > 0 ? 'is-done' : '' }}"><h5>{{ $afhRefunded > 0 ? 'تم رد '.number_format($afhRefunded,2).' ج.م للعميل' : 'طلب رد مُعد وبانتظار الصرف' }}</h5><p>@foreach($afhRefunds as $done)<a href="{{ route('admin.refund-section.refund.details',$done->id) }}">استرداد #{{ $done->id }}</a> ({{ translate($done->status) }}) @endforeach</p></div>
        @endif
    @endif

    @if($portionReview && $portionReview->status==='pending' && !$afhSuggested)
    <details><summary>تسجيل اكتمال المراجعة المالية يدويًا</summary>
        <form method="post" class="mt-2" action="{{ route('admin.orders.fulfillment.financial-review',$requestPart->id) }}">@csrf
            <label>مرجع قرار الاسترداد أو التسوية<input class="form-control my-2" name="financial_reference" maxlength="191" required></label>
            <label>نتيجة المراجعة وسببها<textarea class="form-control my-2" name="note" maxlength="2000" required></textarea></label>
            <p class="text-muted">هذا التسجيل لا يحرك أي أموال.</p>
            <button class="btn btn-outline-primary">تسجيل اكتمال المراجعة</button>
        </form>
    </details>
    @elseif($portionReview && $portionReview->status==='reviewed')
    <p class="afh-note">المراجعة المالية مكتملة — بواسطة #{{ $portionReview->reviewed_by }} في {{ $portionReview->reviewed_at }}. {{ $portionReview->admin_note }}</p>
    @endif

    <details><summary>سجل الأحداث</summary><ul class="afh-timeline">@foreach(\Illuminate\Support\Facades\DB::table('vendor_fulfillment_events')->where('request_id',$requestPart->id)->orderBy('id')->get() as $partEvent)<li><time>{{ $partEvent->created_at }}</time>{{ ['forwarded'=>'تحويل الإدارة','pending_vendor'=>'تصنيف التعليق بعد 24 ساعة','package_confirmed'=>'تأكيد الباقة دون قبول','unlocked'=>'تخصيص المساحة وإتاحة التفاصيل','accepted'=>'قبول التاجر','rejected'=>'رفض مجاني قبل القبول','canceled'=>'إلغاء','preparing'=>'بدء التجهيز','ready'=>'جاهز للشحن','shipping'=>'شحن','delivered'=>'تسليم','individual_split'=>'فصل منتج'][$partEvent->event_type] ?? $partEvent->event_type }}</li>@endforeach</ul></details>

    @if(in_array($requestPart->status,['ready','shipping'],true) && !in_array($order->order_status,['canceled','returned','failed','delivered'],true))
    <form class="mt-3" method="post" action="{{ route('admin.orders.fulfillment.update',$requestPart->id) }}">@csrf<input type="hidden" name="action" value="{{ $requestPart->status==='ready'?'shipping':'delivered' }}"><label class="w-100">ملاحظة {{ $requestPart->status==='ready'?'الشحن':'التسليم' }}<input class="form-control my-2" name="reason" maxlength="1000" required></label><button class="btn btn-primary">{{ $requestPart->status==='ready'?'بدء شحن هذا الجزء':'تسجيل تسليم هذا الجزء' }}</button></form>
    @endif
</section>
@endforeach
</div>
<script>
document.addEventListener('submit', function (e) {
    var form = e.target.closest && e.target.closest('[data-afh-refund]');
    if (!form) return;
    var method = (form.querySelector('[name="method"]:checked') || {}).value;
    var ref = form.querySelector('[name="reference"]');
    if (method === 'manual' && ref && !ref.value.trim()) { e.preventDefault(); ref.focus(); alert('اكتب مرجع التحويل اليدوي.'); return; }
    var total = 0; form.querySelectorAll('[name^="amounts["]').forEach(function (i) { total += parseFloat(i.value) || 0; });
    if (!confirm('تأكيد رد ' + total.toFixed(2) + ' ج.م للعميل؟ لا يمكن تكرار هذا الرد.')) e.preventDefault();
});
</script>
@endif

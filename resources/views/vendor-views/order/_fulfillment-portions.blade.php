@if($row['fulfillment_eligibility']['portion_actions_enabled'] ?? false)
@php
    // Acceptance starts preparation automatically, so "accepted" and "preparing" are one step for the vendor.
    $vfSteps = ['available' => 'مراجعة الطلب', 'preparing' => 'قبول وتجهيز', 'ready' => 'جاهز للتسليم', 'shipping' => 'قيد الشحن', 'delivered' => 'تم التسليم'];
    $vfOrder = array_keys($vfSteps);
    $vfButtons = ['accept' => 'قبول الطلب وبدء التجهيز', 'preparing' => 'بدء التجهيز', 'ready' => 'جاهز للتسليم للشحن', 'shipping' => 'بدء الشحن'];
    $vfHints = [
        'available' => 'راجع المنتجات والمستحقات، ثم اقبل الطلب أو ارفضه.',
        'accepted' => 'الطلب مقبول. ابدأ التجهيز.',
        'preparing' => 'الطلب قيد التجهيز. بعد تجهيز المنتجات اضغط «جاهز للتسليم للشحن».',
        'ready' => 'الطلب جاهز. سيتم استلامه للشحن.',
        'shipping' => 'الطلب في الطريق للعميل.',
        'delivered' => 'تم تسليم هذا الجزء.',
        'rejected' => 'تم رفض هذا الجزء قبل القبول.',
        'canceled' => 'تم إلغاء هذا الجزء بعد القبول.',
        'reassigned' => 'أعادت الإدارة تعيين هذا المنتج.',
    ];
@endphp
<section class="vf-section vf-decisions" dir="rtl">
    <h3>قرارات الطلب</h3>
    @foreach($row['fulfillment_eligibility']['portions'] as $portion)
    @php
        $vfStatus = $portion['status'];
        $vfClosed = in_array($vfStatus, ['rejected', 'canceled', 'reassigned'], true);
        $vfCurrent = $vfStatus === 'accepted' ? 'preparing' : $vfStatus;
        $vfIndex = array_search($vfCurrent, $vfOrder, true);
        $vfActions = $portion['actions'] ?? [];
        $vfProgress = array_values(array_filter($vfActions, fn ($a) => isset($vfButtons[$a])));
        $vfDanger = array_values(array_filter($vfActions, fn ($a) => in_array($a, ['reject', 'cancel'], true)));
        $vfMultiLine = count($portion['line_ids'] ?? []) > 1;
    @endphp
    <article class="vf-portion {{ $vfClosed ? 'is-closed' : '' }}">
        <header class="vf-portion-head">
            <div>
                <h4>جزء التنفيذ #{{ $portion['id'] }}</h4>
                <p class="vf-portion-hint">{{ $vfHints[$vfStatus] ?? '' }}</p>
            </div>
            <div class="vf-portion-meta">
                {{-- The stage is shown once, in the steps below; no separate status pill. --}}
                <span class="vf-portion-amount {{ $vfClosed ? 'is-closed' : '' }}">
                    <span class="vf-portion-amount-icon" aria-hidden="true"><i class="fi fi-rr-wallet"></i></span>
                    <span class="vf-portion-amount-copy"><small>{{ $vfClosed ? 'القيمة المسجلة (غير مستحقة)' : 'مستحقك من هذا الجزء' }}</small>
                    <b>{{ webCurrencyConverter($portion['amount']) }}</b></span>
                    @if(isset($portion['vendor_merchandise_amount']))<small class="vf-portion-split"><bdi>{{ webCurrencyConverter((float) $portion['vendor_merchandise_amount']) }}</bdi> منتجات + <bdi>{{ webCurrencyConverter((float) $portion['vendor_shipping_amount']) }}</bdi> شحن</small>@endif
                </span>
            </div>
        </header>

        @if($portion['can_request_unlock'] ?? false)
            <div class="vf-portion-actions">
                <a class="btn btn--primary" href="{{ route('vendor.fulfillment.quote',$portion['id']) }}">تخصيص المساحة وعرض التفاصيل</a>
                <a class="btn btn-outline-primary" href="{{ route('vendor.packages.index') }}">اختيار باقة</a>
            </div>
        @else
            @if(!$vfClosed)
            <ol class="vf-stepper" aria-label="مراحل تنفيذ الطلب">
                @foreach($vfSteps as $step => $stepLabel)
                    @php($stepIndex = array_search($step, $vfOrder, true))
                    <li class="{{ $vfIndex !== false && $stepIndex < $vfIndex ? 'is-done' : '' }} {{ $stepIndex === $vfIndex ? 'is-current' : '' }}" @if($stepIndex === $vfIndex) aria-current="step" @endif>
                        <span class="vf-step-dot" aria-hidden="true">{{ $vfIndex !== false && $stepIndex < $vfIndex ? '✓' : $loop->iteration }}</span>
                        <span class="vf-step-label">{{ $stepLabel }}</span>
                    </li>
                @endforeach
            </ol>
            @else
            <div class="vf-closed-note">
                <strong>{{ $portion['status_label'] ?? $vfStatus }}</strong>
                @if(!empty($portion['decision_reason']))<span>السبب: {{ $portion['decision_reason'] }}</span>@endif
            </div>
            @endif

            @if(in_array($vfStatus, ['accepted', 'preparing', 'ready'], true) && $vfMultiLine)
                <form method="post" class="vf-inline-form" action="{{ route('vendor.fulfillment.decide',$portion['id']) }}">@csrf
                    <input type="hidden" name="action" value="separate">
                    <label>الطلب فيه أكثر من منتج — اختر المنتج لمتابعة إجراءاته بشكل مستقل
                        <select class="form-control mt-2" name="line_id" required><option value="">اختر المنتج</option>@foreach($portion['line_ids'] as $lineId)@php($lineInfo = collect($row['order_details'] ?? [])->firstWhere('id', $lineId))<option value="{{ $lineId }}">{{ data_get($lineInfo, 'product_details.name', 'منتج الطلب') }} #{{ $lineId }}</option>@endforeach</select>
                    </label>
                    <button class="btn btn-outline-primary">فصل المنتج</button>
                </form>
            @else
                @if($vfProgress)
                <div class="vf-portion-actions">
                    @foreach($vfProgress as $action)
                    <form method="post" action="{{ route('vendor.fulfillment.decide',$portion['id']) }}" class="vf-action-form">@csrf
                        <input type="hidden" name="action" value="{{ $action }}">
                        @if($vfStatus === 'available' && $vfMultiLine)
                            <label class="vf-line-select">المنتج
                                <select class="form-control" name="line_id" required><option value="">اختر المنتج</option>@foreach($portion['line_ids'] as $lineId)@php($lineInfo = collect($row['order_details'] ?? [])->firstWhere('id', $lineId))<option value="{{ $lineId }}">{{ data_get($lineInfo, 'product_details.name', 'منتج الطلب') }} #{{ $lineId }}</option>@endforeach</select>
                            </label>
                        @endif
                        <button class="btn btn--primary vf-btn-main" data-vf-submit>{{ $vfButtons[$action] }}</button>
                    </form>
                    @endforeach
                </div>
                @endif

                @foreach($vfDanger as $action)
                <details class="vf-danger-zone">
                    <summary class="vf-danger-btn"><i class="fi fi-rr-cross-circle" aria-hidden="true"></i> {{ $action === 'reject' ? 'رفض الطلب' : 'إلغاء الطلب بعد القبول' }}</summary>
                    <form method="post" action="{{ route('vendor.fulfillment.decide',$portion['id']) }}" @if($action === 'cancel') data-vf-confirm="هل أنت متأكد من إلغاء الطلب؟ سيتم تسجيل غرامة {{ number_format((float)($portion['cancellation_preview']['assessed_amount'] ?? 0),2) }} ج.م عليك ولا يمكن التراجع." @endif>@csrf
                        <input type="hidden" name="action" value="{{ $action }}">
                        @if($vfStatus === 'available' && $vfMultiLine)
                            <label>المنتج<select class="form-control my-2" name="line_id" required><option value="">اختر المنتج</option>@foreach($portion['line_ids'] as $lineId)@php($lineInfo = collect($row['order_details'] ?? [])->firstWhere('id', $lineId))<option value="{{ $lineId }}">{{ data_get($lineInfo, 'product_details.name', 'منتج الطلب') }} #{{ $lineId }}</option>@endforeach</select></label>
                        @endif
                        @if($action === 'cancel')
                            <input type="hidden" name="penalty_revision" value="{{ $portion['cancellation_preview']['revision'] }}">
                            <div class="vf-penalty-box">
                                <strong>غرامة الإلغاء: {{ number_format((float)$portion['cancellation_preview']['assessed_amount'],2) }} ج.م</strong>
                                <span>تُخصم من رصيد المدفوعات، وأي عجز يُسجَّل مديونية عليك.
                                @if(($portion['cancellation_preview']['mode']??'fixed')==='percentage') النسبة {{ $portion['cancellation_preview']['percentage'] }}٪ من مستحق بضائع هذا الجزء دون الشحن والضرائب وهامش الشركة. @else مبلغ ثابت لهذا الجزء. @endif</span>
                            </div>
                        @endif
                        <label class="w-100">سبب {{ $action === 'reject' ? 'الرفض' : 'الإلغاء' }}<input class="form-control my-2" name="reason" maxlength="1000" required placeholder="اكتب السبب بوضوح"></label>
                        <button class="btn btn-danger">{{ $action === 'reject' ? 'تأكيد الرفض' : 'تأكيد الإلغاء ودفع الغرامة' }}</button>
                    </form>
                </details>
                @endforeach
            @endif

            @if($portion['delivery_proof_required'] ?? false)
                <form method="post" enctype="multipart/form-data" class="vf-inline-form" action="{{ route('vendor.fulfillment.proof',$portion['id']) }}">@csrf
                    <label>إثبات تسليم هذا الجزء (صورة أو PDF أو فيديو)<input class="form-control mt-2" type="file" name="proof" accept="image/*,application/pdf,video/mp4" required></label>
                    <button class="btn btn--primary" data-vf-submit>إرفاق الإثبات وتأكيد التسليم</button>
                </form>
            @endif

            <dl class="vf-portion-facts">
                @if(!empty($portion['accepted_at']))<div><dt>وقت القبول</dt><dd>{{ \Carbon\Carbon::parse($portion['accepted_at'])->format('Y-m-d H:i') }}</dd></div>@endif
                @if(!empty($portion['canceled_at']))<div><dt>وقت الإلغاء</dt><dd>{{ \Carbon\Carbon::parse($portion['canceled_at'])->format('Y-m-d H:i') }}</dd></div>@endif
                @if(!empty($portion['penalty']) && (float)($portion['penalty']['assessed_amount'] ?? 0) > 0)<div class="is-danger"><dt>الغرامة المسجلة</dt><dd>{{ number_format((float)$portion['penalty']['assessed_amount'],2) }} ج.م — المحصل {{ number_format((float)($portion['penalty']['wallet_collected']??0),2) }} — مديونية {{ number_format((float)($portion['penalty']['debt_assessed']??0),2) }}</dd></div>@endif
            </dl>
        @endif
    </article>
    @endforeach
</section>
@once
<script>
document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.closest || !form.closest('.vf-decisions')) return;
    var question = form.getAttribute('data-vf-confirm');
    if (question && !window.confirm(question)) { e.preventDefault(); return; }
    // Prevent double submits while the step is saved.
    form.querySelectorAll('button').forEach(function (b) { b.disabled = true; b.classList.add('is-busy'); });
});
</script>
@endonce
@endif

@php($tabs=['current'=>'الاشتراكات الحالية','subscriptions'=>'سجل المعاملات','actions'=>'إجراءات الإدارة'])@include('admin-views.customer.accounts.tabs')
@if($customer && $can('subscriptions_manage'))
<section class="ca-panel"><h2>إدارة باقة العميل</h2><p>خصم وتفعيل تلقائي عند كفاية المحفظة. الاشتراك والتجديد والترقية والتخفيض تبدأ مدة جديدة من 30 يومًا بالسعر الحالي. تجديد الحد لا يمحو الاستخدام ولا يمدد المدة.</p>
<p>التجديد التلقائي: <strong>{{ $customer->package_auto_renew?'مفعّل':'معطّل' }}</strong>@if($customer->package_auto_renew_failed_at) — الباقة متوقفة بانتظار إيداع كافٍ، وتتجدد تلقائيًا بعده.@endif</p>
<div class="ca-actions">
@foreach(['activation'=>'اشتراك جديد','renew_package'=>'تجديد الباقة','upgrade'=>'ترقية الباقة','downgrade'=>'تخفيض الباقة','renew_limit'=>'تجديد الحد الشرائي'] as $intent=>$intentLabel)
@php($available=match($intent){'activation'=>!$active,'renew_package'=>(bool)$latestSubscription,'upgrade'=>$active && $catalog->contains(fn($p)=>(float)$p->purchase_limit>(float)$active->granted_allowance),'downgrade'=>$active && $catalog->contains(fn($p)=>(float)$p->purchase_limit<(float)$active->granted_allowance),'renew_limit'=>(bool)$active})
<button class="btn btn-outline-primary" type="button" data-ca-open="ca-subscription" data-ca-intent="{{ $intent }}" @disabled(!$available)>{{ $intentLabel }}</button>
@endforeach
@foreach(['auto_on'=>'تفعيل التجديد التلقائي','auto_off'=>'تعطيل التجديد التلقائي','cancel'=>'إلغاء الاشتراك عند نهاية المدة'] as $control=>$controlLabel)
@if(($control==='auto_on' && $active && $customer->is_active && !$customer->package_auto_renew && !$customer->account_deleted_at) || ($control!=='auto_on' && $customer->package_auto_renew))
<button class="btn btn-outline-primary" type="button" data-ca-open="ca-control-{{ $control }}"><i class="fi fi-rr-{{ $control==='auto_on'?'play-circle':($control==='cancel'?'calendar-minus':'pause-circle') }}" aria-hidden="true"></i>{{ $controlLabel }}</button>
@endif
@endforeach</div>
@foreach(['auto_on'=>'تفعيل التجديد التلقائي','auto_off'=>'تعطيل التجديد التلقائي','cancel'=>'إلغاء الاشتراك عند نهاية المدة'] as $control=>$controlLabel)
<dialog id="ca-control-{{ $control }}" class="ca-dialog" aria-labelledby="ca-control-title-{{ $control }}"><form method="post" action="{{ route('admin.customer.accounts.subscription-control') }}" data-ca-financial>@csrf<h2 id="ca-control-title-{{ $control }}">{{ $controlLabel }}</h2><p>عميل <bdi>{{ $customer->administrative_reference }}</bdi>. @if($control==='cancel')تظل الباقة سارية حتى {{ $active?->expires_at?->format('Y/m/d H:i') ?: 'موعد انتهائها' }}، دون رد تلقائي للرسوم.@elseif($control==='auto_on')يستخدم التجديد خدمة المحفظة الحالية والسعر المتاح وقت التنفيذ، ويتوقف عند التعذر مع إشعار.@endif</p><input type="hidden" name="control" value="{{ $control }}"><label>مرجع طلب الدعم «اختياري»<input class="form-control" name="support_reference" maxlength="191"></label>@include('admin-views.customer.accounts.confirmation')<label class="ca-check"><input type="checkbox" name="authorized_request" value="1" required> أؤكد طلب العميل وموافقته على هذا الإجراء وشروطه.</label><footer><button type="button" class="btn btn-secondary" data-ca-close>رجوع</button><button class="btn btn-primary">تأكيد القرار</button></footer></form></dialog>
@endforeach
<dialog id="ca-subscription" class="ca-dialog" aria-labelledby="ca-subscription-title"><form method="post" action="{{ route('admin.customer.accounts.subscription') }}" data-ca-financial data-ca-subscription>@csrf
<h2 id="ca-subscription-title">معاملة الباقة من محفظة العميل</h2><p>{{ $customer->f_name }} · <bdi>{{ $customer->administrative_reference }}</bdi></p>
<label for="ca-sub-operation">العملية المطلوبة</label><select id="ca-sub-operation" name="intent" class="form-control" data-active-package="{{ $active?->package_id }}" data-latest-package="{{ $latestSubscription?->package_id }}" data-active-limit="{{ $active?->granted_allowance ?? 0 }}" required>
<option value="activation" @disabled($active) @selected(!$active)>اشتراك جديد — عند عدم وجود باقة نشطة</option>
<option value="renew_package" @disabled(!$latestSubscription) @selected($active)>تجديد — نفس الباقة</option>
<option value="upgrade" @disabled(!$active)>ترقية — باقة بحد شرائي أعلى</option>
<option value="downgrade" @disabled(!$active)>تخفيض — باقة بحد شرائي أقل</option>
@if($active)<option value="renew_limit">تجديد الحد الشرائي — دون تمديد مدة الباقة</option>@endif
</select><input type="hidden" name="operation" value="purchase"><p data-ca-operation-note role="status"></p>
<label for="ca-package">الباقة</label><select id="ca-package" name="package_id" class="form-control" required>@foreach($catalog as $package)<option value="{{ $package->id }}" data-allowance="{{ $package->purchase_limit }}" data-price="{{ $package->package_price }}" data-renewal="{{ $package->renewal_price }}" data-token="{{ app(\App\Services\CustomerPackageCatalogService::class)->token($package,'package') }}">{{ $package->name }} — {{ number_format((float)$package->package_price, 2) }} ج.م — حد شرائي {{ number_format((float)$package->purchase_limit, 2) }}</option>@endforeach</select>
<p data-ca-price role="status"></p><input type="hidden" name="quote_token"><input type="hidden" name="expected_amount"><input type="hidden" name="expected_subscription_id" value="{{ $active?->id }}"><input type="hidden" name="expected_revision" value="{{ $active?->limit_revision ?? 0 }}">
<label>مرجع طلب الدعم «اختياري»<input class="form-control" name="support_reference" maxlength="191" placeholder="رقم محادثة الدعم أو مرجع الطلب"></label>
@include('admin-views.customer.accounts.confirmation')
<label class="ca-check"><input type="checkbox" name="authorized_request" value="1" required> أؤكد وجود طلب مفوّض من العميل وموافقته على العملية والسعر المعروض.</label>
<footer><button class="btn btn-secondary" type="button" data-ca-close>رجوع</button><button class="btn btn-primary" type="submit">تأكيد الخصم وتنفيذ المعاملة</button></footer></form></dialog>
</section>
@endif
@if($tab==='current')
    @include('admin-views.customer.accounts.current-subscriptions')
@elseif($tab==='actions')
    @include('admin-views.customer.accounts.subscription-filters')
    @include('admin-views.customer.accounts.action-history')
@else
<section class="ca-panel"><h2>سجل الاشتراكات والمعاملات</h2>
@include('admin-views.customer.accounts.subscription-filters')
<div class="ca-table ca-table-subscriptions" role="region" tabindex="0" aria-label="الاشتراكات"><table><thead><tr><th>العميل</th><th>الباقة والعملية</th><th>السريان</th><th>الانتهاء</th><th>المبلغ والطريقة</th><th>الحالة والمنفّذ</th><th>التجديد التلقائي</th><th>المصدر / طلب الدعم</th><th>المرجع</th></tr></thead><tbody>@forelse($payments as $payment)<tr><td><a class="ca-account-reference" href="{{ $accountLink($payment->customer_id) }}"><bdi>{{ \App\Services\AdministrativeReferenceService::format('customer',$payment->customer_id) }}</bdi></a><span class="ca-cell-secondary">{{ $payment->customer?->f_name }}</span></td><td>{{ $payment->terms_name ?: '—' }}<br>{{ ['activation'=>'اشتراك','renew_package'=>'تجديد باقة','downgrade'=>'تخفيض الباقة','upgrade'=>'ترقية','renew_limit'=>'تجديد الحد الشرائي','increase'=>'زيادة الحد'][$payment->purchase_kind]??$payment->purchase_kind }}</td><td>{{ $payment->approved_at?->format('Y/m/d H:i') ?: '—' }}</td><td>{{ $paymentSubscriptions->get($payment->id)?->expires_at?->format('Y/m/d H:i') ?: $payment->subscription_expires_at?->format('Y/m/d H:i') ?: '—' }}</td><td><bdi>{{ number_format((float)$payment->quoted_amount, 2) }} {{ $payment->currency_code }}</bdi><br>{{ $payment->payment_method==='wallet_balance'?'المحفظة':($payment->payment_method ?: '—') }}</td><td><span class="ca-status" data-state="{{ translate($payment->status) }}">{{ $statuses[$payment->status]??$payment->status }}</span><br>{{ $payment->reviewed_by?'الموظف #'.$payment->reviewed_by:($payment->payment_method==='wallet_balance'?'تنفيذ آلي من المحفظة':'—') }}</td><td>{{ array_key_exists('auto_renew',$payment->terms_snapshot??[])?($payment->terms_snapshot['auto_renew']?'مفعّل وقت المعاملة':'معطّل وقت المعاملة'):'غير مسجل تاريخيًا' }}</td><td>{{ ['support'=>'الدعم الفني','admin'=>'الإدارة','self_service'=>'خدمة ذاتية','system'=>'النظام'][$paymentActions->get($payment->payment_reference)?->source??($payment->terms_snapshot['source']??'')]??'المسار الأصلي' }}<br><bdi>{{ $paymentActions->get($payment->payment_reference)?->support_reference }}</bdi></td><td><bdi>{{ $payment->payment_reference ?: '—' }}</bdi></td></tr>@empty<tr><td colspan="9" class="ca-empty">لا توجد معاملات مطابقة. تظهر الخدمة الذاتية والمساعدة الإدارية في السجل نفسه.</td></tr>@endforelse</tbody></table></div>{{ $payments->links() }}</section>
@endif

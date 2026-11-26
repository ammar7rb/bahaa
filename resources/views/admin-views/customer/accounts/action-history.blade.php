<section class="ca-panel"><h2>سجل معاملات العميل</h2><p>كل حركة على الحساب والمحفظة والباقات، الأحدث أولًا.</p>
@php $historyLabels=['withdrawal_request'=>'طلب سحب من المحفظة','historical_insurance_entry'=>'قيد تأمين تاريخي — للعرض فقط','account_registered'=>'إنشاء الحساب','debt_settled'=>'اكتمال سداد الدين','credit_allowance_event'=>'حركة حد شرائي','wallet_adjustment'=>'تعديل رصيد إداري','confirmed_payment'=>'شحن مؤكد','return_credit'=>'رصيد مرتجع','account_suspend'=>'تعليق الحساب','account_reactivate'=>'تنشيط الحساب','account_password'=>'تعيين كلمة مرور','account_close'=>'إغلاق الحساب','subscription_activation'=>'اشتراك','subscription_renew_package'=>'تجديد الباقة','subscription_upgrade'=>'ترقية','subscription_downgrade'=>'تخفيض','subscription_renew_limit'=>'تجديد الحد الشرائي','subscription_auto_on'=>'تفعيل التجديد التلقائي','subscription_auto_off'=>'تعطيل التجديد التلقائي','subscription_cancel'=>'إلغاء عند نهاية المدة','refund_credit'=>'رد قيمة مرتجع','wallet_transaction'=>'حركة محفظة','funding_request'=>'طلب شحن','debt_created'=>'إضافة دين','debt_repayment'=>'سداد دين','debt_archived'=>'أرشفة دين مسدد','historical_subscription'=>'اشتراك تاريخي','historical_payment'=>'دفعة تاريخية','order_created'=>'طلب شراء','refund_request'=>'طلب مرتجع','profile_updated'=>'تعديل بيانات الحساب','address_created'=>'إضافة عنوان','address_updated'=>'تعديل عنوان','address_deleted'=>'حذف عنوان','activation'=>'اشتراك','renew_package'=>'تجديد الباقة','upgrade'=>'ترقية','downgrade'=>'تخفيض','renew_limit'=>'تجديد الحد الشرائي','increase'=>'زيادة الحد','subscription_payment'=>'معاملة باقة']; @endphp
<div class="ca-table" role="region" tabindex="0" aria-label="سجل معاملات العميل"><table><thead><tr>@unless($customer ?? null)<th>العميل</th>@endunless<th>التاريخ</th><th>الإجراء</th><th>التفاصيل</th><th>المبلغ</th><th>المرجع</th></tr></thead><tbody>
@forelse($actions as $action)
@php
    $caStatus = $statuses[$action->status] ?? (['recorded'=>'مسجل','committed'=>'مكتمل','settled'=>'تم السداد','reconciliation'=>'تحتاج مطابقة','unpaid'=>'غير مدفوع'][$action->status] ?? ($action->status ? \App\Support\AccountRecordLabels::detail($action->status) : null));
    $caSource = ['admin'=>'الإدارة','support'=>'الدعم الفني','customer'=>'العميل','self_service'=>'العميل','system'=>'النظام','historical'=>'سجل تاريخي','confirmed_funding'=>'شحن مؤكد','wallet_balance'=>'المحفظة','original_refund'=>'المرتجعات'][$action->source] ?? null;
    $caAmount = $action->amount !== null ? (float) $action->amount : null;
    $allocationDetails = json_decode($action->details ?? '{}', true);
    $caDetail = trim((string) $action->reason);
    $caDetail = $caDetail !== '' ? \App\Support\AccountRecordLabels::detail($caDetail) : '';
@endphp
<tr>
@unless($customer ?? null)<td><bdi>{{ \App\Services\AdministrativeReferenceService::format('customer',$action->customer_id) }}</bdi></td>@endunless
<td><bdi>{{ $action->created_at ? \Carbon\Carbon::parse($action->created_at)->format('Y/m/d H:i') : '—' }}</bdi></td>
<td><strong>{{ $historyLabels[$action->operation] ?? \App\Support\AccountRecordLabels::detail($action->operation) }}</strong>@if($caStatus)<span class="ca-tag ms-1">{{ $caStatus }}</span>@endif
    @if($action->admin_id || $caSource)<small class="d-block text-muted">{{ $action->admin_id ? 'الموظف #'.$action->admin_id : $caSource }}</small>@endif</td>
<td class="ca-wrap">{{ $caDetail !== '' ? $caDetail : '—' }}
@if($action->record_type==='purchase_allowance')<small class="d-block text-muted">حركة حد شرائي (ليست أموال محفظة): المضاف {{ $action->allowance_credit }} · المستخدم {{ $action->allowance_debit }} · الحد بعدها {{ $action->allowance_balance }}</small>@endif
@if(isset($allocationDetails['gross']))<small class="d-block text-muted">الإجمالي {{ $money($allocationDetails['gross']) }} · للدين {{ $money($allocationDetails['recovered']) }} · للمحفظة {{ $money($allocationDetails['net']) }}</small>@endif</td>
<td class="{{ $caAmount !== null && $caAmount < 0 ? 'text-danger' : '' }}"><bdi>{{ $caAmount !== null ? ($caAmount > 0 && !in_array($action->record_type, ['subscription_payment', 'subscription', 'legacy_subscription'], true) ? '+' : '').number_format($caAmount, 2).' '.($action->currency_code ?: $currency) : '—' }}</bdi></td>
<td><bdi class="small">{{ $action->financial_reference ? \App\Support\AccountRecordLabels::reference((string) $action->financial_reference, $action->record_type) : ($action->support_reference ?: '#'.$action->record_id) }}</bdi></td>
</tr>
@empty<tr><td colspan="6" class="ca-empty">لا توجد معاملات مسجلة لهذا العميل.</td></tr>@endforelse</tbody></table></div>{{ $actions->links() }}</section>

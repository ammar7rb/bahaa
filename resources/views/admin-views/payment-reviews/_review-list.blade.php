        <div class="card pr2"><div class="card-body">
            <form method="get" class="row g-2 mb-3">
                @if(isset($customer))<input type="hidden" name="customer_id" value="{{ $customer->id }}"><input type="hidden" name="audience" value="customer">@endif
                @if(request()->boolean('guest_orders'))
                    <input type="hidden" name="guest_orders" value="1">
                @endif
                @unless(isset($customer))<div class="col-md-2"><select name="audience" class="form-select"><option value="">{{ translate('all_users') }}</option><option value="vendor" @selected(request('audience') === 'vendor')>{{ translate('vendor') }}</option><option value="customer" @selected(request('audience') === 'customer')>{{ translate('customer') }}</option></select></div>@endunless
                <div class="col-md-2"><select name="kind" class="form-select"><option value="">{{ translate('all_payment_types') }}</option><option value="subscription" @selected(request('kind') === 'subscription')>الاشتراك الشهري</option><option value="order" @selected(request('kind') === 'order')>{{ translate('order') }}</option>@unless(isset($customer))<option value="package" @selected(request('kind') === 'package')>{{ translate('package') }}</option>@endunless<option value="balance_deposit" @selected(request('kind') === 'balance_deposit')>{{ isset($customer)?'طلبات شحن المحفظة':'إيداع الرصيد' }}</option>@if(isset($customer))<option value="wallet_transaction" @selected(request('kind') === 'wallet_transaction')>حركات المحفظة</option>@endif</select></div>
                <div class="col-md-2"><select name="status" class="form-select"><option value="">{{ translate('all_Status') }}</option><option value="reconciliation" @selected(request('status') === 'reconciliation')>تحتاج مطابقة مالية</option><option value="pending" @selected(request('status') === 'pending')>{{ translate('pending') }}</option><option value="approved" @selected(request('status') === 'approved')>{{ translate('approved') }}</option><option value="rejected" @selected(request('status') === 'rejected')>{{ translate('rejected') }}</option></select></div>
                <div class="col-md-4"><input class="form-control" name="searchValue" value="{{ request('searchValue') }}" placeholder="{{ isset($customer)?'ابحث بمرجع المعاملة':translate('search_seller_customer_or_reference') }}"></div>
                <div class="col-md-2"><button class="btn btn-primary w-100">{{ translate('filter') }}</button></div>
            </form>
            @if(isset($errors) && $errors->has('payment'))<div class="alert alert-danger py-2" role="alert">{{ $errors->first('payment') }}</div>@endif
            <div class="table-responsive"><table class="table align-middle pr2-table">
                <thead><tr><th>صاحب الدفع</th><th>الدفعة</th><th>بيانات التحويل</th><th>المبلغ</th><th>الحالة</th><th class="text-center">الإجراءات</th></tr></thead>
                <tbody>
                @forelse ($reviews as $review)
                    @php
                        $actorName = trim(($review['actor']?->f_name ?? '').' '.($review['actor']?->l_name ?? '')) ?: '—';
                        $info = is_array($review['offline'] ?? null) ? $review['offline'] : [];
                        $senderName = $info['sender_name'] ?? $info['account_holder'] ?? null;
                        $senderNumber = $info['sender_phone'] ?? $info['transaction_id'] ?? $info['payment_reference'] ?? $info['reference'] ?? null;
                        $method = translatePaymentText($info['method_name'] ?? ($review['method'] ?? translate('offline_payment')));
                        $proofs = array_values(array_unique($review['proof_urls'] ?? []));
                        if ($review['type'] === 'customer_balance_deposit') $proofs[] = route('admin.payment-reviews.proof', ['customer_balance_deposit', $review['id']]);
                        $proofs = array_values(array_unique($proofs));
                        $rowKey = $review['type'].'-'.$review['id'];
                        $statusTone = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$review['status']] ?? 'info';
                        $money = fn ($amount) => formatOrderMoney($amount, $review['currency'] ?? null);
                        $packageActive = $review['package_active'] ?? (isset($review['customer_state']['customer']['subscription']['active']) ? (bool) $review['customer_state']['customer']['subscription']['active'] : null);
                        $journey = $review['customer_state']['customer']['onboarding_journey'] ?? null;
                        $isGuest = ($review['is_guest_account'] ?? false) || $journey === 'checkout_first';
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $actorName }}</div>
                            @if($review['actor']?->phone)<small class="text-muted"><bdi>{{ $review['actor']?->phone }}</bdi></small>@endif
                            <div class="pr2-tags">
                                <span class="pr2-tag {{ $review['audience'] === 'vendor' ? 'is-vendor' : 'is-customer' }}">{{ $review['audience'] === 'vendor' ? 'تاجر' : 'عميل' }}</span>
                                @if($packageActive === true)<span class="pr2-tag is-good">مشترك في باقة</span>@elseif($packageActive === false)<span class="pr2-tag is-warn">غير مشترك في باقة</span>@endif
                                @if($isGuest)<span class="pr2-tag is-guest">{{ ($review['customer_state']['is_urgent_order'] ?? false) ? 'حساب زائر — سجّل عند الدفع' : 'حساب زائر' }}</span>@elseif($review['customer_state']['is_urgent_order'] ?? false)<span class="pr2-tag is-guest">حساب جديد — أول طلب</span>@endif
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $review['type'] === 'customer_order' ? orderUiText('order_number', ['id' => $review['id']]) : (isset($customer) ? (['wallet_transaction'=>'حركة محفظة','balance_deposit'=>'طلب شحن','order'=>'دفعة طلب','subscription'=>'اشتراك'][$review['kind']] ?? translate($review['kind'])) : translate($review['kind'])) }}</div>
                            @if($review['type'] === 'customer_order' && ($review['breakdown']['orders'] ?? 1) > 1)
                                <small class="text-muted">{{ $review['breakdown']['orders'] }} شحنات من تجار مختلفين</small>
                            @elseif($review['type'] !== 'customer_order')
                                <small class="text-muted">{{ \Illuminate\Support\Str::limit($review['label'], 60) }}</small>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $method }}</div>
                            @if($senderName)<small class="d-block">الاسم: {{ $senderName }}</small>@endif
                            @if($senderNumber)<small class="d-block">رقم التحويل: <bdi>{{ formatOrderPaymentInfoValue($senderNumber) }}</bdi></small>@endif
                            @if(!$senderName && !$senderNumber)<small class="text-muted">—</small>@endif
                        </td>
                        <td>
                            <div class="pr2-amount"><bdi>{{ $money($review['amount']) }}</bdi></div>
                            @if(isset($review['breakdown']))
                                <small class="d-block text-muted">{{ ($review['breakdown']['orders'] ?? 1) > 1 ? 'منتجات '.$review['breakdown']['orders'].' شحنات' : 'المنتجات' }}: <bdi>{{ $money($review['breakdown']['products']) }}</bdi></small>
                                <small class="d-block text-muted">الشحن: <bdi>{{ $money($review['breakdown']['shipping']) }}</bdi></small>
                            @endif
                        </td>
                        <td><span class="badge badge-soft-{{ $statusTone }}">{{ $review['status'] === 'reconciliation' ? 'تحتاج مطابقة مالية' : translate($review['status']) }}</span></td>
                        <td>
                            <div class="pr2-actions">
                                @if($proofs)
                                    <button type="button" class="pr2-icon" data-pr2-proof='@json($proofs)' title="إثبات الدفع" aria-label="عرض إثبات الدفع"><i class="fi fi-rr-eye" aria-hidden="true"></i></button>
                                @elseif($review['type'] === 'customer_subscription')
                                    <a class="pr2-icon" href="{{ isset($customer)?route('admin.customer.accounts.index',['page'=>'subscriptions','customer_id'=>$customer->id,'tab'=>'subscriptions']):route('admin.customer.monthly-subscriptions.index', ['status'=>$review['status'] === 'pending' ? 'pending_review' : $review['status']]) }}" title="إثبات الدفع" aria-label="عرض الاشتراك وإثبات الدفع"><i class="fi fi-rr-eye" aria-hidden="true"></i></a>
                                @endif
                                @if ($review['status'] === 'pending' && empty($review['read_only']))
                                    <form method="post" action="{{ route('admin.payment-reviews.approve', [$review['type'], $review['id']]) }}" class="js-confirm-review" data-confirm="{{ 'اعتماد دفعة '.$actorName.' بمبلغ '.$money($review['amount']).'؟ تأكد أنك راجعت الإيصال وأن التحويل وصل فعلًا.' }}">@csrf<button class="pr2-icon is-approve" title="قبول" aria-label="قبول الدفعة"><i class="fi fi-rr-check" aria-hidden="true"></i></button></form>
                                    <button type="button" class="pr2-icon is-reject" data-pr2-reject="{{ route('admin.payment-reviews.reject', [$review['type'], $review['id']]) }}" data-pr2-name="{{ $actorName }}" title="رفض" aria-label="رفض الدفعة"><i class="fi fi-rr-cross" aria-hidden="true"></i></button>
                                @endif
                            </div>
                            @if($review['customer_state']['can_request_package'] ?? false)
                                @if($review['customer_state']['package_request_sent'] ?? false)
                                    <small class="d-block mt-2 text-center text-success">تم إرسال طلب اختيار الباقة</small>
                                @else
                                    <form method="post" action="{{ route('admin.payment-reviews.request-package', $review['id']) }}" class="mt-2 text-center">@csrf<button class="btn btn-sm btn-link p-0">إبلاغ العميل باختيار باقة</button></form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">{{ translate('no_offline_payment_review_found') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="d-flex justify-content-end mt-3">{{ $reviews->links() }}</div>
        </div></div>

        <dialog class="pr2-dialog" id="pr2-proof-dialog" aria-labelledby="pr2-proof-title">
            <div class="pr2-dialog-head"><h3 id="pr2-proof-title">إثبات الدفع</h3><button type="button" class="pr2-icon" data-pr2-close aria-label="إغلاق"><i class="fi fi-rr-cross-small" aria-hidden="true"></i></button></div>
            <div class="pr2-proofs" data-pr2-proofs></div>
        </dialog>
        <dialog class="pr2-dialog" id="pr2-reject-dialog" aria-labelledby="pr2-reject-title">
            <form method="post" data-pr2-reject-form>
                @csrf
                <div class="pr2-dialog-head"><h3 id="pr2-reject-title">رفض الدفعة</h3><button type="button" class="pr2-icon" data-pr2-close aria-label="إغلاق"><i class="fi fi-rr-cross-small" aria-hidden="true"></i></button></div>
                <label for="pr2-reject-note" class="form-label">سبب الرفض <span data-pr2-reject-name></span></label>
                <textarea class="form-control mb-3" id="pr2-reject-note" name="review_note" required maxlength="1000" rows="3"></textarea>
                <div class="d-flex gap-2 justify-content-end"><button type="button" class="btn btn-outline-secondary" data-pr2-close>رجوع</button><button type="submit" class="btn btn-danger">رفض الدفعة</button></div>
            </form>
        </dialog>

@once
@push('css_or_js')
<style>
.pr2-table thead th{font-size:12px;font-weight:700;color:var(--bs-secondary-color,#5b6b80);white-space:nowrap}
.pr2-table td{vertical-align:top;font-size:13px;min-width:120px}
.pr2-tags{display:flex;flex-wrap:wrap;gap:4px;margin-top:6px}
.pr2-tag{display:inline-block;padding:2px 8px;border-radius:50px;font-size:11px;font-weight:700;line-height:1.6;background:#eef2f8;color:#334155}
.pr2-tag.is-customer{background:#e6efff;color:#1d4ed8}.pr2-tag.is-vendor{background:#f1e8ff;color:#6d28d9}
.pr2-tag.is-good{background:#e4f6ec;color:#16653c}.pr2-tag.is-warn{background:#fdecea;color:#b42318}.pr2-tag.is-guest{background:#fff3d6;color:#8a5a00}
.pr2-amount{font-size:15px;font-weight:800;font-variant-numeric:tabular-nums}
.pr2-actions{display:flex;gap:6px;justify-content:center;align-items:center}
.pr2-actions form{margin:0}
.pr2-icon{display:inline-grid;place-items:center;width:36px;height:36px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:10px;background:var(--bs-body-bg,#fff);color:inherit;cursor:pointer;transition:background-color .15s,border-color .15s,color .15s}
.pr2-icon:hover{border-color:#2563eb;color:#2563eb}
.pr2-icon.is-approve:hover{border-color:#16a34a;color:#16a34a;background:rgba(22,163,74,.08)}
.pr2-icon.is-reject:hover{border-color:#dc2626;color:#dc2626;background:rgba(220,38,38,.08)}
.pr2-icon:focus-visible{outline:3px solid rgba(37,99,235,.45);outline-offset:2px}
.pr2-dialog{width:min(560px,calc(100vw - 24px));padding:18px;border:1px solid var(--bs-border-color,#d9e2ee);border-radius:16px;background:var(--bs-body-bg,#fff);color:inherit}
.pr2-dialog::backdrop{background:rgba(15,23,42,.5)}
.pr2-dialog-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}
.pr2-dialog-head h3{font-size:16px;margin:0}
.pr2-proofs{display:grid;gap:10px;max-height:70vh;overflow:auto}
.pr2-proofs img{width:100%;height:auto;border-radius:10px;border:1px solid var(--bs-border-color,#d9e2ee)}
</style>
@endpush
@push('script')
<script>
    (function () {
        var proofDialog = document.getElementById('pr2-proof-dialog');
        var rejectDialog = document.getElementById('pr2-reject-dialog');
        document.addEventListener('click', function (event) {
            var proof = event.target.closest('[data-pr2-proof]');
            var reject = event.target.closest('[data-pr2-reject]');
            var close = event.target.closest('[data-pr2-close]');
            if (close) { close.closest('dialog').close(); return; }
            if (proof && proofDialog) {
                var box = proofDialog.querySelector('[data-pr2-proofs]');
                box.innerHTML = '';
                JSON.parse(proof.dataset.pr2Proof || '[]').forEach(function (url) {
                    var link = document.createElement('a');
                    link.href = url; link.target = '_blank'; link.rel = 'noopener';
                    var img = document.createElement('img');
                    img.src = url; img.alt = 'إثبات الدفع'; img.loading = 'lazy';
                    img.onerror = function () { link.textContent = 'فتح الملف'; };
                    link.appendChild(img); box.appendChild(link);
                });
                proofDialog.showModal();
            }
            if (reject && rejectDialog) {
                var form = rejectDialog.querySelector('[data-pr2-reject-form]');
                form.action = reject.dataset.pr2Reject;
                rejectDialog.querySelector('[data-pr2-reject-name]').textContent = reject.dataset.pr2Name ? '(' + reject.dataset.pr2Name + ')' : '';
                form.querySelector('textarea').value = '';
                rejectDialog.showModal();
                form.querySelector('textarea').focus();
            }
        });
        document.addEventListener('submit', function (event) {
            var form = event.target.closest('form.js-confirm-review');
            if (!form || form.dataset.confirmed === '1') return;
            event.preventDefault();
            var proceed = function () { form.dataset.confirmed = '1'; form.querySelector('button').disabled = true; form.submit(); };
            if (window.Swal && typeof window.Swal.fire === 'function') {
                window.Swal.fire({ title: 'تأكيد القبول', text: form.dataset.confirm, icon: 'question', showCancelButton: true,
                    confirmButtonText: 'قبول', cancelButtonText: 'رجوع', reverseButtons: true })
                    .then(function (r) { if (r.isConfirmed || r.value) proceed(); });
            } else if (window.confirm(form.dataset.confirm)) {
                proceed();
            }
        }, true);
    })();
</script>
@endpush
@endonce

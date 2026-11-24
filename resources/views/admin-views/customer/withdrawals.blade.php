@extends('layouts.admin.app')
@section('title', 'سحب الأموال ومدد الصرف')
@section('content')
@include('admin-views.partials._sigma-pages-style')
@php
    $statusNames = ['pending' => 'مستني اعتمادك', 'approved' => 'معتمد ومستني الصرف', 'completed' => 'اتصرف', 'rejected' => 'مرفوض ورجع للمحفظة'];
    $statusTone = ['pending' => 'is-warn', 'approved' => 'is-info', 'completed' => 'is-ok', 'rejected' => 'is-bad'];
    $refundStates = ['scheduled' => ['مستني ميعاده', 'is-warn'], 'wallet_approved' => ['مستني ميعاده', 'is-warn'], 'customer_requested' => ['العميل طلب الإلغاء — محتاج قرارك', 'is-info'], 'completed' => ['اتضاف للمحفظة', 'is-ok'], 'rejected' => ['مرفوض', 'is-bad']];
    $refundSources = [\App\Services\AdminCheckoutCancellationService::REASON => 'الإدارة لغت الطلب', 'customer_canceled_waiting_for_package' => 'العميل لغى وهو مستني باقة'];
    $methodStates = ['pending' => ['مستنية اعتمادك', 'is-warn'], 'approved' => ['معتمدة', 'is-ok'], 'rejected' => ['مرفوضة', 'is-bad']];
    $canEdit = \App\Utils\Helpers::module_permission_check('business_settings');
    $canRefund = \App\Services\CustomerAccountAccess::allows('refunds_manage');
    $tabs = [
        'requests' => ['طلبات السحب', 'fi-rr-hand-holding-usd', (int) ($counts['pending']->total ?? 0)],
        'refunds' => ['فلوس الطلبات الملغية', 'fi-rr-undo', $pendingRefunds],
        'methods' => ['طرق استلام العملاء', 'fi-rr-credit-card', $pendingMethods],
        'deposit' => ['إيداع يدوي', 'fi-rr-wallet', 0],
        'settings' => ['الرسوم والمدد', 'fi-rr-settings-sliders', 0],
    ];
    $money = fn ($v) => webCurrencyConverter((float) $v);
@endphp
<main class="content container-fluid sp-page" id="withdrawals-page" dir="rtl">
    <div class="sp-head">
        <div>
            <h1 class="d-flex align-items-center gap-2">سحب الأموال ومدد الصرف
                <span class="sp-help">
                    <button type="button" class="sp-help-btn" aria-label="الفلوس بتمشي إزاي" aria-describedby="withdrawal-help">?</button>
                    <span class="sp-help-panel" role="tooltip" id="withdrawal-help">
                        <strong class="d-block mb-2">الفلوس بتمشي إزاي</strong>
                        <ul class="sp-explain">
                            <li><i class="fi fi-rr-cross-circle" aria-hidden="true"></i><span><strong>إلغاء طلب:</strong> من صفحة مراجعة الطلب بتلغيه وتحدد المصاريف الإدارية والمدة. العميل بيوصله إشعار بالمبلغ والميعاد.</span></li>
                            <li><i class="fi fi-rr-calendar-clock" aria-hidden="true"></i><span><strong>لما الميعاد ييجي:</strong> المبلغ بيتضاف لمحفظة مشتريات العميل لوحده. تقدر تضيفه بدري، أو تعمل إيداع يدوي بداله.</span></li>
                            <li><i class="fi fi-rr-credit-card" aria-hidden="true"></i><span><strong>طريقة الاستلام:</strong> العميل بيضيف رقم محفظة أو InstaPay أو حساب بنكي، وانت بتعتمدها قبل ما يقدر يسحب عليها.</span></li>
                            <li><i class="fi fi-rr-hand-holding-usd" aria-hidden="true"></i><span><strong>طلب السحب:</strong> المبلغ بيتحجز من محفظته وبتتخصم رسوم السحب. لما تعتمده بيتحول له الصافي خلال {{ $withdrawalDays }} يوم، وبتسجّل رقم التحويل.</span></li>
                            <li><i class="fi fi-rr-undo" aria-hidden="true"></i><span><strong>لو رفضت السحب:</strong> المبلغ كله بيرجع لمحفظته من غير رسوم.</span></li>
                        </ul>
                    </span>
                </span>
            </h1>
            <p>فلوس الطلبات الملغية، طرق استلام العملاء، طلبات السحب، والإيداع اليدوي للعملاء والتجار — كله من هنا.</p>
        </div>
        <div class="sp-facts">
            <span class="sp-fact is-warn"><strong>{{ (int) ($counts['pending']->total ?? 0) }}</strong> سحب مستني</span>
            <span class="sp-fact is-ok"><strong>{{ $dueCount }}</strong> جه ميعاد صرفه</span>
            <span class="sp-fact"><strong>{{ $pendingMethods }}</strong> طريقة استلام مستنية</span>
        </div>
    </div>

    @if(session('success'))<div role="status" class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div role="alert" class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <nav class="sp-tabs wd-tabs" aria-label="أقسام الصفحة">
        @foreach($tabs as $key => [$label, $icon, $badge])
            <a href="{{ route('admin.customer-withdrawals.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'is-active' : '' }}" @if($tab === $key) aria-current="page" @endif>
                <i class="fi {{ $icon }}" aria-hidden="true"></i> {{ $label }}@if($badge)<span class="wd-count">{{ $badge }}</span>@endif
            </a>
        @endforeach
    </nav>

    {{-- ================= Withdrawal requests ================= --}}
    @if($tab === 'requests')
    <section class="sp-surface">
        <header>
            <div><h2>طلبات سحب العملاء</h2><p>بعد ما تعتمد الطلب، حوّل الصافي على طريقة الاستلام اللي العميل اختارها في ميعادها واكتب رقم التحويل.</p></div>
            <nav class="sp-seg" aria-label="فلترة الطلبات">
                <a href="{{ route('admin.customer-withdrawals.index') }}" class="text-decoration-none"><span @if(!$status) style="background:var(--sp-surface);color:var(--sp-express)" aria-current="page" @endif>الكل</span></a>
                @foreach($statusNames as $key => $name)
                    <a href="{{ route('admin.customer-withdrawals.index', ['status' => $key]) }}" class="text-decoration-none"><span @if($status === $key) style="background:var(--sp-surface);color:var(--sp-express)" aria-current="page" @endif>{{ $name }} ({{ (int) ($counts[$key]->total ?? 0) }})</span></a>
                @endforeach
            </nav>
        </header>
        <div class="sp-table-wrap">
            <table class="sp-table">
                <thead><tr><th>الطلب والعميل</th><th>المبلغ</th><th>هيتحول على</th><th>الحالة</th><th>المطلوب منك</th></tr></thead>
                <tbody>
                @forelse($withdrawals as $row)
                    @php
                        $payout = json_decode((string) ($row->payout_details ?? ''), true) ?: null;
                        $isDue = $row->status === 'approved' && $row->due_at && now()->gte(\Illuminate\Support\Carbon::parse($row->due_at));
                    @endphp
                    <tr>
                        <td style="min-width:180px">
                            <div class="sp-cell-title">#{{ $row->id }} · {{ trim($row->f_name.' '.$row->l_name) ?: 'عميل' }}</div>
                            <div class="sp-cell-sub"><bdi>{{ $row->phone }}</bdi> · {{ \App\Services\AdministrativeReferenceService::format('customer', $row->customer_id) }}</div>
                            <div class="sp-cell-sub">{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('Y-m-d H:i') }}</div>
                        </td>
                        <td style="min-width:160px">
                            <div class="sp-num">{{ $money($row->net_amount) }} <small class="text-muted fw-normal">صافي</small></div>
                            <div class="sp-cell-sub">طلب {{ $money($row->amount) }} − رسوم سحب {{ (float) $row->fee_percent }}% ({{ $money($row->fee_amount) }})</div>
                        </td>
                        <td style="min-width:180px">
                            @if($payout)
                                <div class="sp-cell-title">{{ $payout['label'] ?? '' }}</div>
                                <div class="sp-cell-sub"><bdi>{{ $payout['phone'] ?? $payout['address'] ?? trim(($payout['bank_name'] ?? '').' '.($payout['account_number'] ?? '')) }}</bdi></div>
                                @if(!empty($payout['iban']))<div class="sp-cell-sub"><bdi>{{ $payout['iban'] }}</bdi></div>@endif
                                <div class="sp-cell-sub">{{ $payout['holder_name'] ?? '' }}</div>
                            @else
                                <span class="sp-cell-sub">طلب قديم — اتفق مع العميل على طريقة الاستلام</span>
                            @endif
                        </td>
                        <td style="min-width:150px">
                            <span class="sp-badge {{ $statusTone[$row->status] ?? '' }}">{{ $statusNames[$row->status] ?? $row->status }}</span>
                            @if($row->due_at && $row->status === 'approved')<div class="sp-cell-sub mt-1">يتحول يوم {{ \Illuminate\Support\Carbon::parse($row->due_at)->format('Y-m-d') }}</div>@endif
                            @if($row->reference)<div class="sp-cell-sub mt-1">رقم التحويل <bdi>{{ $row->reference }}</bdi></div>@endif
                            @if($row->admin_note)<div class="sp-cell-sub mt-1">{{ $row->admin_note }}</div>@endif
                        </td>
                        <td style="min-width:280px">
                            @if(in_array($row->status, ['pending', 'approved'], true))
                                <form method="post" action="{{ route('admin.customer-withdrawals.review', $row->id) }}" class="d-grid gap-2">
                                    @csrf
                                    @if($row->status === 'approved')
                                        <input class="form-control form-control-sm" name="reference" maxlength="191" placeholder="رقم التحويل بعد ما تحوّل" aria-label="رقم التحويل للطلب {{ $row->id }}">
                                    @endif
                                    <input class="form-control form-control-sm" name="note" maxlength="1000" placeholder="ملاحظة (مطلوبة لو هترفض)" aria-label="ملاحظة للطلب {{ $row->id }}">
                                    <div class="d-flex flex-wrap gap-2">
                                        @if($row->status === 'pending')
                                            <button class="btn btn-sm btn-success" name="decision" value="approve">اعتماد</button>
                                        @else
                                            <button class="btn btn-sm btn-primary" name="decision" value="complete" @disabled(!$isDue) title="{{ $isDue ? '' : 'لسه ميعاد التحويل ماجاش' }}">اتحوّل</button>
                                        @endif
                                        <button class="btn btn-sm btn-outline-danger" name="decision" value="reject">رفض ورجوع المبلغ</button>
                                    </div>
                                </form>
                            @else
                                <span class="sp-cell-sub">مفيش حاجة مطلوبة.</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="sp-empty"><i class="fi fi-rr-wallet" aria-hidden="true"></i>مفيش طلبات سحب {{ $status ? 'بالحالة دي' : 'لسه' }}.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($withdrawals->hasPages())<div class="sp-body">{{ $withdrawals->links() }}</div>@endif
    </section>
    @endif

    {{-- ================= Refunds of canceled orders ================= --}}
    @if($tab === 'refunds')
    <section class="sp-surface">
        <header><div><h2>فلوس الطلبات الملغية</h2><p>كل مبلغ هنا بيتضاف لمحفظة مشتريات العميل لوحده يوم ميعاده. تقدر تضيفه دلوقتي، أو تعمل إيداع يدوي بداله؛ ساعتها الإضافة التلقائية بتتلغي عشان الفلوس ماتتضافش مرتين.</p></div></header>
        <div class="sp-table-wrap">
            <table class="sp-table">
                <thead><tr><th>الطلب والعميل</th><th>المبلغ</th><th>الحالة والميعاد</th><th>المطلوب منك</th></tr></thead>
                <tbody>
                @forelse($refunds as $refund)
                    @php
                        $state = $refundStates[$refund->status] ?? [$refund->status, ''];
                        $customer = $refund->order?->customer;
                        $isAdminCancel = $refund->reason === \App\Services\AdminCheckoutCancellationService::REASON;
                    @endphp
                    <tr id="refund-{{ $refund->id }}" style="scroll-margin-top:100px">
                        <td style="min-width:190px">
                            <div class="sp-cell-title"><a href="{{ route('admin.orders.details', ['id' => $refund->order_id]) }}">طلب #{{ $refund->order_id }}</a> · {{ trim(($customer->f_name ?? '').' '.($customer->l_name ?? '')) ?: 'عميل' }}</div>
                            <div class="sp-cell-sub"><bdi>{{ $customer->phone ?? '' }}</bdi> · {{ $refundSources[$refund->reason] ?? 'مراجعة الإدارة' }}</div>
                        </td>
                        <td style="min-width:170px">
                            <div class="sp-num">{{ $money($refund->amount) }}</div>
                            @if(($refund->fee_amount ?? 0) > 0)<div class="sp-cell-sub">من {{ $money($refund->gross_amount) }} − مصاريف إدارية {{ $money($refund->fee_amount) }}</div>@endif
                        </td>
                        <td style="min-width:170px">
                            <span class="sp-badge {{ $state[1] }}">{{ $state[0] }}</span>
                            <div class="sp-cell-sub mt-1">
                                @if($refund->status === 'completed') اتضاف يوم {{ $refund->completed_at?->format('Y-m-d') }}{{ $refund->refund_method === 'manual_deposit' ? ' (يدوي)' : '' }}
                                @elseif(in_array($refund->status, ['scheduled', 'wallet_approved'], true)) يتضاف تلقائيًا يوم {{ $refund->due_at?->format('Y-m-d') }}
                                @endif
                            </div>
                            @if($refund->admin_note)<div class="sp-cell-sub">{{ $refund->admin_note }}</div>@endif
                        </td>
                        <td style="min-width:280px">
                            @if($refund->status === 'scheduled' && $canRefund)
                                <div class="d-flex flex-wrap gap-2">
                                    <form method="post" action="{{ route('admin.customer-withdrawals.refunds.release', $refund->id) }}">@csrf<button class="btn btn-sm btn-primary">أضفه دلوقتي</button></form>
                                </div>
                                <details class="mt-2" @if(request()->fullUrlIs('*#refund-'.$refund->id)) open @endif>
                                    <summary class="sp-cell-sub" style="cursor:pointer">إيداع يدوي بدل التلقائي</summary>
                                    <form method="post" action="{{ route('admin.customer-withdrawals.refunds.manual', $refund->id) }}" class="d-grid gap-2 mt-2">
                                        @csrf
                                        <span class="sp-unit"><input class="form-control form-control-sm" type="number" name="amount" min="0.01" step="0.01" value="{{ round((float) usdToDefaultCurrency($refund->amount), 2) }}" required aria-label="المبلغ اللي هيتضاف"><span aria-hidden="true">ج.م</span></span>
                                        <input class="form-control form-control-sm" name="note" maxlength="1000" placeholder="ملاحظة (اختياري)" aria-label="ملاحظة">
                                        <label class="sp-chip"><input type="checkbox" name="verified" value="1" required>اتأكدت من المبلغ والعميل</label>
                                        <button class="btn btn-sm btn-outline-primary">إيداع في محفظة العميل</button>
                                    </form>
                                </details>
                            @elseif($refund->status === 'customer_requested')
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.orders.package-refunds.index') }}">اعتماد أو رفض الإلغاء</a>
                            @elseif($refund->status === 'wallet_approved')
                                <span class="sp-cell-sub">هيتضاف تلقائيًا في ميعاده.</span>
                            @else
                                <span class="sp-cell-sub">مفيش حاجة مطلوبة.</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="sp-empty"><i class="fi fi-rr-undo" aria-hidden="true"></i>مفيش فلوس طلبات ملغية مستنية. لما تلغي طلب من صفحة مراجعته هيظهر هنا.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($refunds->hasPages())<div class="sp-body">{{ $refunds->links() }}</div>@endif
    </section>
    @endif

    {{-- ================= Customer payout methods ================= --}}
    @if($tab === 'methods')
    <section class="sp-surface">
        <header><div><h2>طرق استلام العملاء</h2><p>اتأكد إن البيانات صحيحة وإنها باسم صاحب الحساب قبل ما تعتمد. العميل مش هيقدر يطلب سحب غير على طريقة معتمدة.</p></div></header>
        @if($payoutMethods === null)
            <div class="sp-body"><p class="sp-hint">الميزة دي هتشتغل بعد تحديث قاعدة البيانات في النشر الجاي.</p></div>
        @else
        <div class="sp-table-wrap">
            <table class="sp-table">
                <thead><tr><th>العميل</th><th>الطريقة</th><th>الحالة</th><th>المطلوب منك</th></tr></thead>
                <tbody>
                @forelse($payoutMethods as $method)
                    @php $mState = $methodStates[$method->status] ?? [$method->status, '']; $d = $method->details ?? []; @endphp
                    <tr>
                        <td style="min-width:170px"><div class="sp-cell-title">{{ trim(($method->customer->f_name ?? '').' '.($method->customer->l_name ?? '')) ?: 'عميل' }}</div><div class="sp-cell-sub"><bdi>{{ $method->customer->phone ?? '' }}</bdi> · {{ \App\Services\AdministrativeReferenceService::format('customer', $method->customer_id) }}</div></td>
                        <td style="min-width:200px">
                            <div class="sp-cell-title">{{ $method->label() }}</div>
                            <div class="sp-cell-sub">باسم: {{ $d['holder_name'] ?? '—' }}</div>
                            @if(!empty($d['phone']))<div class="sp-cell-sub">رقم: <bdi>{{ $d['phone'] }}</bdi></div>@endif
                            @if(!empty($d['address']))<div class="sp-cell-sub">عنوان: <bdi>{{ $d['address'] }}</bdi></div>@endif
                            @if(!empty($d['bank_name']))<div class="sp-cell-sub">{{ $d['bank_name'] }} · <bdi>{{ $d['account_number'] ?? '' }}</bdi></div>@endif
                            @if(!empty($d['iban']))<div class="sp-cell-sub"><bdi>{{ $d['iban'] }}</bdi></div>@endif
                        </td>
                        <td><span class="sp-badge {{ $mState[1] }}">{{ $mState[0] }}</span>@if($method->review_note)<div class="sp-cell-sub mt-1">{{ $method->review_note }}</div>@endif<div class="sp-cell-sub mt-1">{{ $method->created_at?->format('Y-m-d') }}</div></td>
                        <td style="min-width:240px">
                            @if($method->status === 'pending')
                                <form method="post" action="{{ route('admin.customer-withdrawals.methods.review', $method->id) }}" class="d-grid gap-2">
                                    @csrf
                                    <input class="form-control form-control-sm" name="note" maxlength="1000" placeholder="سبب الرفض (لو هترفض)" aria-label="سبب الرفض">
                                    <div class="d-flex gap-2">
                                        <button class="btn btn-sm btn-success" name="decision" value="approve">اعتماد</button>
                                        <button class="btn btn-sm btn-outline-danger" name="decision" value="reject">رفض</button>
                                    </div>
                                </form>
                            @else
                                <span class="sp-cell-sub">مفيش حاجة مطلوبة.</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="sp-empty"><i class="fi fi-rr-credit-card" aria-hidden="true"></i>لسه مفيش عميل ضاف طريقة استلام.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($payoutMethods->hasPages())<div class="sp-body">{{ $payoutMethods->links() }}</div>@endif
        @endif
    </section>
    @endif

    {{-- ================= Manual deposit (customer or vendor) ================= --}}
    @if($tab === 'deposit')
    <section class="sp-surface">
        <header><div><h2>إيداع يدوي</h2><p>ضيف فلوس لمحفظة عميل أو تاجر بنفسك. كل إيداع بيتسجل باسمك في سجل الحساب، وصاحب الحساب بيوصله إشعار.</p></div></header>
        <form method="get" action="{{ route('admin.customer-withdrawals.index') }}" class="sp-body">
            <input type="hidden" name="tab" value="deposit">
            <div class="d-flex flex-wrap align-items-end gap-3">
                <div class="sp-field">الحساب
                    <div class="sp-seg" role="radiogroup" aria-label="نوع الحساب">
                        <label><input type="radio" name="deposit_type" value="customer" @checked($depositType === 'customer')><span>عميل</span></label>
                        <label><input type="radio" name="deposit_type" value="vendor" @checked($depositType === 'vendor')><span>تاجر</span></label>
                    </div>
                </div>
                <label class="sp-field flex-grow-1" style="min-width:240px">رقم الموبايل أو الإيميل أو رقم الحساب
                    <input class="form-control" type="search" name="deposit_q" value="{{ $depositTerm }}" maxlength="191" required>
                </label>
                <button class="btn btn-primary" style="min-height:42px"><i class="fi fi-rr-search" aria-hidden="true"></i> بحث</button>
            </div>
        </form>
        @if($depositTerm !== '')
            <div class="sp-body">
                @forelse($depositResults as $account)
                    @php
                        $name = trim(($account->f_name ?? '').' '.($account->l_name ?? '')) ?: ($depositType === 'vendor' ? 'تاجر' : 'عميل');
                        $ref = $depositType === 'vendor' ? \App\Services\AdministrativeReferenceService::format('vendor', $account->id) : $account->administrative_reference;
                    @endphp
                    <details class="sp-surface sp-disclose mb-2" @if($depositResults->count() === 1) open @endif>
                        <summary><span>{{ $name }}@if($depositType === 'vendor' && $account->shop) · {{ $account->shop->name }}@endif<small><bdi>{{ $account->phone ?: '—' }}</bdi> · {{ $account->email ?: 'بدون إيميل' }} · <bdi>{{ $ref }}</bdi></small></span></summary>
                        @if($depositType === 'customer')
                            @if(\App\Services\CustomerAccountAccess::allows('wallet_adjust'))
                            <form method="post" action="{{ route('admin.customer.accounts.credit') }}" class="sp-body">
                                @csrf
                                <input type="hidden" name="customer_id" value="{{ $account->id }}"><input type="hidden" name="confirmation" value="{{ $ref }}"><input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                <div class="sp-fields">
                                    <label class="sp-field">المبلغ<span class="sp-unit"><input class="form-control" type="number" name="amount" min="0.01" step="0.01" required><span aria-hidden="true">ج.م</span></span></label>
                                    <label class="sp-field">نوع الإيداع
                                        <select class="form-select" name="credit_kind" data-credit-kind>
                                            <option value="confirmed_payment">فلوس العميل حوّلها للإدارة</option>
                                            <option value="return_credit">رد مبلغ أو تعويض</option>
                                            <option value="adjustment">تسوية</option>
                                        </select>
                                    </label>
                                    <label class="sp-field" data-approval>رقم التحويل أو المرجع<input class="form-control" name="approval_reference" maxlength="191"></label>
                                </div>
                                <label class="sp-field mt-3">السبب <small>بيتسجل في سجل الحساب</small><input class="form-control" name="reason" maxlength="2000" required></label>
                                <p class="sp-hint mt-2">«فلوس حوّلها للإدارة» بتسدد أي مديونية على العميل الأول، والباقي يدخل المحفظة.</p>
                                <div class="sp-actions">
                                    <label class="sp-chip"><input type="checkbox" name="verified_approval" value="1" required>اتأكدت من الحساب والمبلغ</label>
                                    <button class="btn btn-primary">إيداع في محفظة {{ $name }}</button>
                                </div>
                            </form>
                            @else
                            <p class="sp-body sp-hint m-0">مش معاك صلاحية تعديل محافظ العملاء.</p>
                            @endif
                        @else
                            @if((int) auth('admin')->user()->admin_role_id === 1 || \App\Utils\Helpers::module_permission_check('vendor_financial_manage'))
                            <form method="post" action="{{ route('admin.vendors.accounts.fund') }}" class="sp-body">
                                @csrf
                                <input type="hidden" name="seller_id" value="{{ $account->id }}"><input type="hidden" name="confirmation" value="{{ $ref }}"><input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                <div class="sp-fields">
                                    <label class="sp-field">المبلغ<span class="sp-unit"><input class="form-control" type="number" name="amount" min="0.01" step="0.01" required><span aria-hidden="true">ج.م</span></span></label>
                                    <label class="sp-field">رقم التحويل أو المرجع<input class="form-control" name="payment_reference" maxlength="191" required></label>
                                    <label class="sp-field">المديونيات
                                        <select class="form-select" name="debt_mode"><option value="all">اخصم كل مديونيات التاجر الأول</option><option value="none">ماتخصمش مديونيات</option></select>
                                    </label>
                                </div>
                                <label class="sp-field mt-3">السبب <small>بيتسجل في سجل الحساب</small><input class="form-control" name="reason" maxlength="1000" required></label>
                                <p class="sp-hint mt-2">الإيداع بيدخل «رصيد المدفوعات» بتاع التاجر (اللي بيدفع منه الباقات والإعلانات).</p>
                                <div class="sp-actions">
                                    <label class="sp-chip"><input type="checkbox" name="verified" value="1" required>اتأكدت من الحساب والمبلغ</label>
                                    <button class="btn btn-primary">إيداع لـ {{ $name }}</button>
                                </div>
                            </form>
                            @else
                            <p class="sp-body sp-hint m-0">مش معاك صلاحية إدارة ماليات التجار.</p>
                            @endif
                        @endif
                    </details>
                @empty
                    <div class="sp-empty"><i class="fi fi-rr-user-slash" aria-hidden="true"></i>مفيش {{ $depositType === 'vendor' ? 'تاجر' : 'عميل' }} بالبيانات دي.</div>
                @endforelse
            </div>
        @endif
    </section>
    @endif

    {{-- ================= Fees and periods ================= --}}
    @if($tab === 'settings')
        @if($canEdit)
        <form class="sp-surface" method="post" action="{{ route('admin.customer-withdrawals.settings') }}" data-withdrawal-settings>
            @csrf
            <header><div><h2>الرسوم والمدد</h2><p>العميل والتاجر بيشوفوا المدد دي وهما بيطلبوا السحب.</p></div></header>
            <div class="sp-body">
                <h3 class="h6 fw-bold mb-3">العملاء</h3>
                <div class="sp-fields">
                    <label class="sp-field" for="refund-days">فلوس الطلب الملغي توصل المحفظة بعد
                        <span class="sp-unit"><input class="form-control" id="refund-days" name="refund_days" type="number" min="0" max="60" value="{{ old('refund_days', $refundDays) }}" required><span aria-hidden="true">يوم</span></span>
                        <small>المدة اللي بتظهر جاهزة لما تلغي طلب، وتقدر تغيّرها مع كل إلغاء. من 0 لـ 60.</small>
                    </label>
                    <label class="sp-field" for="withdrawal-percent">رسوم السحب
                        <span class="sp-unit"><input class="form-control" id="withdrawal-percent" name="fee_percent" type="number" min="0" max="100" step="0.01" value="{{ old('fee_percent', $feePercent) }}" required data-fee><span aria-hidden="true">%</span></span>
                        <small data-fee-example></small>
                    </label>
                    <label class="sp-field" for="withdrawal-days">تحويل السحب بعد الاعتماد بـ
                        <span class="sp-unit"><input class="form-control" id="withdrawal-days" name="days" type="number" min="1" max="30" value="{{ old('days', $withdrawalDays) }}" required><span aria-hidden="true">يوم</span></span>
                        <small>من 1 لـ 30 يوم.</small>
                    </label>
                </div>
                <p class="sp-hint mt-3">المصاريف الإدارية للطلب الملغي غير رسوم السحب: بتحددها انت مع كل إلغاء من صفحة مراجعة الطلب.</p>
            </div>
            <div class="sp-body">
                <h3 class="h6 fw-bold mb-3">التجار</h3>
                <div class="sp-fields">
                    <label class="sp-field" for="seller-sales-days">صرف فلوس المبيعات
                        <span class="sp-unit"><input class="form-control" id="seller-sales-days" name="seller_sales_days" type="number" min="1" max="30" value="{{ old('seller_sales_days', $sellerSalesDays) }}" required><span aria-hidden="true">يوم</span></span>
                        <small>بعد ما تعتمد طلب سحب أرباح التاجر. من 1 لـ 30 يوم.</small>
                    </label>
                    <label class="sp-field" for="seller-operating-days">استرداد رصيد المدفوعات
                        <span class="sp-unit"><input class="form-control" id="seller-operating-days" name="seller_operating_days" type="number" min="15" max="30" value="{{ old('seller_operating_days', $sellerOperatingDays) }}" required><span aria-hidden="true">يوم</span></span>
                        <small>الرصيد اللي التاجر شحنه للباقات والإعلانات، لو طلب يسترده. من 15 لـ 30 يوم.</small>
                    </label>
                </div>
                <p class="sp-hint mt-3">طلبات التجار بتتراجع من <a href="{{ route('admin.seller-payouts.index') }}">صرف أموال التجار</a>، ومدة تسوية المبيعات من <a href="{{ route('admin.business-settings.vendor-settings.settlement') }}">مدد التسوية</a>.</p>
                <div class="sp-actions"><button class="btn btn-primary" type="submit">حفظ الرسوم والمدد</button></div>
            </div>
        </form>
        @else
            <div class="sp-surface"><div class="sp-body"><p class="sp-hint">رسوم السحب {{ $feePercent }}%، والتحويل بعد {{ $withdrawalDays }} يوم من الاعتماد، وفلوس الطلبات الملغية بعد {{ $refundDays }} يوم.</p></div></div>
        @endif
    @endif

    <style>
        #withdrawals-page .wd-tabs { flex-wrap: wrap; }
        #withdrawals-page .wd-count { display: inline-flex; min-width: 20px; height: 20px; padding: 0 6px; margin-inline-start: 4px; border-radius: 999px; align-items: center; justify-content: center; font-size: 11px; font-weight: 800; background: var(--sp-warn-soft); color: var(--sp-warn); }
        #withdrawals-page .wd-tabs a.is-active .wd-count { background: rgba(255, 255, 255, .25); color: #fff; }
    </style>
</main>
@endsection
@push('script')
<script>
(function () {
    var page = document.getElementById('withdrawals-page');
    if (!page) return;
    var form = page.querySelector('[data-withdrawal-settings]');
    if (form) {
        var fee = form.querySelector('[data-fee]'), example = form.querySelector('[data-fee-example]');
        var render = function () {
            var p = Math.min(100, Math.max(0, parseFloat(fee.value) || 0));
            example.textContent = 'مثال: لو العميل سحب 1000 ج.م، هيوصله ' + (1000 - 1000 * p / 100).toLocaleString('ar-EG', {maximumFractionDigits: 2}) + ' ج.م.';
        };
        fee.addEventListener('input', render); render();
    }
    // The reference is required except for an adjustment.
    page.querySelectorAll('[data-credit-kind]').forEach(function (select) {
        var wrap = select.closest('form').querySelector('[data-approval]'), input = wrap.querySelector('input');
        var sync = function () { var need = select.value !== 'adjustment'; wrap.hidden = !need; input.required = need; };
        select.addEventListener('change', sync); sync();
    });
    if (location.hash.indexOf('#refund-') === 0) {
        var row = page.querySelector(location.hash);
        var box = row && row.querySelector('details');
        if (box) box.open = true;
    }
})();
</script>
@endpush

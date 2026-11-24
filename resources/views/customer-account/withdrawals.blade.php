@extends(in_array(theme_root_path(), ['theme_aster', 'theme_sigma_care'], true) ? 'theme-views.layouts.app' : 'layouts.front-end.app')
@section('title', 'سحب رصيد المحفظة')
@section('content')
@php
    $payoutMethods = collect($payoutMethods ?? []);
    $approved = $payoutMethods->where('status', 'approved');
    $methodState = ['pending' => ['الإدارة بتراجعها', 'cw-warn'], 'approved' => ['معتمدة', 'cw-ok'], 'rejected' => ['مرفوضة', 'cw-bad']];
    $statusNames = ['pending' => 'بانتظار المراجعة', 'approved' => 'معتمد — هيتحوّل في ميعاده', 'rejected' => 'مرفوض ورجع لمحفظتك', 'completed' => 'اتحوّل'];
@endphp
<main class="container py-5 cw-page" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <h1 class="h3 mb-1">سحب رصيد المحفظة</h1>
            <p class="text-muted mb-0">الرصيد المتاح للسحب <strong>{{ webCurrencyConverter($balance) }}</strong>. رسوم السحب {{ $feePercent }}%، والصافي بيتحوّل لك خلال {{ $withdrawalDays ?? 3 }} يوم من اعتماد الإدارة.</p>
        </div>
        <a href="{{ route('wallet') }}" class="btn btn-outline-primary">العودة للمحفظة</a>
    </div>
    @if(session('withdrawal_message'))<p role="status" class="alert alert-success">{{ session('withdrawal_message') }}</p>@endif
    @if($errors->any())<p role="alert" class="alert alert-danger">{{ $errors->first() }}</p>@endif

    <div class="row g-4">
        <div class="col-lg-7">
            <section class="card card-body cw-card">
                <h2 class="h5">طلب سحب</h2>
                @if($approved->isEmpty())
                    <p class="cw-note">عشان تطلب سحب، ضيف طريقة استلام (رقم محفظة أو InstaPay أو حساب بنكي) واستنى الإدارة تعتمدها.</p>
                @endif
                <form method="post" action="{{ route('customer.withdrawals.store') }}">
                    @csrf
                    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="expected_fee_percent" value="{{ $feePercent }}">
                    <input type="hidden" name="currency_code" value="{{ session('currency_code', \App\Models\Currency::find(getWebConfig('system_default_currency'))->code) }}">
                    <label for="withdrawal-method" class="form-label">هتستلم على</label>
                    <select class="form-select mb-3" id="withdrawal-method" name="payout_method_id" required @disabled($approved->isEmpty())>
                        @foreach($approved as $method)<option value="{{ $method['id'] }}">{{ $method['summary'] }}</option>@endforeach
                    </select>
                    <label for="withdrawal-amount" class="form-label">المبلغ</label>
                    <input class="form-control" type="number" name="amount" id="withdrawal-amount" min="0.01" step="0.01" required @disabled($approved->isEmpty())>
                    <p class="cw-calc">رسوم السحب <output id="withdrawal-fee">0</output>، وهيوصلك <output id="withdrawal-net">0</output></p>
                    <label class="d-flex gap-2 align-items-start"><input type="checkbox" name="acknowledge" value="1" required class="mt-1"> <span>موافق إن المبلغ يتحجز من محفظتي وتتخصم رسوم السحب الموضحة.</span></label>
                    <button class="btn btn-primary mt-3" type="submit" @disabled($approved->isEmpty())>طلب السحب</button>
                </form>
            </section>

            <h2 class="h5 mt-4">طلبات السحب</h2>
            @forelse($withdrawals as $row)
                @php $payout = json_decode((string) ($row->payout_details ?? ''), true) ?: null; @endphp
                <article class="card card-body mb-2 cw-card">
                    <div class="d-flex justify-content-between flex-wrap gap-2"><strong>طلب #{{ $row->id }}</strong><span class="cw-badge {{ $row->status === 'completed' ? 'cw-ok' : ($row->status === 'rejected' ? 'cw-bad' : 'cw-warn') }}">{{ $statusNames[$row->status] ?? $row->status }}</span></div>
                    <p class="mb-1">المبلغ {{ webCurrencyConverter($row->amount) }} · رسوم السحب {{ webCurrencyConverter($row->fee_amount) }} · الصافي {{ webCurrencyConverter($row->net_amount) }}</p>
                    @if($payout)<p class="mb-1 text-muted">على {{ $payout['label'] ?? '' }} <bdi>{{ $payout['phone'] ?? $payout['address'] ?? $payout['account_number'] ?? '' }}</bdi></p>@endif
                    @if($row->due_at && $row->status === 'approved')<p class="mb-1">هيتحوّل يوم {{ \Illuminate\Support\Carbon::parse($row->due_at)->format('Y-m-d') }}</p>@endif
                    @if($row->reference)<p class="mb-1">رقم التحويل <bdi>{{ $row->reference }}</bdi></p>@endif
                    @if($row->admin_note)<p class="mb-0">{{ $row->admin_note }}</p>@endif
                </article>
            @empty
                <p class="text-muted">مفيش طلبات سحب لسه.</p>
            @endforelse
            {{ $withdrawals->links() }}
        </div>

        <div class="col-lg-5">
            <section class="card card-body cw-card">
                <h2 class="h5">طرق الاستلام</h2>
                @forelse($payoutMethods as $method)
                    @php $state = $methodState[$method['status']] ?? [$method['status'], '']; @endphp
                    <div class="cw-method">
                        <div><strong>{{ $method['summary'] }}</strong><div><span class="cw-badge {{ $state[1] }}">{{ $state[0] }}</span></div>@if($method['status'] === 'rejected' && $method['review_note'])<small class="text-muted d-block">السبب: {{ $method['review_note'] }}</small>@endif</div>
                        <form method="post" action="{{ route('customer.payout-methods.delete', $method['id']) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" aria-label="مسح {{ $method['summary'] }}">مسح</button></form>
                    </div>
                @empty
                    <p class="text-muted">لسه ماضفتش طريقة استلام.</p>
                @endforelse

                <details class="mt-3" @if($payoutMethods->isEmpty() || $errors->hasAny(['type', 'holder_name', 'phone', 'address', 'bank_name', 'account_number', 'iban'])) open @endif>
                    <summary class="fw-bold">إضافة طريقة استلام</summary>
                    <form method="post" action="{{ route('customer.payout-methods.store') }}" class="mt-3" data-payout-form>
                        @csrf
                        <label class="form-label" for="payout-type">النوع</label>
                        <select class="form-select mb-2" id="payout-type" name="type" data-payout-type>
                            @foreach($payoutTypes ?? [] as $value => $label)<option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>@endforeach
                        </select>
                        <label class="form-label" for="payout-holder">اسم صاحب الحساب</label>
                        <input class="form-control mb-2" id="payout-holder" name="holder_name" maxlength="150" value="{{ old('holder_name') }}" required>
                        <div data-payout-field="mobile_wallet"><label class="form-label" for="payout-phone">رقم المحفظة (11 رقم)</label><input class="form-control mb-2" id="payout-phone" name="phone" inputmode="tel" maxlength="30" value="{{ old('phone') }}" dir="ltr"></div>
                        <div data-payout-field="instapay"><label class="form-label" for="payout-address">رقم InstaPay أو العنوان (name@instapay)</label><input class="form-control mb-2" id="payout-address" name="address" maxlength="80" value="{{ old('address') }}" dir="ltr"></div>
                        <div data-payout-field="bank">
                            <label class="form-label" for="payout-bank">اسم البنك</label><input class="form-control mb-2" id="payout-bank" name="bank_name" maxlength="120" value="{{ old('bank_name') }}">
                            <label class="form-label" for="payout-account">رقم الحساب</label><input class="form-control mb-2" id="payout-account" name="account_number" inputmode="numeric" maxlength="40" value="{{ old('account_number') }}" dir="ltr">
                            <label class="form-label" for="payout-iban">IBAN (اختياري)</label><input class="form-control mb-2" id="payout-iban" name="iban" maxlength="40" value="{{ old('iban') }}" dir="ltr">
                        </div>
                        <p class="small text-muted">الإدارة هتراجع البيانات وتعتمدها، وهيوصلك إشعار.</p>
                        <button class="btn btn-outline-primary" type="submit">إضافة</button>
                    </form>
                </details>
            </section>
        </div>
    </div>
    <style>
        .cw-page .cw-card { border-radius: 16px; }
        .cw-page .cw-note { background: #fff7e8; border-radius: 10px; padding: 10px 12px; font-size: 14px; }
        .cw-page .cw-calc { margin: 10px 0; font-size: 14px; color: #52627a; }
        .cw-page .cw-method { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid #e1e8f2; }
        .cw-page .cw-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #edf2fb; color: #1a428a; }
        .cw-page .cw-badge.cw-ok { background: #e4f5ec; color: #12805c; }
        .cw-page .cw-badge.cw-warn { background: #fdf1dc; color: #9a5b06; }
        .cw-page .cw-badge.cw-bad { background: #fdeceb; color: #b42318; }
    </style>
</main>
@endsection
@push('script')
<script>
(() => {
    const input = document.getElementById('withdrawal-amount');
    if (input) input.addEventListener('input', () => {
        const amount = Number(input.value) || 0;
        const fee = Math.round(amount * @json($feePercent) / 100 * 100) / 100;
        document.getElementById('withdrawal-fee').textContent = fee.toFixed(2);
        document.getElementById('withdrawal-net').textContent = (amount - fee).toFixed(2);
    });
    const form = document.querySelector('[data-payout-form]');
    if (!form) return;
    const type = form.querySelector('[data-payout-type]');
    const sync = () => form.querySelectorAll('[data-payout-field]').forEach(box => {
        const on = box.dataset.payoutField === type.value;
        box.hidden = !on;
        box.querySelectorAll('input').forEach(i => { i.disabled = !on; i.required = on && i.name !== 'iban'; });
    });
    type.addEventListener('change', sync); sync();
})();
</script>
@endpush

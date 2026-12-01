@extends('layouts.front-end.app')
@section('title', 'الأرصدة')
@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-transfer.css') }}?v=20261010.3">
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/customer-wallet.css') }}?v=20261010.2">
    <link rel="stylesheet" href="{{ asset('assets/front-end/css/customer-subscription.css') }}">
@endpush
@section('content')
<div class="container py-4 text-align-direction customer-balances-page">
    <div class="row">
        @include('web-views.partials._profile-aside')
        <section class="col-lg-9">
            @if(session('deposit_message'))<div class="alert alert-success">{{ session('deposit_message') }}</div>@endif
            @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
            @if(($outstandingDebt ?? 0) > 0)
                <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="alert">
                    <span><strong>مديونية مستحقة على حسابك</strong><br><small>للاستفسار عن تفاصيلها تواصل مع الإدارة.</small></span>
                    <bdi class="h5 mb-0">{{ number_format($outstandingDebt, 2) }} ج.م</bdi>
                </div>
            @endif
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="wallet-heading">
                    <span class="wallet-icon-tile">@include('web-views.users-profile.partials.wallet-icon', ['icon' => 'purchase'])</span>
                    <div><h1 class="h4 mb-1">{{ orderUiText('customer.account_wallet') }}</h1><p class="text-muted mb-0 small">{{ translate('wallet_overview_subtitle') }}</p></div>
                </div>
                <button type="button" class="profile-aside-btn btn btn--primary d-lg-none">{{ translate('profile_info') }}</button>
            </div>
            <div class="row align-items-stretch">
                @foreach(['purchase'] as $walletType)
                    <div class="col-12 mb-3" id="{{ $walletType }}-balance">
                        <div class="card h-100 wallet-balance-card wallet-balance-{{ $walletType }}"><div class="card-body">
                            <div class="wallet-card-heading"><h2 class="h6 mb-0">{{ orderUiText('customer.wallet_balance') }}</h2><span class="wallet-icon-tile">@include('web-views.users-profile.partials.wallet-icon', ['icon' => $walletType])</span></div>
                            <p class="wallet-amount my-3"><bdi>{{ webCurrencyConverter( $purchaseBalance) }}</bdi></p>

                            <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="wallet-deposit-open" data-deposit-open="deposit-dialog-{{ $walletType }}">@include('web-views.users-profile.partials.wallet-icon', ['icon' => 'plus']) {{ orderUiText('customer.wallet_deposit_action') }}</button>
                            <a class="wallet-deposit-open text-decoration-none" href="{{ route('customer.withdrawals.index') }}"><i class="bi bi-cash-coin" aria-hidden="true"></i> طلب سحب</a>
                            </div>
                            <dialog class="deposit-dialog" id="deposit-dialog-{{ $walletType }}" aria-labelledby="deposit-dialog-title-{{ $walletType }}" dir="rtl">
                                <div class="deposit-dialog__head">
                                    <button type="button" class="deposit-dialog__back" data-deposit-back hidden aria-label="رجوع لاختيار طريقة الدفع"><i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                                    <h2 id="deposit-dialog-title-{{ $walletType }}">{{ orderUiText('customer.wallet_deposit_action') }}</h2>
                                    <button type="button" class="deposit-dialog__close" data-deposit-close aria-label="إغلاق"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                                </div>
                                <div class="deposit-dialog__choices" data-deposit-choices>
                                    <p class="deposit-dialog__hint">اختر طريقة الدفع</p>
                                    @if($canDepositOffline && $purchaseWalletEnabled)
                                        @foreach($offlinePaymentMethods as $method)
                                            @php($channel = $method->payment_channel ?? 'other')
                                            <button type="button" class="deposit-choice" data-deposit-pick="deposit-method-{{ $walletType }}-{{ $method->id }}">
                                                <span class="deposit-choice__icon"><i class="bi {{ $channel === 'wallet' ? 'bi-phone-fill' : ($channel === 'instapay' ? 'bi-lightning-charge-fill' : 'bi-bank') }}" aria-hidden="true"></i></span>
                                                <span class="deposit-choice__text"><strong>{{ offlinePaymentMethodDisplayName($method) }}</strong><small>{{ $channel === 'wallet' ? 'فودافون كاش، اتصالات كاش، أورنج كاش…' : ($channel === 'instapay' ? 'تحويل فوري من تطبيق إنستا باي' : 'تحويل يدوي') }}</small></span>
                                                <i class="bi bi-chevron-left deposit-choice__arrow" aria-hidden="true"></i>
                                            </button>
                                        @endforeach
                                    @endif
                                    @if($canDeposit && $purchaseWalletEnabled)
                                        <button type="button" class="deposit-choice" data-deposit-pick="deposit-online-{{ $walletType }}">
                                            <span class="deposit-choice__icon"><i class="bi bi-credit-card-2-front-fill" aria-hidden="true"></i></span>
                                            <span class="deposit-choice__text"><strong>{{ translate('wallet_online_deposit') }}</strong><small>بطاقة أو بوابة دفع إلكتروني</small></span>
                                            <i class="bi bi-chevron-left deposit-choice__arrow" aria-hidden="true"></i>
                                        </button>
                                    @endif
                                    @if(!$purchaseWalletEnabled || ((!$canDepositOffline || $offlinePaymentMethods->isEmpty()) && !$canDeposit))
                                        <p class="small text-muted">{{ translate('balance_deposits_unavailable') }}</p>
                                    @endif
                                </div>
                                @if($canDepositOffline && $purchaseWalletEnabled)
                                    @foreach($offlinePaymentMethods as $method)
                                        <div class="deposit-dialog__panel" id="deposit-method-{{ $walletType }}-{{ $method->id }}" hidden>
                                            @include('customer-subscription.transfer-form',['transferMode'=>'deposit','transferAmount'=>0,'transferCurrency'=>session('currency_code','EGP'),'transferAction'=>route('customer-balances.offline')])
                                        </div>
                                    @endforeach
                                @endif
                                @if($canDeposit && $purchaseWalletEnabled)
                                    <div class="deposit-dialog__panel" id="deposit-online-{{ $walletType }}" hidden>
                                        <form method="post" action="{{ route('customer.add-fund-request') }}">
                                            @csrf
                                            <input type="hidden" name="wallet_type" value="{{ $walletType }}">
                                            <input type="hidden" name="payment_platform" value="web">
                                            <label for="{{ $walletType }}-amount">{{ translate('amount') }} ({{ session('currency_symbol') }})</label>
                                            <input id="{{ $walletType }}-amount" type="number" name="amount" min="0.01" step="0.01" required class="form-control mb-3">
                                            <label for="{{ $walletType }}-gateway">{{ translate('payment_method') }}</label>
                                            <select id="{{ $walletType }}-gateway" name="payment_method" required class="form-control mb-3">
                                                <option value="">{{ translate('balance_choose_payment_method') }}</option>
                                                @foreach($paymentGatewayList as $gateway)
                                                    <option value="{{ $gateway->key_name }}">{{ data_get(json_decode($gateway->additional_data ?? '{}', true), 'gateway_title') ?: ucwords(str_replace('_', ' ', $gateway->key_name)) }}</option>
                                                @endforeach
                                            </select>
                                            <p class="small text-muted">{{ translate('balance_credited_after_payment_confirmation') }}</p>
                                            <button class="btn btn--primary w-100" type="submit">{{ orderUiText('customer.continue_to_payment') }}</button>
                                        </form>
                                    </div>
                                @endif
                            </dialog>
                        </div></div>
                    </div>
                @endforeach
            </div>
            @php($requestedTab = request('wallet_tab') === 'orders' ? 'balances' : request('wallet_tab'))
            @php($walletTab = in_array($requestedTab, ['deposits', 'balances'], true) ? $requestedTab : 'deposits')
            <div class="wallet-history-heading">@include('web-views.users-profile.partials.wallet-icon', ['icon' => 'history'])<h2 class="h5 mb-0">{{ translate('wallet_activity') }}</h2></div>
            <nav class="wallet-history-nav" aria-label="{{ translate('wallet_activity') }}">
                @foreach(['deposits' => 'wallet_deposits_tab', 'balances' => 'wallet_balances_tab'] as $tab => $label)
                    <a href="{{ route('wallet', ['wallet_tab' => $tab]) }}" @if($walletTab === $tab) aria-current="page" @endif>{{ $tab === 'balances' ? orderUiText('customer.wallet_balances') : translate($label) }}</a>
                @endforeach
            </nav>
            <div class="card mb-3 wallet-history" @if($walletTab !== 'deposits') hidden @endif><div class="card-body">
                <h2 class="h5">{{ translate('wallet_deposits_tab') }}</h2>
                <div class="table-responsive"><table class="table"><thead><tr>
                    <th>{{ translate('transaction_id') }}</th><th>{{ translate('date') }}</th><th>{{ translate('balance_destination') }}</th><th>{{ translate('amount') }}</th>
                    <th>{{ translate('payment_method') }}</th><th>{{ translate('status') }}</th><th>{{ translate('payment_proof') }}</th><th>{{ translate('deposit_review_note') }}</th>
                </tr></thead><tbody>
                @forelse($depositRequests as $deposit)
                    <tr><td><bdi>{{ $deposit->transaction_number }}</bdi></td><td><bdi>{{ $deposit->created_at?->format('Y-m-d H:i') }}</bdi></td>
                        <td>{{ translate($deposit->wallet_type . '_balance_title') }}</td><td>{{ webCurrencyConverter($deposit->amount) }}</td>
                        <td>{{ $deposit->method_name }}</td><td>{{ translate('deposit_status_' . $deposit->status) }}</td>
                        <td><a target="_blank" rel="noopener" href="{{ route('customer-balances.proof', $deposit->id) }}">{{ translate('view') }}</a></td>
                        <td>{{ $deposit->review_note ?? '—' }}</td></tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted">{{ translate('no_deposit_requests') }}</td></tr>
                @endforelse
                </tbody></table></div>{{ $depositRequests->links() }}
            </div></div>
            <div class="card mb-3 wallet-history" @if($walletTab !== 'balances') hidden @endif><div class="card-body">
                @include('customer-wallet.statement')
            </div></div>
        </section>
    </div>
</div>
<style>
.wallet-deposit-open{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:52px;border:1px solid #cfe0f5;border-radius:14px;background:#eef5fd;color:#1d4ed8;font-weight:700;font-size:16px;cursor:pointer;transition:background-color .16s,border-color .16s}
.wallet-deposit-open:hover{background:#e2eefc;border-color:#9fc2ee}
.deposit-dialog{width:min(520px,calc(100vw - 24px));max-height:calc(100vh - 24px);padding:0;border:1px solid #dce4f0;border-radius:20px;background:#fff;color:#172942;box-shadow:0 24px 64px rgba(23,41,66,.28);overflow:auto}
.deposit-dialog::backdrop{background:rgba(15,23,42,.5);backdrop-filter:blur(2px)}
.deposit-dialog[open]{animation:deposit-in .2s ease-out}
@keyframes deposit-in{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
.deposit-dialog__head{position:sticky;top:0;z-index:1;display:flex;align-items:center;gap:10px;padding:16px 18px;border-bottom:1px solid #e5ebf4;background:#fff}
.deposit-dialog__head h2{flex:1;margin:0;font-size:18px;font-weight:800}
.deposit-dialog__back,.deposit-dialog__close{display:grid;place-items:center;width:40px;height:40px;border:0;border-radius:10px;background:#f4f7fc;color:#52627a;cursor:pointer}
.deposit-dialog__choices,.deposit-dialog__panel{padding:18px}
.deposit-dialog__hint{margin:0 0 12px;color:#52627a;font-size:14px}
.deposit-choice{display:flex;align-items:center;gap:14px;width:100%;padding:14px;margin-bottom:10px;border:1px solid #dce4f0;border-radius:16px;background:#fff;color:inherit;text-align:start;cursor:pointer;transition:border-color .16s,box-shadow .2s}
.deposit-choice:hover,.deposit-choice:focus-visible{border-color:#1a428a;box-shadow:0 8px 22px -14px rgba(23,41,66,.45)}
.deposit-choice__icon{display:grid;place-items:center;flex:0 0 48px;width:48px;height:48px;border-radius:14px;background:linear-gradient(145deg,#eaf1fb,#dbe7f8);color:#1a428a;font-size:22px}
.deposit-choice__text{flex:1;display:flex;flex-direction:column;gap:2px;min-width:0}
.deposit-choice__text strong{font-size:15px}
.deposit-choice__text small{color:#52627a;font-size:12px}
.deposit-choice__arrow{color:#94a3b8}
@media(prefers-reduced-motion:reduce){.deposit-dialog[open]{animation:none}}
</style>
<script>
(function () {
    document.querySelectorAll('[data-deposit-open]').forEach(function (button) {
        var dialog = document.getElementById(button.dataset.depositOpen);
        if (!dialog || typeof dialog.showModal !== 'function') return;
        var choices = dialog.querySelector('[data-deposit-choices]');
        var back = dialog.querySelector('[data-deposit-back]');
        function show(panelId) {
            choices.hidden = !!panelId;
            back.hidden = !panelId;
            dialog.querySelectorAll('.deposit-dialog__panel').forEach(function (panel) { panel.hidden = panel.id !== panelId; });
            var focus = panelId ? document.getElementById(panelId).querySelector('input:not([type=hidden]),select') : choices.querySelector('.deposit-choice');
            if (focus) focus.focus();
        }
        button.addEventListener('click', function () { show(null); dialog.showModal(); });
        dialog.querySelectorAll('[data-deposit-pick]').forEach(function (pick) { pick.addEventListener('click', function () { show(pick.dataset.depositPick); }); });
        back.addEventListener('click', function () { show(null); });
        dialog.querySelector('[data-deposit-close]').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('click', function (event) { if (event.target === dialog) dialog.close(); });
        // Coming from "شحن رصيد المحفظة" (packages page) opens the deposit choices directly.
        if (window.location.hash === '#purchase-balance' && !dialog.open) { show(null); dialog.showModal(); }
        // Validation errors bring the customer back to the form they used.
        if (dialog.querySelector('.is-invalid, .invalid-feedback:not(:empty)')) { var panel = dialog.querySelector('.is-invalid')?.closest('.deposit-dialog__panel'); dialog.showModal(); show(panel ? panel.id : null); }
    });
})();
</script>
@endsection

@if(\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'customer_event_key'))
    @foreach(\App\Models\Notification::active()->where('customer_id', auth('customer')->id())->where('customer_event_key', 'like', 'package-wallet-%')->latest('id')->limit(10)->get() as $packageNotice)
        <div class="wallet-package-notice" role="status"><span>{{ $packageNotice->description }}</span> <a href="{{ route('customer.notifications.index') }}">عرض الإشعار</a></div>
    @endforeach
@endif
<h2 class="h5">{{ orderUiText('customer.wallet_statement') }}</h2>
                <form method="get" action="{{ route('wallet') }}" class="row g-2 mb-3">
                    <input type="hidden" name="wallet_tab" value="balances">
                    <div class="col-sm-4"><label for="statement-type" class="form-label">{{ orderUiText('customer.wallet_transaction_type') }}</label><select id="statement-type" name="entry_type" class="form-select"><option value="">{{ orderUiText('customer.wallet_all_transactions') }}</option>@foreach(\Illuminate\Support\Arr::except(\App\Services\CustomerWalletStatementService::LABELS, ['increase', 'loyalty']) as $key => $_label)<option value="{{ $key }}" @selected(request('entry_type')===$key)>{{ orderUiText('customer.wallet_entry_'.$key) }}</option>@endforeach</select></div>
                    <div class="col-sm-3"><label for="statement-from" class="form-label">{{ orderUiText('customer.wallet_date_from') }}</label><input id="statement-from" type="date" name="from" value="{{ request('from') }}" class="form-control"></div>
                    <div class="col-sm-3"><label for="statement-to" class="form-label">{{ orderUiText('customer.wallet_date_to') }}</label><input id="statement-to" type="date" name="to" value="{{ request('to') }}" class="form-control"></div>
                    <div class="col-sm-2 align-self-end"><button class="btn btn--primary">{{ orderUiText('customer.wallet_filter') }}</button></div>
                </form>
                <div class="table-responsive"><table class="table"><thead><tr><th>{{ orderUiText('customer.wallet_date') }}</th><th>{{ orderUiText('customer.wallet_transaction') }}</th><th>{{ orderUiText('customer.wallet_payment_and_reference') }}</th><th>{{ orderUiText('customer.wallet_credit') }}</th><th>{{ orderUiText('customer.wallet_debit') }}</th><th>{{ orderUiText('customer.wallet_balance') }}</th><th>{{ orderUiText('customer.wallet_admin_note') }}</th></tr></thead><tbody>
                @forelse($purchaseEntries as $entry)
                    <tr><td><bdi>{{ \Carbon\Carbon::parse($entry['created_at'])->timezone(config('app.timezone'))->format('Y/m/d H:i') }}</bdi></td><td>{{ isset(\App\Services\CustomerWalletStatementService::LABELS[$entry['entry_type']]) && $entry['entry_type'] !== 'increase' ? orderUiText('customer.wallet_entry_'.$entry['entry_type']) : orderUiText('customer.wallet_entry_other') }}@if($entry['package_name'])<br>{{ $entry['package_name'] }}@endif</td>
                        <td>{{ $entry['payment_method'] === 'محفظة المنصة' ? orderUiText('customer.wallet_balance') : ($entry['payment_method'] ?: orderUiText('customer.wallet_not_recorded')) }}<br><bdi>{{ $entry['reference_label'] }}</bdi>
                            @foreach($entry['orders'] as $link)<div><a href="{{ route('account-order-details',['id'=>$link['order_id']]) }}">طلب #{{ $link['order_id'] }}</a>@if($link['invoice_number']) · {{ $link['invoice_number'] }}@endif</div>@endforeach
                        </td><td>{{ webCurrencyConverter($entry['credited_amount']) }}@if($entry['admin_bonus']>0)<small class="d-block">تشمل مكافأة {{ webCurrencyConverter($entry['admin_bonus']) }}</small>@endif</td><td>{{ webCurrencyConverter($entry['debit']) }}</td><td>{{ webCurrencyConverter($entry['balance']) }}</td><td style="white-space:pre-wrap">{{ $entry['customer_note'] ?: '—' }}</td></tr>
                @empty<tr><td colspan="7" class="text-center text-muted py-4">{{ orderUiText('customer.wallet_no_filtered_entries') }}</td></tr>@endforelse
                </tbody></table></div>{{ $purchaseEntries->links() }}

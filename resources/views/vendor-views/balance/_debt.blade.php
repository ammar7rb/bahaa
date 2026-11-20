@php
    $debtCharges = collect($vendorDebt['charges'] ?? []);
    $debtOutstanding = (float) ($vendorDebt['outstanding_debt'] ?? 0);
    $debtKinds = ['cancellation_penalty' => 'رسوم إلغاء طلب بعد القبول', 'extra_ad' => 'مساحة إعلانية إضافية', 'administrative' => 'مديونية إدارية'];
    // $deposits is a paginator: collect() on it would turn it into its array form
    // (current_page, data, …) instead of the deposit models, so use its items.
    $debtDepositItems = $deposits ?? [];
    if ($debtDepositItems instanceof \Illuminate\Contracts\Pagination\Paginator) $debtDepositItems = $debtDepositItems->items();
    $debtAllocations = collect($debtDepositItems)->filter(fn ($deposit) => is_object($deposit) && !empty($deposit->debt_allocation));
@endphp
<section class="vendor-debts card card-body mb-4" dir="rtl" aria-labelledby="vendor-debt-title">
    <div class="vendor-debts-head">
        <div>
            <h2 id="vendor-debt-title">المديونيات</h2>
            <p>أي إيداع مؤكد في رصيد المدفوعات يسدد المديونيات حسب اختيار الإدارة، ويضاف الباقي إلى رصيد المدفوعات. لا تُخصم المديونيات من رصيد مبيعاتك.</p>
        </div>
        <div class="vendor-debts-total {{ $debtOutstanding > 0 ? 'has-debt' : '' }}">
            <span>إجمالي المديونيات المستحقة</span>
            <strong><bdi>{{ number_format($debtOutstanding, 2) }} ج.م</bdi></strong>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table vendor-debts-table">
            <thead><tr><th>المرجع</th><th>النوع</th><th>التاريخ</th><th>قيمة المديونية</th><th>المسدد</th><th>المتبقي</th><th>الحالة</th></tr></thead>
            <tbody>
            @forelse($debtCharges as $charge)
                @php($outstanding = (float) $charge['outstanding'])
                @php($paid = max(0, (float) $charge['amount'] - $outstanding))
                <tr>
                    <td><bdi>{{ $charge['reference'] }}</bdi></td>
                    <td>{{ $debtKinds[$charge['kind']] ?? $charge['kind'] }}</td>
                    <td><bdi>{{ $charge['assessed_at'] ? \Carbon\Carbon::parse($charge['assessed_at'])->format('Y-m-d') : '—' }}</bdi></td>
                    <td><bdi>{{ number_format((float) $charge['amount'], 2) }} ج.م</bdi></td>
                    <td><bdi>{{ number_format($paid, 2) }} ج.م</bdi></td>
                    <td class="{{ $outstanding > 0 ? 'is-due' : '' }}"><bdi>{{ number_format($outstanding, 2) }} ج.م</bdi></td>
                    <td><span class="vendor-debt-status {{ $outstanding > 0 ? 'is-open' : 'is-paid' }}">{{ $outstanding > 0 ? 'مستحقة' : 'مسددة' }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="vendor-debts-empty">لا توجد مديونيات على حسابك.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($debtAllocations->isNotEmpty())
        <h3 class="vendor-debts-subtitle">سداد المديونيات من الإيداعات</h3>
        <div class="table-responsive">
            <table class="table vendor-debts-table">
                <thead><tr><th>الإيداع</th><th>إجمالي الإيداع</th><th>المخصوم كمديونية</th><th>المضاف لرصيد المدفوعات</th><th>المتبقي بعد السداد</th></tr></thead>
                <tbody>
                @foreach($debtAllocations as $debtDeposit)
                    @php($allocation = $debtDeposit->debt_allocation)
                    <tr>
                        <td><bdi>{{ $debtDeposit->transaction_number }}</bdi>@if($allocation['reversed_at'] ?? false)<br><small class="text-muted">عُكس الإيداع مع الاحتفاظ بالسجل</small>@endif</td>
                        <td><bdi>{{ number_format((float) $allocation['gross_amount'], 2) }} ج.م</bdi></td>
                        <td><bdi>{{ number_format((float) $allocation['debt_recovered'], 2) }} ج.م</bdi></td>
                        <td><bdi>{{ number_format((float) $allocation['net_wallet_credit'], 2) }} ج.م</bdi></td>
                        <td><bdi>{{ number_format((float) $allocation['remaining_debt'], 2) }} ج.م</bdi></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

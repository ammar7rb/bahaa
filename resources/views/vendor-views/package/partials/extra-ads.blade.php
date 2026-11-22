<section class="card card-body mt-4 xs-box" aria-labelledby="extra-ads-title">
    <div class="xs-head">
        <div>
            <h2 id="extra-ads-title">مساحات إضافية للدورة الحالية</h2>
            <p>تزيد عدد إعلاناتك من غير ما تغيّر باقتك. السعر ثابت لكل مساحة، وتنتهي المساحات مع اشتراكك الحالي ولا تتجدد تلقائيًا.</p>
        </div>
        <div class="xs-balance"><small>رصيد المدفوعات</small><strong><bdi>{{ webCurrencyConverter(amount: $operatingBalance) }}</bdi></strong></div>
    </div>
    @if($extraSettings['enabled'] && (float) ($extraSettings['unit_price'] ?? 0) > 0 && $summary['active_subscription'])
        <ul class="xs-facts">
            <li><small>سعر المساحة</small><strong><bdi>{{ webCurrencyConverter(amount: $extraSettings['unit_price']) }}</bdi></strong></li>
            <li><small>الحد للدورة</small><strong>{{ $extraSettings['max_slots'] }} مساحة</strong></li>
            <li><small>تنتهي في</small><strong><bdi>{{ $summary['active_subscription']->expires_at?->format('Y/m/d') }}</bdi></strong></li>
        </ul>
        <form method="post" data-extra-ad-purchase data-unit-price="{{ $extraSettings['unit_price'] }}" action="{{ route('vendor.packages.extra-ads.store') }}" class="xs-form">
            @csrf
            <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="subscription_id" value="{{ $summary['active_subscription']->id }}">
            <input type="hidden" name="expected_unit_price" value="{{ $extraSettings['unit_price'] }}">
            <input type="hidden" name="payment_method" value="operating_balance">
            <label for="extra-quantity">عدد المساحات<input id="extra-quantity" class="form-control" type="number" name="quantity" value="1" min="1" max="{{ $extraSettings['max_slots'] }}" required></label>
            <p class="xs-total">الإجمالي <strong><output data-extra-total></output> ج.م</strong></p>
            <button class="btn btn--primary" @disabled($operatingBalance < $extraSettings['unit_price'])>شراء من رصيد المدفوعات</button>
        </form>
        <p class="xs-note">الدفع من رصيد المدفوعات فقط.@if($operatingBalance < $extraSettings['unit_price']) رصيدك الحالي أقل من سعر مساحة واحدة.@endif</p>
    @else
        <p class="text-muted">{{ (!$extraSettings['enabled'] || (float) ($extraSettings['unit_price'] ?? 0) <= 0) ? 'شراء الإضافات ينتظر تفعيل الإدارة وتحديد السعر.' : 'يلزم اشتراك مدفوع وسارٍ لشراء الإضافات.' }}</p>
    @endif
    <h3 class="mt-4">مشترياتي الإضافية</h3>
    <div class="table-responsive"><table class="table"><thead><tr><th>المرجع</th><th>العدد</th><th>السعر النهائي</th><th>الحالة</th><th>النهاية</th></tr></thead><tbody>
    @forelse($extraPurchases as $purchase)
        <tr><td>{{ $purchase->admin_reference }}</td><td>{{ $purchase->quantity }}</td><td>{{ webCurrencyConverter(amount: $purchase->total_price) }}</td><td>{{ ['paid' => $purchase->expires_at->isPast() ? 'منتهية' : 'مدفوعة', 'pending_review' => 'بانتظار تأكيد التحويل', 'manual_settlement' => 'معلقة لتسوية يدوية', 'payment_rejected' => 'التحويل غير مؤكد'][$purchase->status] ?? $purchase->status }}@if($purchase->review_note)<div>{{ $purchase->review_note }}</div>@endif</td><td>{{ $purchase->expires_at->format('Y-m-d H:i') }}</td></tr>
    @empty<tr><td colspan="5">لا توجد مشتريات إضافية.</td></tr>@endforelse
    </tbody></table></div>
    {{ $extraPurchases->links() }}
</section>
<style>.xs-box{border:1px solid #dce4f0;border-radius:18px}.xs-head{display:flex;flex-wrap:wrap;justify-content:space-between;gap:14px;margin-bottom:14px}.xs-head h2{margin:0 0 4px;font-size:18px;font-weight:800;color:#173556}.xs-head p{margin:0;max-width:62ch;color:#52627a;font-size:14px;line-height:1.8}.xs-balance{display:flex;flex-direction:column;justify-content:center;padding:12px 18px;border-radius:14px;background:linear-gradient(135deg,#1a428a,#2563c9);color:#fff;min-width:180px}.xs-balance small{color:#d6e4fb;font-size:12px;font-weight:700}.xs-balance strong{font-size:22px;font-weight:800}.xs-facts{display:flex;flex-wrap:wrap;gap:10px;list-style:none;margin:0 0 14px;padding:0}.xs-facts li{flex:1;min-width:140px;padding:12px 14px;border:1px solid #e3eaf4;border-radius:14px;background:#f7faff}.xs-facts small{display:block;color:#64748b;font-size:12px}.xs-facts strong{font-size:16px;color:#173556}.xs-form{display:flex;flex-wrap:wrap;align-items:flex-end;gap:12px}.xs-form label{display:flex;flex-direction:column;gap:6px;font-weight:700;min-width:160px}.xs-total{margin:0 0 10px;color:#52627a}.xs-total strong{font-size:18px;color:#173556}.xs-form .btn{min-height:44px;border-radius:12px;font-weight:700}.xs-note{margin:10px 0 0;color:#64748b;font-size:13px}</style>

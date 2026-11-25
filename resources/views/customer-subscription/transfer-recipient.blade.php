@php
    // Only the number to transfer to is shown; the account holder's name is not.
    $recipientNumbers = collect($method->method_fields ?? [])
        ->filter(fn ($field) => app(\App\Services\CustomerTransferInformationService::class)->recipientIsNumber($field) && trim((string) ($field['input_data'] ?? '')) !== '');
    $recipientLabel = $instapay ? 'رقم التحويل البنكي' : 'رقم المحفظة';
@endphp
<section class="transfer-recipient" aria-label="بيانات الاستقبال">
    <div class="transfer-section-heading">@include('customer-subscription.icon',['name'=>$instapay ? 'transfer' : 'wallet'])<h4>التحويل إلى</h4></div>
    @forelse($recipientNumbers as $field)
        <div class="transfer-destination">
            <span>{{ $recipientLabel }}</span>
            <button type="button" class="transfer-copy" data-copy-value="{{ $field['input_data'] }}" aria-label="نسخ {{ $recipientLabel }}"><bdi dir="ltr">{{ $field['input_data'] }}</bdi><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="8" y="8" width="12" height="13" rx="2"/><path d="M16 8V3H3v13h5"/></svg></button>
        </div>
    @empty<p role="alert">بيانات الاستقبال غير متاحة؛ تواصل مع الإدارة قبل التحويل.</p>@endforelse
    <p class="transfer-copy-status" aria-live="polite"></p>
</section>

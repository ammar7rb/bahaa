@php
    // Customer order invoice (mPDF-safe markup: tables, no flex). Vendors never see retail prices;
    // their document is vendor-views.order.procurement-document.
    $direction = \Illuminate\Support\Facades\Session::get('direction') ?: 'rtl';
    $start = $direction === 'rtl' ? 'right' : 'left';
    $end = $direction === 'rtl' ? 'left' : 'right';
    $summary = \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $order);
    $money = fn ($usd) => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $usd), currencyCode: getCurrencyCode());
    $edit = $order->edited_status == 1 ? $order->latestEditHistory : null;
    $address = !empty((array) $order->shipping_address_data) ? $order->shipping_address_data : $order->billing_address_data;
    $address = !empty((array) $address) ? $address : null;
    $customerName = $order->is_guest ? translate('guest_User')
        : trim(($order->customer['f_name'] ?? '').' '.($order->customer['l_name'] ?? ''));
    $shopName = $order->seller?->shop?->name ?? $order->seller?->f_name ?? getWebConfig('company_name');
    $logo = null;
    if (($invoiceSettings['invoice_logo_status'] ?? 0) == 1) {
        $logo = ($invoiceSettings['invoice_logo_type'] ?? '') === 'custom' && !empty($invoiceSettings['image'])
            ? getStorageImages(path: imagePathProcessing(imageData: $invoiceSettings['image'], path: 'company'), type: 'backend-logo')
            : getStorageImages(path: getWebConfig(name: 'company_web_logo_png'), type: 'backend-logo');
    }
    $statusLabel = translate($order->order_status);
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $direction }}">
<head>
    <meta charset="UTF-8">
    <title>{{ translate('invoice') }}</title>
    <style>
        body { font-family: 'xbriyaz', 'freeserif', sans-serif; font-size: 10pt; color: #172942; text-align: {{ $start }}; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .brand { background-color: #1a428a; color: #ffffff; padding: 18px 20px; }
        .brand h1 { font-size: 22pt; margin: 0; color: #ffffff; }
        .brand .sub { font-size: 9pt; color: #dbe6f8; }
        .pill { background-color: #edf2fb; color: #1a428a; padding: 3px 10px; font-size: 9pt; }
        .card { background-color: #f8faff; border: 1px solid #dce4f0; padding: 10px 12px; }
        .label { color: #52627a; font-size: 8.5pt; }
        .val { font-weight: bold; color: #172942; }
        .items th { background-color: #edf2fb; color: #1a428a; font-size: 9pt; padding: 8px 10px; border-bottom: 2px solid #1a428a; }
        .items td { padding: 8px 10px; border-bottom: 1px solid #e1e8f2; }
        .sum td { padding: 4px 10px; font-size: 9.5pt; }
        .total td { background-color: #1a428a; color: #ffffff; font-size: 12pt; font-weight: bold; padding: 9px 10px; }
        .note { background-color: #fff7e6; border: 1px solid #f0d49a; padding: 6px 10px; font-size: 9pt; color: #6b4a00; }
        .foot { text-align: center; color: #52627a; font-size: 9pt; }
    </style>
</head>
<body>
<table class="brand">
    <tr>
        <td style="width:60%;">
            <h1>{{ translate('INVOICE') }}</h1>
            <div class="sub">{{ \App\Services\AdministrativeReferenceService::format('invoice', (int) $order->id) }}</div>
        </td>
        <td style="width:40%; text-align:{{ $end }};">
            @if($logo)<img src="{{ $logo }}" height="34" alt="">@else<b>{{ getWebConfig('company_name') }}</b>@endif
            <div class="sub">{{ getWebConfig('shop_address') }}</div>
            @if(($invoiceSettings['business_identity_status'] ?? 0))
                <div class="sub">{{ $invoiceSettings['business_identity'] }}: {{ $invoiceSettings['business_identity_value'] }}</div>
            @endif
        </td>
    </tr>
</table>

<table style="margin-top:14px;">
    <tr>
        <td style="width:49%;" class="card">
            <div class="label">{{ translate('Order_Id') }}</div>
            <div class="val"><bdi>{{ $order->id }}</bdi></div>
            <div class="label" style="margin-top:6px;">{{ translate('Date') }}</div>
            <div class="val">{{ date('Y-m-d', strtotime($order['created_at'])) }}</div>
            <div class="label" style="margin-top:6px;">{{ translate('Status') }}</div>
            <div><span class="pill">{{ $statusLabel }}</span></div>
        </td>
        <td style="width:2%;"></td>
        <td style="width:49%;" class="card">
            <div class="label">{{ translate('shop') }}</div>
            <div class="val">{{ $shopName }}</div>
            @if($address)
                <div class="label" style="margin-top:6px;">{{ translate('Shipping_address') }}</div>
                <div>{{ trim(($address->contact_person_name ?? '').' - '.($address->address ?? '').' '.($address->city ?? ''), ' -') }}</div>
            @endif
            <div class="label" style="margin-top:6px;">{{ translate('Method') }}</div>
            <div class="val">{{ translate($order->payment_method) }}@if(!empty($order->transaction_ref)) &nbsp;<bdi>({{ $order->transaction_ref }})</bdi>@endif</div>
        </td>
    </tr>
</table>

<table class="items" style="margin-top:14px;">
    <thead>
    <tr>
        <th style="text-align:{{ $start }};">{{ translate('Item_Description') }}</th>
        <th style="text-align:center; width:12%;">{{ translate('Qty') }}</th>
        <th style="text-align:{{ $end }}; width:22%;">{{ translate('Unit_Price') }}</th>
        <th style="text-align:{{ $end }}; width:22%;">{{ translate('Total') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach($order->details as $line)
        @php($product = $line?->product ?? json_decode($line->product_details))
        <tr>
            <td style="text-align:{{ $start }};">
                <b>{{ $product->name ?? '' }}</b>
                @if($line['variant'])<div class="label">{{ $line['variant'] }}</div>@endif
            </td>
            <td style="text-align:center;">{{ $line->qty }}</td>
            <td style="text-align:{{ $end }};">{{ $money($line['price']) }}</td>
            <td style="text-align:{{ $end }};">{{ $money($line['price'] * $line['qty']) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table style="margin-top:10px;">
    <tr>
        <td style="width:46%;">
            @if($edit)
                <div class="note">{{ translate('Total_bill_has_been_updated_after_the_edits') }}</div>
            @endif
        </td>
        <td style="width:54%;">
            <table class="sum">
                <tr><td>{{ translate('Total_Item_Price') }}</td><td style="text-align:{{ $end }};">{{ $money($summary['itemPrice']) }}</td></tr>
                <tr><td>{{ translate('Item_Discount') }}</td><td style="text-align:{{ $end }};">{{ $money($summary['itemDiscount']) }}</td></tr>
                @if($order->order_type != 'default_type')
                    <tr><td>{{ translate('extra_Discount') }}</td><td style="text-align:{{ $end }};">{{ $money($summary['extraDiscount']) }}</td></tr>
                @endif
                <tr><td>{{ translate('Subtotal') }}</td><td style="text-align:{{ $end }};">{{ $money($summary['subTotal']) }}</td></tr>
                <tr><td>{{ translate('Coupon_discount') }}</td><td style="text-align:{{ $end }};">{{ $money($summary['couponDiscount']) }}</td></tr>
                @if($summary['referAndEarnDiscount'] > 0)
                    <tr><td>{{ translate('referral_discount') }}</td><td style="text-align:{{ $end }};">{{ $money($summary['referAndEarnDiscount']) }}</td></tr>
                @endif
                <tr><td>{{ translate('Tax_fee') }}</td><td style="text-align:{{ $end }};">{{ $money($summary['taxTotal']) }}</td></tr>
                @if($order->order_type == 'default_type' && $order->is_shipping_free != 1)
                    <tr><td>{{ translate('Shipping_fee') }}</td><td style="text-align:{{ $end }};">{{ $money($summary['shippingTotal']) }}</td></tr>
                @endif
            </table>
            <table class="total" style="margin-top:4px;">
                <tr>
                    <td>{{ translate('Total') }}@if(($summary['tax_model'] ?? '') == 'include') <span style="font-size:8pt;">({{ translate('Tax_:_Inc.') }})</span>@endif</td>
                    <td style="text-align:{{ $end }};">{{ $money($summary['totalAmount']) }}</td>
                </tr>
            </table>
            @if(in_array($order->order_type, ['POS', 'pos'], true))
                <table class="sum"><tr><td>{{ translate('Paid_Amount') }}</td><td style="text-align:{{ $end }};">{{ $money($summary['paidAmount']) }}</td></tr></table>
            @endif
            @if($edit && $edit->order_due_amount > 0 && $edit->order_due_payment_status == 'paid')
                <table class="sum">
                    <tr><td>{{ translate('Paid_Amount') }}</td><td style="text-align:{{ $end }};">{{ $money($edit->order_amount - $edit->order_due_amount) }}</td></tr>
                    <tr><td>{{ translate('Due_Amount_Paid_By') }} ({{ translate($edit->order_due_payment_method) }})</td><td style="text-align:{{ $end }};">{{ $money($edit->order_due_amount) }}</td></tr>
                </table>
            @endif
            @if($edit && $edit->order_return_amount > 0)
                <table class="sum">
                    <tr><td>{{ translate('Amount_To_Return') }} ({{ translate($edit->order_return_payment_status) }})</td><td style="text-align:{{ $end }};">{{ $money($edit->order_return_amount) }}</td></tr>
                </table>
            @endif
        </td>
    </tr>
</table>

<div class="foot" style="margin-top:22px;">
    <b>{{ translate('Thanks_for_the_purchase') }}</b>
    @if(!empty($invoiceSettings['terms_and_condition']))
        <div style="margin-top:6px;">{{ $invoiceSettings['terms_and_condition'] }}</div>
    @endif
</div>
</body>
</html>

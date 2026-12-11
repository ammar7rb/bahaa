@php
    $money = fn ($amount) => number_format((float) $amount, 2).' '.'ج.م';
    $lineTotal = fn ($line) => $line['price_available'] ? $money($line['price'] * $line['qty']) : '—';
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ translate('invoice') }} {{ $row['id'] }}</title>
    <style>
        body { font-family: 'xbriyaz', 'freeserif', sans-serif; font-size: 10pt; color: #172942; text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .brand { background-color: #1a428a; color: #ffffff; padding: 18px 20px; }
        .brand h1 { font-size: 22pt; margin: 0; color: #ffffff; }
        .brand .sub { font-size: 9pt; color: #dbe6f8; }
        .pill { background-color: #edf2fb; color: #1a428a; padding: 3px 10px; font-size: 9pt; }
        .card { background-color: #f8faff; border: 1px solid #dce4f0; padding: 10px 12px; }
        .label { color: #52627a; font-size: 8.5pt; }
        .val { font-weight: bold; }
        .items th { background-color: #edf2fb; color: #1a428a; font-size: 9pt; padding: 8px 10px; border-bottom: 2px solid #1a428a; }
        .items td { padding: 8px 10px; border-bottom: 1px solid #e1e8f2; }
        .sum td { padding: 5px 10px; font-size: 9.5pt; }
        .total td { background-color: #1a428a; color: #ffffff; font-size: 12pt; font-weight: bold; padding: 9px 10px; }
    </style>
</head>
<body>
<table class="brand">
    <tr>
        <td style="width:60%;">
            <h1>{{ translate('invoice') }}</h1>
            <div class="sub">{{ \App\Services\AdministrativeReferenceService::format('invoice', (int) $row['id']) }}</div>
        </td>
        <td style="width:40%; text-align:left;">
            <b>{{ getWebConfig('company_name') }}</b>
            <div class="sub">{{ translate('Order_Id') }}: <bdi>{{ $row['id'] }}</bdi></div>
        </td>
    </tr>
</table>

<table class="card" style="margin-top:14px;">
    <tr>
        <td style="width:50%;">
            <div class="label">{{ translate('Date') }}</div>
            <div class="val">{{ !empty($row['created_at']) ? substr($row['created_at'], 0, 10) : '' }}</div>
        </td>
        <td style="width:50%;">
            <div class="label">{{ translate('Status') }}</div>
            <div><span class="pill">{{ translate($row['order_status']) }}</span></div>
        </td>
    </tr>
</table>

<table class="items" style="margin-top:14px;">
    <thead>
    <tr>
        <th style="text-align:right;">{{ translate('Item_Description') }}</th>
        <th style="text-align:center; width:12%;">{{ translate('Qty') }}</th>
        <th style="text-align:left; width:22%;">{{ translate('Unit_Price') }}</th>
        <th style="text-align:left; width:22%;">{{ translate('Total') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach($row['order_details'] as $line)
        <tr>
            <td><b>{{ $line['product_details']['name'] ?? '' }}</b></td>
            <td style="text-align:center;">{{ $line['qty'] }}</td>
            <td style="text-align:left;">{{ $line['price_available'] ? $money($line['price']) : '—' }}</td>
            <td style="text-align:left;">{{ $lineTotal($line) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table style="margin-top:10px;">
    <tr>
        <td style="width:46%;"></td>
        <td style="width:54%;">
            @if((float) $row['shipping_seller_entitlement'] > 0)
                <table class="sum">
                    <tr><td>{{ translate('Shipping_fee') }}</td><td style="text-align:left;">{{ $money($row['shipping_seller_entitlement']) }}</td></tr>
                </table>
            @endif
            <table class="total" style="margin-top:4px;">
                <tr>
                    <td>{{ translate('Total') }}</td>
                    <td style="text-align:left;">{{ $row['procurement_approved'] ? $money($row['vendor_procurement_amount']) : '—' }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>

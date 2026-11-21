<?php


use Illuminate\Support\Str;

function orderUiText(string $key, array $values = []): string
{
    $locale = strtolower(str_replace('_', '-', app()->getLocale()));
    $locale = $locale === 'sa' || str_starts_with($locale, 'ar') ? 'ar' : 'en';
    return __('order-ui.'.$key, $values, $locale);
}

function orderUiLabel(string $group, ?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') return '—';
    $key = $group.'.'.strtolower(str_replace([' ', '-'], '_', $value));
    $label = orderUiText($key);
    return $label === 'order-ui.'.$key ? $value : $label;
}

function formatOrderMoney(float|int|string|null $amount, ?string $currency = 'EGP'): string
{
    $currency = strtoupper($currency ?: 'EGP');
    return number_format((float) $amount, 2).' '.($currency === 'EGP' ? orderUiText('currency_egp') : $currency);
}

function orderPaymentDisplayFields(mixed $info, bool $includeProof = false): array
{
    return array_filter((array) $info, function ($value, $key) use ($includeProof) {
        if (in_array($key, ['recipient_method_snapshot', 'method_id', 'private_retry_proof', 'retry_key', 'retry_history', 'submitted_at'], true)) return false;
        if (in_array($key, ['payment_screenshot', 'payment_proof'], true)) return $includeProof && !empty($value);
        return is_scalar($value) && $value !== '' && !(is_string($value) && is_array(json_decode($value, true)));
    }, ARRAY_FILTER_USE_BOTH);
}

function customerOrderPaymentMethod(\App\Models\Order $order): string
{
    $method = $order->payment_method;
    if (in_array($method, ['pay_by_wallet', 'purchase_wallet', 'customer_wallet', 'wallet'], true)) {
        return orderUiText('purchase_balance');
    }
    if ($method !== 'offline_payment') return orderUiLabel('methods', $method);

    $info = (array) $order->offlinePayments?->payment_info;
    $channel = $info['payment_channel'] ?? data_get($info, 'recipient_method_snapshot.channel');
    $name = $info['method_name'] ?? data_get($info, 'recipient_method_snapshot.name');
    $key = match (strtolower(trim((string) $channel))) {
        'wallet', 'electronic_wallet' => 'electronic_wallet',
        'instapay', 'insta_pay' => 'instapay',
        default => match (strtolower(trim(is_string($name) ? $name : ''))) {
            'instapay', 'insta pay', 'insta_pay' => 'instapay',
            'electronic wallet', 'electronic_wallet', 'wallet' => 'electronic_wallet',
            default => null,
        },
    };
    if ($key) return orderUiLabel('methods', $key);
    return is_string($name) && trim($name) !== '' ? translatePaymentText($name) : orderUiLabel('methods', $method);
}

function customerOrderPaymentProof(array $info): ?array
{
    $private = $info['private_retry_proof'] ?? null;
    if (is_string($private) && preg_match('~^customer-order-retries/[a-zA-Z0-9-]+\.enc$~D', $private)) {
        return ['disk' => 'local', 'path' => $private];
    }
    foreach (['payment_proof', 'payment_screenshot'] as $field) {
        $value = $info[$field] ?? null;
        $name = is_array($value) ? ($value['image_name'] ?? null) : $value;
        if (is_string($name) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*\.(?:jpe?g|png|webp|gif)$/iD', $name) && !str_contains($name, '..')) {
            $disk = is_array($value) && ($value['storage'] ?? null) === 's3' ? 's3' : 'public';
            return ['disk' => $disk, 'path' => 'offline-payment/order-proof/'.$name];
        }
    }
    return null;
}

function orderPaymentFieldValue(string $key, mixed $value): string
{
    if (in_array($key, ['amount', 'submitted_amount', 'expected_amount', 'transferred_amount', 'order_total', 'shipping_cost'], true) && is_numeric($value)) {
        return formatOrderMoney($value);
    }
    if (in_array($key, ['currency', 'currency_code'], true) && strtoupper((string) $value) === 'EGP') {
        return orderUiText('currency_egp');
    }
    return formatOrderPaymentInfoValue($value, '—');
}

if (!function_exists('getOrderSummary')) {
    function getOrderSummary(object $order): array
    {
        $sub_total = 0;
        $total_tax = $order['total_tax_amount'];
        $total_discount_on_product = 0;
        foreach ($order->details as $detail) {
            $sub_total += $detail->price * $detail->qty;
            $total_discount_on_product += $detail->discount;
        }
        $total_shipping_cost = $order['shipping_cost'];
        return [
            'subtotal' => $sub_total,
            'total_tax' => $total_tax,
            'total_discount_on_product' => $total_discount_on_product,
            'total_shipping_cost' => $total_shipping_cost,
        ];
    }
}

if (!function_exists('getUniqueId')) {
    function getUniqueId(): string
    {
        return rand(1000, 9999) . '-' . Str::random(5) . '-' . time();
    }
}


if (!function_exists('getOrderStatusList')) {
    function getOrderStatusList(): array
    {
        return [
            'pending',
            'confirmed',
            'processing',
            'out_for_delivery',
            'delivered',
            'returned',
            'failed',
            'canceled',
        ];
    }
}

if (!function_exists('formatOrderPaymentInfoValue')) {
    function formatOrderPaymentInfoValue(mixed $value, string $fallback = 'N/A'): string
    {
        if (is_array($value)) {
            $flattenedValue = collect($value)
                ->flatten()
                ->filter(fn($item) => is_scalar($item) && $item !== '')
                ->implode(', ');

            return $flattenedValue !== '' ? (string) $flattenedValue : $fallback;
        }

        if (is_null($value) || $value === '') {
            return $fallback;
        }

        if (is_scalar($value)) {
            $value = (string) $value;
            $method = match (strtolower(trim($value))) {'wallet' => 'electronic_wallet', 'insta pay' => 'instapay', default => $value};
            return orderUiLabel('states', orderUiLabel('methods', $method));
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE) ?: $fallback;
    }
}

if (!function_exists('getOfflinePaymentProofUrl')) {
    function getOfflinePaymentProofUrl(mixed $value, array $paths = []): ?string
    {
        if (!is_array($value) || empty($value['image_name'])) {
            return null;
        }

        $paths = $paths ?: [
            'offline-payment/order-proof',
            'offline-payment/activation-invoice-proof',
            'offline-payment/customer-package-proof',
            'seller-package/payment-proof',
            'seller-insurance/payment-proof',
        ];

        foreach ($paths as $path) {
            $storage = storageLink(trim($path, '/'), $value['image_name'], $value['storage'] ?? 'public');
            $url = is_array($storage) ? ($storage['path'] ?? null) : $storage;

            if ($url) {
                return $url;
            }
        }

        return null;
    }
}

if (!function_exists('translatePaymentText')) {
    function translatePaymentText(mixed $text): string
    {
        if (!is_scalar($text)) {
            return '';
        }

        $text = trim((string) $text);
        if ($text === '') {
            return '';
        }

        $label = orderUiLabel('payment_fields', $text);
        if ($label !== $text) return $label;
        $methodLabel = orderUiLabel('methods', $text);
        if ($methodLabel !== $text || in_array(strtolower($text), ['electronic wallet', 'electronic_wallet'], true)) return $methodLabel;

        $knownKeys = [
            'manual transfer / auto payment form' => 'manual_transfer_auto_payment_form',
            'transfer the amount then submit sender number and payment screenshot.' => 'Transfer_the_amount_then_submit_sender_number_and_payment_screenshot.',
            'sender wallet / phone number' => 'Sender_wallet_/_phone_number',
            'sender wallet or phone' => 'sender_wallet_or_phone',
            'sender name' => 'sender_name',
            'payment screenshot' => 'payment_screenshot',
            'payment proof' => 'payment_proof',
            'instructions' => 'instructions',
            'wallet_number' => 'wallet_number',
            'instapay_account' => 'instapay_account',
            'account_holder_name' => 'account_holder_name',
        ];

        return translate($knownKeys[strtolower($text)] ?? $text);
    }
}

if (!function_exists('offlinePaymentMethodDisplayName')) {
    function offlinePaymentMethodDisplayName(mixed $method): string
    {
        $channel = is_array($method) ? ($method['payment_channel'] ?? 'other') : ($method->payment_channel ?? 'other');
        $name = is_array($method) ? ($method['method_name'] ?? '') : ($method->method_name ?? '');
        $arabic = in_array(app()->getLocale(), ['ar', 'sa'], true);

        return match ($channel) {
            'wallet' => $arabic ? 'محفظة إلكترونية' : 'Electronic Wallet',
            'instapay' => $arabic ? 'إنستا باي' : 'InstaPay',
            default => translatePaymentText($name),
        };
    }
}

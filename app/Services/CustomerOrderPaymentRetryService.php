<?php

namespace App\Services;

use App\Models\OfflinePayments;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerOrderPaymentRetryService
{
    public function submit(int $customerId, int $orderId, string $key, string $reference, string $proof, array $sender = []): bool
    {
        return DB::transaction(function () use ($customerId, $orderId, $key, $reference, $proof, $sender) {
            User::lockForUpdate()->findOrFail($customerId);
            $order = Order::where('customer_id', $customerId)->where('is_guest', 0)->lockForUpdate()->findOrFail($orderId);
            $eligible = fn (Order $part) => $part->customer_checkout_operation_id && $part->payment_status !== 'paid'
                && $part->payment_method === 'offline_payment' && $part->activation_status === 'offline_payment_rejected'
                && !in_array($part->order_status, ['canceled', 'failed', 'returned', 'delivered'], true);
            $payment = OfflinePayments::where('order_id', $orderId)->lockForUpdate()->firstOrFail();
            if ((($payment->payment_info ?: [])['retry_key'] ?? null) === $key) return false;
            if (!$eligible($order)) {
                throw ValidationException::withMessages(['payment' => 'لا يمكن إعادة تقديم إثبات الدفع لهذا الطلب حاليًا.']);
            }
            // One transfer paid the whole checkout: the new proof replaces the rejected one on every vendor part.
            $partIds = app(CustomerOrderGroupService::class)->siblings($order)->pluck('id');
            $parts = Order::whereIn('id', $partIds)->where('customer_id', $customerId)->lockForUpdate()->get()->filter($eligible);
            foreach ($parts as $part) {
                $partPayment = (int) $part->id === (int) $orderId ? $payment : OfflinePayments::where('order_id', $part->id)->lockForUpdate()->first();
                if (!$partPayment) continue;
                $info = $partPayment->payment_info ?: [];
                // Preserve every rejected proof and reference for the financial audit.
                $history = $info['retry_history'] ?? [];
                $previous = $info;
                unset($previous['retry_history']);
                $history[] = ['information' => $previous, 'replaced_at' => now()->toIso8601String()];
                $info['retry_history'] = $history;
                $info['retry_key'] = $key;
                foreach ($sender as $name => $value) $info[$name] = $value;
                $info['transferred_amount'] = (string) $part->order_amount;
                $info['payment_reference'] = $reference;
                $info['private_retry_proof'] = $proof;
                $partPayment->update(['payment_info' => $info]);
                $part->update(['activation_status' => 'offline_payment_pending_review']);
            }
            app(CustomerPurchaseEligibilityService::class)->reevaluateCustomer($customerId);
            return true;
        }, 3);
    }
}

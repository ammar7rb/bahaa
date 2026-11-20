<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrderPaymentSummaryService
{
    public function forCustomerDetails(Order $order): array
    {
        $lineAmount = $order->details->sum(fn ($line) => $line->refundRequest->where('status', 'refunded')->max('amount') ?? 0);
        $completedRefund = (float) $lineAmount;
        $pendingRefund = $order->details->contains(fn ($line) => $line->refundRequest->whereIn('status', ['pending', 'approved'])->isNotEmpty());
        // Older flows have their own payment records. Use the largest recorded total if legacy records overlap.
        foreach ([['order_refund_ledgers', 'purchase_amount', 'available', 'held'], ['order_admin_purchase_refunds', 'amount', 'completed', ['scheduled', 'customer_requested', 'wallet_approved']],
            ['order_insurances', 'order_amount', 'completed', 'scheduled', 'purchase_refund_status']] as $record) {
            [$table, $amount, $status, $pendingStatus] = $record;
            $statusColumn = $record[4] ?? 'status';
            if (Schema::hasColumn($table, $statusColumn)) {
                $refund = DB::table($table)->where('order_id', $order->id);
                $completedRefund = max($completedRefund, (float) (clone $refund)->where($statusColumn, $status)->sum($amount));
                $pendingRefund = $pendingRefund || $refund->whereIn($statusColumn, (array) $pendingStatus)->where($amount, '>', 0)->exists();
            }
        }

        $reviewStatus = $order->customer_initial_payment_review_status;
        $status = match (true) {
            $completedRefund > 0 => round($completedRefund, 2) >= round((float) $order->order_amount, 2) ? 'refunded' : 'partially_refunded',
            $reviewStatus === 'rejected' || $order->activation_status === 'offline_payment_rejected' => 'payment_rejected',
            $reviewStatus === 'pending' || ($order->payment_status !== 'paid' && $order->payment_method === 'offline_payment' && $order->offlinePayments) => 'payment_review',
            $order->payment_status === 'paid' => 'paid',
            $order->payment_method === 'cash_on_delivery' => 'cash_on_delivery',
            default => 'unpaid',
        };
        return ['status' => $status, 'refunded_amount' => $completedRefund, 'refund_pending' => $pendingRefund];
    }

    public function forOrder(Order $order): array
    {
        // Only the sales order is payable here. Legacy invoices and deposits
        // remain financial history and must never change its payment state.
        $paid = $order->payment_status === 'paid'
            && (!$order->customer_initial_payment_review_status || $order->customer_initial_payment_review_status === 'approved');
        $edit = $order->edited_status == 1 ? $order->latestEditHistory : null;
        $editUnpaid = $edit && $edit->order_due_payment_status === 'unpaid' && (float) $edit->order_due_amount > 0;
        $lines = [[
            'label' => 'payment_status',
            'status' => $paid ? 'payment_stage_paid' : 'payment_stage_unpaid',
            'tone' => $paid ? 'success' : 'warning',
            'amount' => null,
        ]];
        if ($editUnpaid) {
            $lines[] = ['label' => 'due', 'status' => 'payment_stage_unpaid', 'tone' => 'warning', 'amount' => (float) $edit->order_due_amount];
        }
        return ['lines' => $lines, 'incomplete' => !$paid || $editUnpaid,
            'edit_due_amount' => $editUnpaid ? (float) $edit->order_due_amount : 0];
    }
}

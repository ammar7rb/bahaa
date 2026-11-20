<?php

namespace App\Services;

use App\Models\Order;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Check competing refund ledgers while the caller holds the order row lock. */
class OrderRefundBoundary
{
    public function accountRefundBlockReason(Order $order): ?string
    {
        if ($order->is_guest || !$order->customer_id) {
            return 'رد هذا الطلب يدوي فقط للمرسل الأصلي مع رقم مرجع التحويل.';
        }
        if (Schema::hasTable('refund_requests') && DB::table('refund_requests')->where('order_id', $order->id)
            ->whereNotIn('status', ['rejected', 'denied'])->lockForUpdate()->first(['id'])) {
            return 'يوجد رد قائم لأحد بنود هذا الطلب. راجعه قبل إنشاء أو صرف رد شامل.';
        }
        return null;
    }

    public function assertAccountRefundAllowed(Order $order): void
    {
        if ($reason = $this->accountRefundBlockReason($order)) {
            throw new DomainException($reason);
        }
    }

    public function assertNoOrderWideRefund(Order $order): void
    {
        $conflictMessage = 'يوجد مسار استرداد آخر للطلب؛ راجعه لمنع رد المبلغ مرتين.';
        foreach (['order_admin_purchase_refunds', 'order_refund_ledgers'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('order_id', $order->id)
                ->where('status', '!=', 'rejected')->lockForUpdate()->first(['id'])) {
                throw new DomainException($conflictMessage);
            }
        }
        if (Schema::hasColumn('order_insurances', 'purchase_refund_status') && DB::table('order_insurances')->where('order_id', $order->id)
            ->whereIn('purchase_refund_status', ['scheduled', 'completed'])->lockForUpdate()->first(['id'])) {
            throw new DomainException($conflictMessage);
        }
        if (Schema::hasTable('order_cancellation_settlements') && DB::table('order_cancellation_settlements')
            ->where('operation_key', 'customer:'.$order->id)->lockForUpdate()->first(['id'])) {
            throw new DomainException($conflictMessage);
        }
    }
}

<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\OrderShippingProof;
use App\Models\SellerSettlement;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's rule (2026-11-27): the vendor's dues countdown runs from delivery as usual. When the due
 * date comes the administration checks the delivery proof (or its absence), contacts whoever it
 * needs, and approves the payout by hand on the order page. The administration also hears when a
 * vendor uploads a proof, and can approve or reject the proof itself at any time.
 */
class DeliveryProofApprovalService
{
    public function hasDeliveryProof(int $orderId): bool
    {
        return Schema::hasTable('order_shipping_proofs')
            && OrderShippingProof::query()->where('order_id', $orderId)->where('shipping_status', 'delivered')->exists();
    }

    /** The administration hears about a new proof, with a link to the order. */
    public function notifyAdministration(OrderShippingProof $proof): void
    {
        AdminNotificationInbox::recordVendorAlert('admin-order:'.$proof->order_id.':delivery-proof:'.$proof->id, [
            'sent_by' => 'seller', 'sent_to' => 'admin', 'seller_id' => $proof->seller_id,
            'title' => 'التاجر أكد التسليم ورفع إثبات',
            'description' => 'طلب #'.$proof->order_id.' — التاجر رفع إثبات التسليم. تقدر تراجعه من صفحة الطلب.',
            'notification_count' => 1, 'status' => 1,
        ]);
    }

    /** Due date reached: one alert per settlement asking the administration to review and pay out. */
    public function notifyDue(SellerSettlement $settlement): void
    {
        $proof = $this->hasDeliveryProof((int) $settlement->order_id)
            ? 'التاجر رافع إثبات تسليم' : 'مفيش إثبات تسليم من التاجر';
        AdminNotificationInbox::recordVendorAlert('admin-order:'.$settlement->order_id.':settlement-due:'.$settlement->id, [
            'sent_by' => 'seller', 'sent_to' => 'admin', 'seller_id' => $settlement->seller_id,
            'title' => 'ميعاد مستحقات التاجر جه — راجع واعتمد الصرف',
            'description' => 'طلب #'.$settlement->order_id.' — '.$proof.'. راجع وتواصل لو محتاج، واعتمد صرف المستحقات من صفحة الطلب.',
            'notification_count' => 1, 'status' => 1,
        ]);
    }

    /** A rejected proof tells the vendor why. */
    public function reviewed(OrderShippingProof $proof): void
    {
        if ($proof->shipping_status !== 'delivered' || $proof->review_status !== 'rejected' || !Schema::hasTable('notifications')) return;
        // Written without "#<order>" on purpose: the vendor inbox folds "#id" notices into the order alert.
        Notification::create(['sent_by' => 'admin', 'sent_to' => 'seller', 'seller_id' => $proof->seller_id,
            'title' => 'إثبات التسليم', 'description' => 'إثبات التسليم للطلب رقم '.$proof->order_id.' اترفض'
                .($proof->review_note ? ': '.$proof->review_note : '').'. راسل الإدارة بإثبات أوضح.',
            'notification_count' => 1, 'status' => 1]);
        VendorInboxService::forget((int) $proof->seller_id);
    }
}

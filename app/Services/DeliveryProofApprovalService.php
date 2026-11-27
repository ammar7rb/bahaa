<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderShippingProof;
use App\Models\SellerSettlement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's rule (2026-11-27): when a vendor delivers an order with a proof of delivery, the
 * administration is told and reviews the proof on the order page. The vendor's dues are held
 * without a date until the proof is approved; the payout countdown starts at the approval.
 */
class DeliveryProofApprovalService
{
    /** A delivered proof that is not approved yet keeps the dues waiting. */
    public function awaitingApproval(int $orderId): bool
    {
        return Schema::hasTable('order_shipping_proofs') && OrderShippingProof::query()
            ->where('order_id', $orderId)->where('shipping_status', 'delivered')
            ->where(fn ($q) => $q->whereNull('review_status')->orWhere('review_status', '!=', 'approved'))->exists();
    }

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
            'title' => 'التاجر أكد التسليم — راجع الإثبات',
            'description' => 'طلب #'.$proof->order_id.' — التاجر رفع إثبات التسليم. اعتمده من صفحة الطلب عشان يبدأ عدّ مستحقاته.',
            'notification_count' => 1, 'status' => 1,
        ]);
    }

    /**
     * Approving starts the dues countdown from now (or keeps a later date the administration
     * already set). Rejecting keeps the dues waiting and tells the vendor why.
     */
    public function reviewed(OrderShippingProof $proof): void
    {
        if ($proof->shipping_status !== 'delivered') return;
        if ($proof->review_status === 'rejected') {
            $this->tellVendor($proof->seller_id, 'إثبات التسليم للطلب رقم '.$proof->order_id.' اترفض'
                .($proof->review_note ? ': '.$proof->review_note : '').'. راسل الإدارة بإثبات أوضح؛ مستحقات الطلب هتفضل معلّقة لحد الاعتماد.');
            return;
        }
        if ($proof->review_status !== 'approved' || $this->awaitingApproval((int) $proof->order_id) || !Schema::hasTable('seller_settlements')) return;

        DB::transaction(function () use ($proof) {
            $settlement = SellerSettlement::query()->where('order_id', $proof->order_id)->lockForUpdate()->first();
            if (!$settlement || $settlement->status !== SellerSettlement::STATUS_HELD || !data_get($settlement->metadata, 'awaiting_delivery_proof')) return;
            $settlements = app(SellerSettlementService::class);
            $approvedAt = now();
            $dueAt = $settlements->calculateDueAt($approvedAt->copy());
            $adminDate = data_get($settlement->metadata, 'administration_due_at');
            if ($adminDate && Carbon::parse($adminDate)->gt($dueAt)) $dueAt = Carbon::parse($adminDate);
            $settlement->forceFill([
                'due_at' => $dueAt, 'dispute_until' => $dueAt,
                'metadata' => array_merge($settlement->metadata ?? [], [
                    'awaiting_delivery_proof' => false,
                    'delivery_proof_approved_at' => $approvedAt->toIso8601String(),
                    'delivery_proof_id' => $proof->id,
                ]),
            ])->save();
            Order::query()->whereKey($proof->order_id)->update(['sales_settlement_due_at' => $dueAt]);
            DB::afterCommit(fn () => $this->tellVendor($proof->seller_id, 'الإدارة اعتمدت إثبات التسليم للطلب رقم '.$proof->order_id
                .'. مستحقات الطلب هتكون متاحة يوم '.$dueAt->format('Y/m/d').'.'));
        });
    }

    private function tellVendor(int $sellerId, string $message): void
    {
        if (!Schema::hasTable('notifications')) return;
        // Written without "#<order>" on purpose: the vendor inbox folds "#id" notices into the order alert.
        Notification::create(['sent_by' => 'admin', 'sent_to' => 'seller', 'seller_id' => $sellerId,
            'title' => 'إثبات التسليم', 'description' => $message, 'notification_count' => 1, 'status' => 1]);
        VendorInboxService::forget($sellerId);
    }
}

<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\SupportTicketConv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CustomerCommunicationService
{
    public function notifications(int $customerId)
    {
        return Notification::active()->forCustomer($customerId)
            ->where('sent_to', 'customer')->whereIn('sent_by', ['admin', 'system'])
            ->latest('id');
    }

    public function messages(int $customerId)
    {
        return SupportTicket::visibleToSubject()->where('customer_id', $customerId)
            ->with('latestConversation')->latest('updated_at')->latest('id');
    }

    public function unreadNotifications(int $customerId)
    {
        return $this->notifications($customerId)->whereDoesntHave('notificationSeenBy',
            fn ($query) => $query->where('user_id', $customerId));
    }

    public function unreadMessageCount(int $customerId): int
    {
        $ticketIds = $this->unreadNotifications($customerId)->where('customer_id', $customerId)
            ->where('customer_event_key', 'like', 'support-reply-%')->pluck('customer_event_key')
            ->map(fn ($key) => preg_match('/^support-reply-(\d+)-\d+$/', $key, $match) ? (int) $match[1] : null)
            ->filter()->unique()->values();
        return $this->messages($customerId)->whereIn('id', $ticketIds)
            ->whereHas('conversations', fn ($query) => $query->whereNotNull('admin_id')->where('admin_id', '>', 0))->count();
    }

    /** Marks the customer's own notifications as seen; returns the ids that were unread. */
    public function markNotificationsSeen(int $customerId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) return [];
        $unread = $this->unreadNotifications($customerId)->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($unread as $id) {
            \App\Models\NotificationSeen::updateOrInsert(['user_id' => $customerId, 'notification_id' => $id],
                ['created_at' => now(), 'updated_at' => now()]);
        }
        return $unread;
    }

    public function markSupportRepliesRead(SupportTicket $ticket, int $customerId): void
    {
        if ((int) $ticket->customer_id !== $customerId || $ticket->hidden_from_subject_at) return;
        // Only acknowledge replies actually loaded for this customer; a concurrent reply stays unread.
        $keys = $ticket->conversations->filter(fn ($reply) => $reply->admin_id)
            ->map(fn ($reply) => 'support-reply-'.$ticket->id.'-'.$reply->id);
        $ids = $this->notifications($customerId)->where('customer_id', $customerId)
            ->whereIn('customer_event_key', $keys)->pluck('id');
        foreach ($ids as $id) {
            \App\Models\NotificationSeen::updateOrInsert(['user_id' => $customerId, 'notification_id' => $id],
                ['created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function notificationItem(Notification $notice, int $customerId): array
    {
        $target = null;
        $url = null;
        $key = (string) $notice->getRawOriginal('customer_event_key');
        if (preg_match('/^initial-order-(\d+)-requirements$/', $key, $match)
            && Order::whereKey($match[1])->where('customer_id', $customerId)->where('is_guest', 0)->exists()) {
            $target = ['type' => 'subscription', 'id' => (int) $match[1]];
            $url = route('customer.subscription.index');
        } elseif (preg_match('/^order-status-(\d+)-/', $key, $match)
            && Order::whereKey($match[1])->where('customer_id', $customerId)->where('is_guest', 0)->exists()) {
            $target = ['type' => 'order', 'id' => (int) $match[1]];
            $url = route('account-order-details', ['id' => (int) $match[1]]);
            // Several updates of one order can arrive within a minute (e.g. "preparing" then
            // "canceled"). Label which one is the order's current status and which is history.
            $latestId = $this->latestOrderStatusNoticeId($customerId, (int) $match[1]);
            $status = trim((string) preg_replace('/^حالة طلبك(?: الآن)?:\s*/u', '', (string) $notice->description));
            $description = $latestId === (int) $notice->id
                ? 'حالة طلبك الآن: '.$status
                : 'تحديث سابق: '.$status.' — تغيّرت حالة الطلب بعدها، راجع آخر تحديث بالأعلى.';
            return ['id' => $notice->id, 'title' => $notice->title, 'description' => $description,
                'created_at' => $notice->created_at?->toIso8601String(), 'target' => $target, 'url' => $url,
                'current' => $latestId === (int) $notice->id, 'open_url' => $this->openUrl($notice)];
        } elseif (preg_match('/^order-refund-(\d+)-/', $key, $match)
            && Order::whereKey($match[1])->where('customer_id', $customerId)->where('is_guest', 0)->exists()) {
            $target = ['type' => 'order', 'id' => (int) $match[1]];
            $url = route('account-order-details', ['id' => (int) $match[1]]);
        } elseif (preg_match('/^support-reply-(\d+)-/', $key, $match)
            && SupportTicket::visibleToSubject()->whereKey($match[1])->where('customer_id', $customerId)->exists()) {
            $target = ['type' => 'message', 'id' => (int) $match[1]];
            $url = route('support-ticket.index', $match[1]);
        }
        // The "order waits for a package" notice has one shortcut: the packages page.
        $actions = ($target['type'] ?? null) === 'subscription' ? [
            ['label' => 'الباقات', 'url' => route('customer.subscription.index'), 'style' => 'primary', 'icon' => 'bi-box-seam'],
        ] : [];
        return ['id' => $notice->id, 'title' => $notice->title, 'description' => $notice->description,
            'created_at' => $notice->created_at?->toIso8601String(), 'target' => $target, 'url' => $url, 'actions' => $actions,
            'open_url' => $this->openUrl($notice)];
    }

    /** The website page that shows one notification in full (and marks it seen). */
    private function openUrl(Notification $notice): ?string
    {
        return $notice->id && \Illuminate\Support\Facades\Route::has('customer.notifications.show')
            ? route('customer.notifications.show', $notice->id) : null;
    }

    /** @var array<string, int|null> */
    private array $latestOrderNotice = [];

    private function latestOrderStatusNoticeId(int $customerId, int $orderId): ?int
    {
        $cacheKey = $customerId.':'.$orderId;
        if (!array_key_exists($cacheKey, $this->latestOrderNotice)) {
            $this->latestOrderNotice[$cacheKey] = $this->notifications($customerId)->where('customer_id', $customerId)
                ->where('customer_event_key', 'like', 'order-status-'.$orderId.'-%')->max('id');
        }
        return $this->latestOrderNotice[$cacheKey] !== null ? (int) $this->latestOrderNotice[$cacheKey] : null;
    }

    public function messageItem(SupportTicket $ticket): array
    {
        $latest = $ticket->latestConversation;
        return ['id' => $ticket->id, 'title' => $ticket->subject, 'status' => $ticket->status, 'purpose' => $ticket->purpose,
            'description' => Str::limit($latest?->admin_message ?: ($latest?->customer_message ?: $ticket->description), 180),
            'created_at' => $ticket->updated_at?->toIso8601String(),
            'target' => ['type' => 'message', 'id' => $ticket->id],
            'url' => route('support-ticket.index', $ticket->id)];
    }

    public function recordOrderStatus(object|array $order): void
    {
        $customerId = (int) data_get($order, 'customer_id');
        $orderId = (int) data_get($order, 'id');
        $orderStatus = (string) data_get($order, 'order_status');
        if (data_get($order, 'is_guest') || !$customerId || !$orderId) return;
        // A vendor's cancellation or a redirect to another vendor is handled by the administration; the customer is never told.
        if ($this->silentForCustomer($order)) return;
        $labels = ['pending' => 'قيد مراجعة الإدارة', 'confirmed' => 'تم تأكيد الطلب وإرساله للتاجر', 'processing' => 'تم قبول الطلب وجارٍ تجهيزه',
            'out_for_delivery' => 'في الطريق للتسليم', 'delivered' => 'تم التسليم', 'returned' => 'تم الإرجاع',
            'failed' => 'تعذر التسليم', 'canceled' => 'ملغي'];
        $status = $labels[$orderStatus] ?? $orderStatus;
        $version = hash('sha256', (string) data_get($order, 'updated_at').'|'.$orderStatus);
        $this->record($customerId, 'order-status-'.$orderId.'-'.$version,
            'تحديث الطلب #'.$this->customerNumber($order), 'حالة طلبك: '.$status);
    }

    /**
     * True for updates the customer must not receive: a vendor's cancellation, and the early steps of a part
     * the administration redirected to another vendor (for the customer it is the same order, still being prepared).
     */
    public function silentForCustomer(object|array $order): bool
    {
        if ($this->canceledByVendor($order)) return true;
        // While the administration forces the visible status, the vendor's own steps stay quiet.
        if ($this->hasForcedStatus((int) data_get($order, 'id'), (string) data_get($order, 'order_status'))) return true;
        return in_array((string) data_get($order, 'order_status'), ['pending', 'confirmed', 'processing', 'canceled'], true)
            && $this->isRedirectedPart((int) data_get($order, 'id'));
    }

    private function hasForcedStatus(int $orderId, string $realStatus): bool
    {
        return $orderId > 0 && !in_array($realStatus, CustomerStatusOverrideService::FINAL, true)
            && isset(app(CustomerStatusOverrideService::class)->activeFor([$orderId])[$orderId]);
    }

    /** The one notice sent when the administration changes the status the customer sees. */
    public function recordForcedStatus(int $customerId, int $orderId, int $eventId, string $text): void
    {
        // Same key family as status updates so the feed labels the latest one as current.
        $this->record($customerId, 'order-status-'.$orderId.'-admin-'.$eventId, 'تحديث الطلب #'.$orderId, $text);
    }

    private function isRedirectedPart(int $orderId): bool
    {
        return $orderId > 0 && Schema::hasTable('order_reassignment_transfers')
            && DB::table('order_reassignment_transfers')->where('target_order_id', $orderId)->exists();
    }

    /** The number the customer knows: a redirected part carries the checkout's first order number. */
    private function customerNumber(object|array $order): int
    {
        $orderId = (int) data_get($order, 'id');
        $group = (string) data_get($order, 'order_group_id');
        if (!$this->isRedirectedPart($orderId) || $group === '' || $group === CustomerOrderGroupService::LEGACY_GROUP) return $orderId;
        return (int) (Order::query()->where('order_group_id', $group)->where('customer_id', (int) data_get($order, 'customer_id'))->min('id') ?: $orderId);
    }

    /**
     * True when the order was canceled by its vendor (or by the system on the vendor's behalf), not by
     * the customer or the administration. Such a cancellation never reaches the customer.
     */
    public function canceledByVendor(object|array $order): bool
    {
        if ((string) data_get($order, 'order_status') !== 'canceled') return false;
        $actor = \Illuminate\Support\Facades\Schema::hasTable('order_logistics_events')
            ? DB::table('order_logistics_events')->where('order_id', (int) data_get($order, 'id'))->where('order_status', 'canceled')
                ->orderByDesc('id')->value('actor_type') : null;
        if (in_array($actor, ['customer', 'admin'], true)) return false;
        if ($actor !== null) return true;
        // No cancellation record yet (some vendor screens notify before recording): decide by who is acting now.
        $request = request();
        return auth('seller')->check() || ($request && $request->seller instanceof \App\Models\Seller);
    }

    /**
     * Milestones that do not change the order status column (order received, payment
     * accepted, order ready for shipping) still reach the customer, once each.
     */
    /** A completed refund for an order, shown in the customer's notifications. */
    public function recordRefund(int $customerId, int $orderId, int|string $refundId, float $amount, ?string $method = null): void
    {
        if ($amount <= 0 || !$customerId || !Order::whereKey($orderId)->where('customer_id', $customerId)->where('is_guest', 0)->exists()) return;
        $destination = in_array($method, ['purchase_wallet', 'customer_wallet'], true) ? ' في رصيد محفظتك' : '';
        $this->record($customerId, 'order-refund-'.$orderId.'-'.$refundId, 'استرداد مبلغ الطلب #'.$orderId,
            'تم رد '.number_format($amount, 2).' ج.م'.$destination.' عن طلبك #'.$orderId.'.');
    }

    public function recordOrderStage(object|array $order, string $stage): void
    {
        $customerId = (int) data_get($order, 'customer_id');
        $orderId = (int) data_get($order, 'id');
        if (data_get($order, 'is_guest') || !$customerId || !$orderId) return;
        if (in_array($stage, ['placed', 'payment_accepted'], true)) {
            // A checkout split between vendors is one order for the customer: one notice, under its first number.
            $group = (string) data_get($order, 'order_group_id', '');
            if ($group !== '' && $group !== CustomerOrderGroupService::LEGACY_GROUP) {
                $orderId = (int) (DB::table('orders')->where('order_group_id', $group)->where('customer_id', $customerId)->min('id') ?: $orderId);
            }
        }
        $text = [
            'placed' => 'تم استلام طلبك، وهو الآن قيد مراجعة الإدارة. سنبلغك بكل خطوة.',
            'payment_accepted' => 'تم قبول الدفع، وجارٍ معالجة طلبك.',
            'ready' => 'طلبك جاهز وسيتم تسليمه للشحن قريبًا.',
        ][$stage] ?? null;
        if (!$text) return;
        if ($stage === 'ready' && $this->hasForcedStatus((int) data_get($order, 'id'), (string) data_get($order, 'order_status'))) return;
        // Same key family as status updates so the feed labels the latest one as current.
        $this->record($customerId, 'order-status-'.$orderId.'-stage-'.$stage, 'تحديث الطلب #'.$orderId, 'حالة طلبك: '.$text);
    }

    public function recordSupportReply(SupportTicketConv $reply): void
    {
        if (!$reply->admin_id) return;
        $ticket = SupportTicket::visibleToSubject()->find($reply->support_ticket_id);
        if (!$ticket || !$ticket->customer_id) return;
        $this->record((int) $ticket->customer_id, 'support-reply-'.$ticket->id.'-'.$reply->id,
            'رد الإدارة: '.$ticket->subject, Str::limit($reply->admin_message ?: 'أرسلت الإدارة مرفقاً في المحادثة.', 180));
    }

    private function record(int $customerId, string $key, string $title, string $description): void
    {
        // Reuse the existing customer event ledger; no financial data or schema is changed.
        if (!Schema::hasColumn('notifications', 'customer_event_key')) return;
        DB::table('notifications')->insertOrIgnore(['customer_id' => $customerId, 'customer_event_key' => $key,
            'sent_by' => 'system', 'sent_to' => 'customer', 'title' => $title, 'description' => $description,
            'image' => '', 'status' => 1, 'notification_count' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
}

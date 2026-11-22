<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\NotificationSeen;
use App\Models\Order;
use App\Models\Seller;
use App\Models\VendorSupportMessage;
use App\Models\VendorSupportThread;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reading an alert never mutates the order's operational/payment status. */
class VendorInboxService
{
    private const WAITING_ORDER_STATES = ['pending', 'confirmed'];
    private const WAITING_PORTION_STATES = ['locked', 'pending_vendor', 'available'];

    public function protectNotification(Seller $seller, Notification $notification): Notification
    {
        SellerSettlementService::localizeNotice($notification, app()->getLocale());
        if (preg_match('/#(\d+)/', (string) $notification->description, $match)) {
            $order = $this->orders($seller)->with('sellerOrderInsurance')->whereKey((int) $match[1])->first();
            if ($order && app(VendorFulfillmentEligibilityService::class)->hasRestrictions($order)) {
                $summary = app(VendorFulfillmentEligibilityService::class)->summary($order);
                $notification->title = $summary['pending_on_vendor_side'] ? $summary['pending_label'] : 'طلب تنفيذ محول إليك';
                $notification->description = '#'.$order->id.' — '.VendorFulfillmentEligibilityService::MESSAGE;
                $notification->image = null;
            } elseif ($order && !app(SellerOrderVisibilityService::class)->canSellerView($order)) {
                $notification->title = translate('order_received');
                $notification->description = '***'.substr((string) $order->id, -3).' — '.translate('details_hidden_until_insurance_is_paid');
                $notification->image = null;
            }
        }
        if (orderUiText('currency_egp') !== 'EGP' && $notification->description) {
            $notification->description = preg_replace('/\bEGP\b/u', orderUiText('currency_egp'), $notification->description);
        }
        return $notification;
    }
    /** Picture and the vendor's amount for an order alert; hidden products show no picture. */
    private function orderPreviewMedia(Order $order, ?array $eligibility, bool $locked): array
    {
        try {
            $hidden = $locked || ($eligibility['details_locked'] ?? false);
            $image = null;
            if (!$hidden) {
                $line = \App\Models\OrderDetail::with('productAllStatus')->where('order_id', $order->id)->orderBy('id')->first();
                $image = $line?->productAllStatus ? getStorageImages(path: $line->productAllStatus->thumbnail_full_url, type: 'product') : null;
            }
            $pricing = \App\Models\OrderVendorPricing::where('order_id', $order->id)->first();
            // Same figure as the vendor order card: goods due + shipping due.
            $shipping = (float) ($order->seller_shipping_allocation ?? 0);
            if ($eligibility && ($eligibility['details_locked'] ?? false)) {
                $amount = (float) $eligibility['restricted_amount'];
            } elseif ($pricing) {
                $amount = (float) $pricing->procurement_amount + $shipping;
            } else {
                $amount = $eligibility ? (float) $eligibility['accessible_amount'] + (($eligibility['partially_locked'] ?? false) ? (float) $eligibility['restricted_amount'] : 0) : 0.0;
            }
            if ($amount <= 0) {
                $amount = (float) \App\Models\OrderDetail::where('order_id', $order->id)->selectRaw('COALESCE(SUM(price * qty - discount), 0) as total')->value('total') + $shipping;
            }
            $amount = $amount > 0 ? $amount : null;
            return ['image' => $image, 'amount' => $amount, 'items_count' => (int) \App\Models\OrderDetail::where('order_id', $order->id)->sum('qty')];
        } catch (\Throwable $exception) {
            report($exception);
            return [];
        }
    }

    public function notifications(Seller $seller)
    {
        return Notification::query()->active()->where('sent_to', 'seller')
            ->where('created_at', '>=', $seller->created_at)
            ->where(fn ($q) => $q->whereNull('seller_id')->orWhere('seller_id', $seller->id));
    }

    public function messages(Seller $seller)
    {
        // Support is its own channel. Activation tickets never enter this inbox.
        return VendorSupportMessage::query()
            ->whereHas('thread', fn ($q) => $q->where('seller_id', $seller->id));
    }

    public function orders(Seller $seller)
    {
        return Order::query()->sellerAccessible()->where(['seller_id' => $seller->id, 'seller_is' => 'seller']);
    }

    public function countNewOrders(Seller $seller): int
    {
        $orders = $this->orders($seller)->where('checked', 0)->whereIn('order_status', self::WAITING_ORDER_STATES);
        if (Schema::hasTable('vendor_fulfillment_requests')) {
            $orders->where(function ($query) {
                $portions = fn ($portion) => $portion->selectRaw('1')->from('vendor_fulfillment_requests')
                    ->whereColumn('order_id', 'orders.id')->whereColumn('seller_id', 'orders.seller_id');
                $query->whereNotExists($portions)->orWhereExists(fn ($portion) => $portions($portion)
                    ->whereIn('status', self::WAITING_PORTION_STATES));
            });
        }
        return $orders->count();
    }

    public function snapshot(Seller $seller): array
    {
        $reads = DB::table('vendor_inbox_reads')->where('seller_id', $seller->id)->get();
        $readMessages = $reads->where('kind', 'support_message')->pluck('record_id')->all();
        $readOrders = $reads->where('kind', 'order_alert')->pluck('record_id')->all();
        $seenNotifications = NotificationSeen::where('seller_id', $seller->id)->pluck('notification_id')->all();
        $orders = $this->orders($seller)->with('sellerOrderInsurance')->select(['id', 'order_status', 'order_amount', 'seller_shipping_allocation', 'seller_restricted_access_token', 'created_at', 'seller_id', 'commerce_flow_version', 'commerce_flow_status', 'admin_order_review_status', 'post_purchase_status'])->latest('id')->get();
        $orderIds = $orders->pluck('id')->all();
        $notifications = $this->notifications($seller)->latest('id')->get();
        $orderNotifications = [];
        $general = [];
        foreach ($notifications as $notification) {
            $notification = $this->protectNotification($seller, $notification);
            if (preg_match('/#(\d+)/', (string) $notification->description, $match) && in_array((int) $match[1], $orderIds, true)) {
                $orderNotifications[(int) $match[1]][] = $notification;
                continue;
            }
            $general[] = ['kind' => 'notification', 'id' => $notification->id, 'title' => $notification->title,
                'body' => $notification->description, 'created_at' => $notification->created_at?->toIso8601String(),
                'unread' => !in_array($notification->id, $seenNotifications, true)];
        }
        $previewed = 0;
        foreach ($orders as $order) {
            $linked = $orderNotifications[$order->id] ?? [];
            // Existing notification acknowledgements are respected; orders with no
            // alert record receive a persisted acknowledgement of their own.
            $eligibility = app(VendorFulfillmentEligibilityService::class)->summary($order);
            $waiting = in_array($order->order_status, self::WAITING_ORDER_STATES, true)
                && (!$eligibility || collect($eligibility['portions'])->contains(fn ($portion) => in_array($portion['status'], self::WAITING_PORTION_STATES, true)));
            $unread = $waiting && ($linked ? collect($linked)->contains(fn ($n) => !in_array($n->id, $seenNotifications, true))
                : !in_array($order->id, $readOrders, true));
            $locked = !app(SellerOrderVisibilityService::class)->canSellerView($order);
            $reference = $locked ? app(OrderCommerceContractService::class)->restrictedAccessToken($order) : (string) $order->id;
            if (!$reference) continue;
            $general[] = ['kind' => 'order_alert', 'id' => $reference,
                'title' => ($eligibility['pending_on_vendor_side'] ?? false) ? 'طلبات معلقة من جهة التاجر' : translate('order_received'),
                'body' => ($eligibility['has_restrictions'] ?? false) ? VendorFulfillmentEligibilityService::MESSAGE : translate($locked ? 'vendor_order_waiting_for_administrative_release' : 'view_order'),
                'order_reference' => $locked ? '***'.substr((string) $order->id, -3) : (string) $order->id,
                // Order alerts start at administrative release, not customer checkout.
                'created_at' => $eligibility['forwarded_at'] ?? ($order->admin_order_reviewed_at ?? $order->created_at)?->toIso8601String(), 'unread' => $unread,
                'fulfillment_eligibility' => $eligibility,
                'action_url' => route('vendor.orders.details', $reference)] + ($previewed++ < 20 ? $this->orderPreviewMedia($order, $eligibility, $locked) : []);
        }
        $messages = $this->messages($seller)->with('thread')->latest('id')->get()->map(fn ($m) => [
            'kind' => 'message', 'id' => $m->id, 'thread_id' => $m->vendor_support_thread_id,
            'title' => $m->thread->subject, 'body' => $m->body, 'status' => $m->thread->status,
            'attachments' => [], 'created_at' => $m->created_at?->toIso8601String(),
            'unread' => !in_array($m->id, $readMessages, true),
        ])->values()->all();
        $threads = collect($messages)->groupBy('thread_id')->map(function ($items) {
            $latest = $items->first();
            return ['id' => $latest['thread_id'], 'title' => $latest['title'],
                'body' => $latest['body'], 'status' => $latest['status'], 'created_at' => $latest['created_at'],
                'unread_count' => $items->where('unread', true)->count(), 'message_count' => $items->count(),
                'action_url' => route('vendor.messages.thread', $latest['thread_id'])];
        })->values()->all();
        $general = collect($general)->sortByDesc('created_at')->values()->all();
        return ['subscription' => ['publishing_requires_subscription' => app(VendorAdvertisingAccessService::class)->requiresSubscription((int) $seller->id)], 'counts' => [
            'orders' => $orders->count(),
            'notifications' => collect($general)->where('unread', true)->count(),
            // Unread order alerts only; the app shows them behind their own button.
            'order_notifications' => collect($general)->where('kind', 'order_alert')->where('unread', true)->count(),
            // Unread alerts other than orders (the web header shows orders under their own button).
            'general_notifications' => collect($general)->where('kind', '!=', 'order_alert')->where('unread', true)->count(),
            'messages' => collect($messages)->where('unread', true)->count(),
        ], 'notifications' => $general, 'messages' => $messages, 'threads' => $threads];
    }

    /**
     * The panel layout and the 30-second counter poll render the inbox on every page.
     * A full snapshot evaluates every order, so the panel uses a short per-vendor cache;
     * any read or new vendor message clears it immediately.
     */
    public function cachedSnapshot(Seller $seller): array
    {
        $locale = orderUiText('currency_egp') === 'EGP' ? 'en' : 'ar';
        return \Illuminate\Support\Facades\Cache::remember(self::cacheKey($seller->id, $locale), 20, fn () => $this->snapshot($seller));
    }

    public static function forget(int $sellerId): void
    {
        foreach (['ar', 'en'] as $locale) \Illuminate\Support\Facades\Cache::forget(self::cacheKey($sellerId, $locale));
    }

    private static function cacheKey(int $sellerId, string $locale): string
    {
        return 'vendor-inbox-snapshot:'.$sellerId.':'.$locale;
    }

    public function read(Seller $seller, string $kind, string $id): void
    {
        if ($kind === 'notification') {
            $record = $this->notifications($seller)->whereKey($id)->firstOrFail();
            NotificationSeen::updateOrCreate(['seller_id' => $seller->id, 'notification_id' => $record->id], ['created_at' => now()]);
            self::forget((int) $seller->id);
            return;
        }
        if ($kind === 'message') {
            $recordId = $this->messages($seller)->whereKey($id)->firstOrFail()->id;
            $kind = 'support_message';
        } else {
            abort_unless($kind === 'order_alert', 404);
            $order = $this->orders($seller)->where(fn ($q) => ctype_digit($id) ? $q->whereKey($id) : $q->where('seller_restricted_access_token', $id))->firstOrFail();
            $recordId = $order->id;
            foreach ($this->notifications($seller)->get() as $notification) {
                if (preg_match('/#(\d+)/', (string) $notification->description, $match) && (int) $match[1] === $recordId) {
                    NotificationSeen::updateOrCreate(['seller_id' => $seller->id, 'notification_id' => $notification->id], ['created_at' => now()]);
                }
            }
        }
        DB::table('vendor_inbox_reads')->updateOrInsert(['seller_id' => $seller->id, 'kind' => $kind, 'record_id' => $recordId], ['created_at' => now(), 'updated_at' => now()]);
        self::forget((int) $seller->id);
    }

    /** Marks every notification/order alert currently listed for the vendor as read. */
    public function readAll(Seller $seller, ?array $snapshot = null): void
    {
        $snapshot ??= $this->snapshot($seller);
        $unread = collect($snapshot['notifications'] ?? [])->where('unread', true);
        if ($unread->isEmpty()) return;
        $now = now();
        foreach ($unread->where('kind', 'notification') as $item) {
            NotificationSeen::updateOrCreate(['seller_id' => $seller->id, 'notification_id' => $item['id']], ['created_at' => $now]);
        }
        $orderIds = [];
        foreach ($unread->where('kind', 'order_alert') as $item) {
            $order = $this->orders($seller)->where(fn ($q) => ctype_digit((string) $item['id']) ? $q->whereKey((int) $item['id']) : $q->where('seller_restricted_access_token', (string) $item['id']))->first(['id']);
            if (!$order) continue;
            $orderIds[] = (int) $order->id;
            DB::table('vendor_inbox_reads')->updateOrInsert(['seller_id' => $seller->id, 'kind' => 'order_alert', 'record_id' => $order->id], ['created_at' => $now, 'updated_at' => $now]);
        }
        if ($orderIds) {
            foreach ($this->notifications($seller)->get(['id', 'description']) as $notification) {
                if (preg_match('/#(\d+)/', (string) $notification->description, $match) && in_array((int) $match[1], $orderIds, true)) {
                    NotificationSeen::updateOrCreate(['seller_id' => $seller->id, 'notification_id' => $notification->id], ['created_at' => $now]);
                }
            }
        }
        self::forget((int) $seller->id);
    }

    public function markThreadRead(Seller $seller, int $id): void
    {
        $ids = VendorSupportMessage::where('vendor_support_thread_id', $id)
            ->whereHas('thread', fn ($q) => $q->where('seller_id', $seller->id))->pluck('id');
        $read = DB::table('vendor_inbox_reads')->where('seller_id', $seller->id)->where('kind', 'support_message')->whereIn('record_id', $ids)->pluck('record_id')->all();
        $new = $ids->diff($read);
        if ($new->isEmpty()) return;
        DB::table('vendor_inbox_reads')->insertOrIgnore($new->map(fn ($messageId) => ['seller_id' => $seller->id, 'kind' => 'support_message',
            'record_id' => $messageId, 'created_at' => now(), 'updated_at' => now()])->values()->all());
        self::forget((int) $seller->id);
    }

    public function thread(Seller $seller, int $id): array
    {
        $thread = VendorSupportThread::where('seller_id', $seller->id)->with('messages')->findOrFail($id);
        $reads = DB::table('vendor_inbox_reads')->where('seller_id', $seller->id)->where('kind', 'support_message')->pluck('record_id')->all();
        return ['id' => $thread->id, 'subject' => $thread->subject, 'status' => $thread->status,
            'messages' => $thread->messages->map(fn ($m) => ['kind' => 'message', 'id' => $m->id,
                'author' => (int) ($m->sender_seller_id ?? 0) > 0 ? 'seller' : 'admin',
                'body' => $m->body, 'created_at' => $m->created_at?->toIso8601String(),
                'unread' => !in_array($m->id, $reads, true)])->all()];
    }

    /**
     * Technical support is a single chat between the vendor and administration
     * (no tickets): the vendor's open general conversation, created on first use.
     */
    public function supportThread(Seller $seller): VendorSupportThread
    {
        return DB::transaction(function () use ($seller) {
            Seller::whereKey($seller->id)->lockForUpdate()->firstOrFail();
            $existing = VendorSupportThread::where('seller_id', $seller->id)
                ->where('created_by_admin_id', 0)->where('subject', self::SUPPORT_SUBJECT)
                ->where('status', 'open')->first();
            return $existing ?? VendorSupportThread::create([
                'seller_id' => $seller->id, 'created_by_admin_id' => 0,
                'subject' => self::SUPPORT_SUBJECT, 'status' => 'open',
            ]);
        });
    }

    public const SUPPORT_SUBJECT = 'الدعم الفني';

    public function reply(Seller $seller, int $id, string $body): array
    {
        return DB::transaction(function () use ($seller, $id, $body) {
            $thread = VendorSupportThread::where('seller_id', $seller->id)->lockForUpdate()->findOrFail($id);
            abort_unless($thread->status === 'open', 422);
            $thread->messages()->create([
                'admin_id' => 0,
                'sender_seller_id' => $seller->id,
                'body' => $body,
            ]);
            $thread->touch();
            DB::afterCommit(fn () => self::forget((int) $seller->id));

            return $this->thread($seller, $id);
        });
    }
}

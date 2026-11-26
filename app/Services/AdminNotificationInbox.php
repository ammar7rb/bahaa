<?php

namespace App\Services;

use App\Utils\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read existing events directly. Rendering and polling never insert notifications. */
class AdminNotificationInbox
{
    public const CATEGORIES = ['orders', 'order_payments', 'vendor_orders', 'vendor_products', 'vendor_deposits', 'customer_deposits', 'customer_withdrawals', 'medical', 'vendor_messages', 'customer_messages', 'support'];
    public const CHANNELS = [
        'payments' => ['order_payments', 'vendor_deposits', 'customer_deposits', 'customer_withdrawals'],
        'customer_orders' => ['orders', 'vendor_orders'],
        'products' => ['vendor_products'],
        'other' => ['medical'],
        // Every conversation (support, vendors, customers, contact form) has its own header menu.
        'messages' => ['vendor_messages', 'customer_messages', 'support'],
    ];

    public const WINDOW_DAYS = 14;

    public static function recordVendorAlert(string $key, array $attributes): void
    {
        if (Schema::hasColumn('notifications', 'customer_event_key')) {
            DB::table('notifications')->insertOrIgnore(['customer_event_key' => $key, 'image' => '',
                'created_at' => now(), 'updated_at' => now()] + $attributes);
        }
    }

    public function items(): \Illuminate\Support\Collection
    {
        abort_unless(auth('admin')->check(), 403);
        $items = collect();
        $since = now()->subDays(self::WINDOW_DAYS);
        $workspace = app(AdminWorkspaceService::class);
        if (Helpers::module_permission_check('people')) {
            foreach (['vendor' => 'seller_balance_deposits', 'customer' => 'customer_balance_deposits'] as $audience => $table) {
                if (!Schema::hasTable($table)) continue;
                $q = DB::table($table)->where('created_at', '>=', $since);
                if ($audience === 'vendor') $q->where(fn ($q) => $q->whereNull('metadata->wallet_target')->orWhere('metadata->wallet_target', '!=', 'insurance')->orWhereNotNull('metadata->insurance_retirement'));
                else $q->where('wallet_type', 'purchase');
                $rows = $q->get();
                $foreign = $audience === 'vendor' ? 'seller_id' : 'customer_id';
                $actors = DB::table($audience === 'vendor' ? 'sellers' : 'users')->whereIn('id', $rows->pluck($foreign)->unique())->get(['id','f_name','l_name'])->keyBy('id');
                foreach ($rows as $row) {
                    $actorId = $audience === 'vendor' ? $row->seller_id : $row->customer_id;
                    $actor = $actors->get($actorId);
                    // Each line is one deposit record; its reference and status tell repeated submissions apart.
                    $depositRef = AdministrativeReferenceService::format($audience === 'vendor' ? 'seller_balance_deposit' : 'customer_balance_deposit', (int) $row->id);
                    $items->push($this->item("deposit:$audience:$row->id", $audience.'_deposits', translate('inbox_'.$audience.'_deposits').' '.$depositRef.' — '.translate('deposit_status_'.$row->status), trim(($actor->f_name ?? '').' '.($actor->l_name ?? '')).' · '.translate($audience).' #'.$actorId, formatOrderMoney($row->amount, $row->currency_code).' · '.translate($row->status), $row->created_at, $workspace->paymentUrl($table, $row), 'credit-card'));
                }
            }
        }
        if (Helpers::module_permission_check('people') || Helpers::module_permission_check('catalog')) {
            // One item per inbound source message; admin replies cannot create an event.
            $sources = [
                ['contacts', 'contact', 'message', null, null],
                ['contact_conversation_messages', 'contact', 'body', 'contact_id', ['sender' => 'requester']],
                ['support_tickets', 'ticket', 'description', null, null],
                ['support_ticket_convs', 'ticket', 'customer_message', 'support_ticket_id', null],
                ['vendor_support_messages', 'vendor', 'body', 'vendor_support_thread_id', null],
                ['chattings', 'chat', 'message', 'user_id', ['admin_id' => 0, 'sent_by_customer' => 1]],
            ];
            $conversations = $workspace->conversations()->get()->keyBy(fn ($r) => "$r->kind:$r->id");
            $inquiries = Schema::hasTable('medical_device_inquiries') ? DB::table('medical_device_inquiries')->get()->keyBy('support_ticket_id') : collect();
            // Conversations the administration started (order page, customer account):
            // the opening text is ours, the customer's answers are what matters.
            $adminStarted = Schema::hasTable('support_tickets') && Schema::hasColumn('support_tickets', 'type')
                ? DB::table('support_tickets')->where('type', 'admin_message')->where('updated_at', '>=', $since)->pluck('id')->flip() : collect();
            foreach ($sources as [$table, $kind, $body, $foreign, $filters]) {
                if (!Schema::hasTable($table)) continue;
                $q = DB::table($table)->whereNotNull($body)->where('created_at', '>=', $since);
                if ($filters) $q->where($filters);
                if ($table === 'vendor_support_messages') $q->where(fn ($q) => $q->whereNull('admin_id')->orWhere('admin_id', 0));
                // Some channels store the initial message in both the parent and message table.
                if ($table === 'contact_conversation_messages') $q->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contacts as original')->whereColumn('original.id', 'contact_conversation_messages.contact_id')->whereColumn('original.message', 'contact_conversation_messages.body')->whereRaw("contact_conversation_messages.id = (SELECT MIN(first_message.id) FROM contact_conversation_messages first_message WHERE first_message.contact_id = original.id AND first_message.sender = 'requester')"));
                if ($table === 'support_ticket_convs') $q->whereNotExists(fn ($q) => $q->selectRaw('1')->from('support_tickets as original')->whereColumn('original.id', 'support_ticket_convs.support_ticket_id')->whereColumn('original.description', 'support_ticket_convs.customer_message')->whereRaw('support_ticket_convs.id = (SELECT MIN(first_message.id) FROM support_ticket_convs first_message WHERE first_message.support_ticket_id = original.id AND first_message.customer_message IS NOT NULL)'));
                foreach ($q->get() as $message) {
                    $id = $foreign ? $message->$foreign : $message->id;
                    if ($table === 'support_tickets' && $adminStarted->has($id)) continue;
                    $customerReply = $table === 'support_ticket_convs' && $adminStarted->has($id);
                    $conversation = $conversations->get("$kind:$id");
                    if (!$conversation) continue; // excludes activation conversations
                    $inquiry = $kind === 'ticket' ? $inquiries->get($id) : null;
                    if ($inquiry && !Helpers::module_permission_check('catalog')) continue;
                    if (!$inquiry && !Helpers::module_permission_check('people')) continue;
                    $category = $inquiry ? 'medical' : ($kind === 'contact' || $kind === 'ticket' ? 'support' : $conversation->audience.'_messages');
                    if (!$inquiry && $conversation->audience === 'vendor') $category = 'vendor_messages';
                    if ($customerReply) {
                        $items->push($this->item("$table:$message->id", 'customer_messages', 'رد العميل: '.($conversation->subject ?: translate('messages')),
                            $conversation->sender.' · '.translate('customer'), $message->$body, $message->created_at ?? $conversation->updated_at, $workspace->conversationUrl($conversation), 'comment'));
                        continue;
                    }
                    $url = $inquiry ? route('admin.operations.medical-devices.inquiry', $inquiry->id) : $workspace->conversationUrl($conversation);
                    $items->push($this->item("$table:$message->id", $category, $inquiry ? $inquiry->device_name.' #'.$inquiry->device_id : ($conversation->subject ?: translate('messages')), $conversation->sender.' · '.translate($conversation->audience).($inquiry ? ' #'.$inquiry->customer_id : ''), $message->$body, $message->created_at ?? $conversation->updated_at, $url, $inquiry ? 'stethoscope' : 'comment'));
                }
            }
        }
        $this->pushVendorAlerts($items);
        $this->pushOrders($items);
        $this->pushCustomerCancellations($items);
        $this->pushCustomerMoneyRequests($items);
        $read = Schema::hasTable('admin_notification_reads') ? DB::table('admin_notification_reads')->where('admin_id', auth('admin')->id())->pluck('event_key')->flip() : collect();
        return $items->unique('key')->map(fn ($item) => $item + ['unread' => !$read->has($item['key'])])->sortByDesc('time')->values();
    }

    /**
     * Alerts that vendors' actions write for the administration (fulfillment updates,
     * cancellations after acceptance, penalties, refunds due, product submissions and
     * price changes). They were stored but never surfaced in the admin bell.
     */
    private function pushVendorAlerts(\Illuminate\Support\Collection $items): void
    {
        $orders = Helpers::module_permission_check('orders');
        $catalog = Helpers::module_permission_check('catalog');
        if ((!$orders && !$catalog) || !Schema::hasColumn('notifications', 'customer_event_key')) return;
        $rows = DB::table('notifications')->where('sent_to', 'admin')->where('status', 1)
            ->where(function ($query) use ($catalog, $orders) {
                if ($catalog) {
                    $query->orWhere('customer_event_key', 'like', 'admin-product:%')
                        ->orWhere(fn ($legacy) => $legacy->whereNull('customer_event_key')
                            ->where('sent_by', 'seller')->where('title', 'منتج بانتظار مراجعة الإدارة'));
                }
                if ($orders) {
                    $query->orWhere('customer_event_key', 'like', 'admin-order:%')
                        ->orWhere('customer_event_key', 'like', 'vendor-fulfillment-%');
                }
            })
            ->where('created_at', '>=', now()->subDays(self::WINDOW_DAYS))->orderByDesc('id')->limit(300)
            ->get(['id', 'seller_id', 'title', 'description', 'created_at', 'customer_event_key']);
        if ($rows->isEmpty()) return;
        $sellers = DB::table('sellers')->whereIn('id', $rows->pluck('seller_id')->filter()->unique())->get(['id', 'f_name', 'l_name'])->keyBy('id');
        foreach ($rows as $row) {
            $key = (string) $row->customer_event_key;
            $productId = preg_match('/^admin-product:(\d+):/', $key, $match) ? (int) $match[1] : null;
            $orderId = preg_match('/^admin-order:(\d+):/', $key, $match) ? (int) $match[1] : null;
            if (!$key && preg_match('/ · المنتج #(\d+) · الإصدار \d+\z/u', $row->description, $match)) {
                $productId = (int) $match[1];
            }
            if (str_starts_with($key, 'vendor-fulfillment-')
                && preg_match('/^طلب #(\d+)، جزء #\d+ — /u', $row->description, $match)) {
                $orderId = (int) $match[1];
            }
            if (!$productId && !$orderId) continue;
            // Customer-side order alerts (e.g. paid without a package) sit with new orders, not vendor alerts.
            $category = $productId ? 'vendor_products' : (preg_match('/:(paid-without-package|ready-after-package)$/', $key) ? 'orders' : 'vendor_orders');
            if (($category === 'vendor_products' && !$catalog) || ($category !== 'vendor_products' && !$orders)) continue;
            $seller = $row->seller_id ? $sellers->get($row->seller_id) : null;
            $url = $productId ? route('admin.products.view', ['addedBy' => 'vendor', 'id' => $productId])
                : route('admin.orders.details', $orderId);
            $detail = $category === 'orders' ? translate('customer')
                : ($seller ? trim(($seller->f_name ?? '').' '.($seller->l_name ?? '')).' · '.translate('vendor').' #'.$row->seller_id : translate('vendor'));
            $items->push($this->item('admin-notice:'.$row->id, $category, (string) $row->title, $detail, $row->description, $row->created_at, $url, $productId ? 'box' : 'shopping-cart'));
        }
    }

    /** New orders and customer payment proofs for orders (last 14 days). */
    private function pushOrders(\Illuminate\Support\Collection $items): void
    {
        if (!Helpers::module_permission_check('orders') || !Schema::hasTable('orders')) return;
        $since = now()->subDays(self::WINDOW_DAYS);
        $orders = DB::table('orders')->where('created_at', '>=', $since)->orderByDesc('id')->limit(200)
            ->get(['id', 'order_group_id', 'customer_id', 'is_guest', 'order_amount', 'payment_method', 'payment_status', 'order_status', 'created_at']);
        $proofs = Schema::hasTable('offline_payments')
            ? DB::table('offline_payments')->where('created_at', '>=', $since)->orderByDesc('id')->limit(200)->get(['id', 'order_id', 'created_at'])
            : collect();
        $proofOrders = DB::table('orders')->whereIn('id', $proofs->pluck('order_id')->unique())
            ->get(['id', 'order_group_id', 'customer_id', 'is_guest', 'order_amount', 'payment_status'])->keyBy('id');
        $customers = DB::table('users')->whereIn('id', $orders->concat($proofOrders)->where('is_guest', 0)
            ->pluck('customer_id')->filter()->unique())->get(['id', 'f_name', 'l_name'])->keyBy('id');
        $subject = function ($order) use ($customers) {
            if ($order->is_guest) {
                return 'ضيف';
            }
            $customer = $customers->get($order->customer_id);
            $name = trim(($customer->f_name ?? '').' '.($customer->l_name ?? ''));
            return ($name !== '' ? $name.' · ' : '').translate('customer').' #'.$order->customer_id;
        };
        // A checkout split between vendors is one customer order: one notice and one proof.
        $groups = app(\App\Services\CustomerOrderGroupService::class);
        foreach ($orders->groupBy(fn ($order) => $groups->key($order)) as $group) {
            $lead = $group->sortBy('id')->first();
            $amount = $group->sum(fn ($order) => (float) $order->order_amount);
            $items->push($this->item('order:new:'.$lead->id, 'orders', 'طلب جديد #'.$lead->id, $subject($lead),
                number_format($amount, 2).' ج.م · '.translate($lead->payment_method).' · '.translate($lead->payment_status).' · '.translate($lead->order_status),
                $group->max('created_at'), route('admin.orders.details', $lead->id), 'shopping-cart'));
        }
        $proofGroups = $proofs->filter(fn ($proof) => $proofOrders->has($proof->order_id))
            ->groupBy(fn ($proof) => $groups->key($proofOrders->get($proof->order_id)));
        foreach ($proofGroups as $groupProofs) {
            $groupOrders = $groupProofs->map(fn ($proof) => $proofOrders->get($proof->order_id))->sortBy('id')->values();
            $order = $groupOrders->first();
            $first = $groupProofs->sortBy('id')->first();
            $amount = $groupOrders->sum(fn ($o) => (float) $o->order_amount);
            $paid = $groupOrders->every(fn ($o) => $o->payment_status === 'paid');
            $items->push($this->item('order:payment:'.$first->id, 'order_payments', 'إثبات دفع لطلب #'.$order->id, $subject($order),
                number_format($amount, 2).' ج.م · '.($paid ? 'تم اعتماد الدفع' : 'بانتظار مراجعة الدفع'),
                $groupProofs->max('created_at'), route('admin.payment-reviews.index', ['record_type' => 'customer_order', 'record_id' => $order->id]), 'credit-card'));
        }
    }

    /** Orders the customer canceled (last 14 days): the administration contacts the vendor and the customer. */
    private function pushCustomerCancellations(\Illuminate\Support\Collection $items): void
    {
        if (!Helpers::module_permission_check('orders') || !Schema::hasTable('order_logistics_events') || !Schema::hasColumn('order_logistics_events', 'order_status')) return;
        $events = DB::table('order_logistics_events')->where('order_status', 'canceled')->where('actor_type', 'customer')
            ->where('created_at', '>=', now()->subDays(self::WINDOW_DAYS))->orderByDesc('id')->limit(200)
            ->get(['id', 'order_id', 'actor_id', 'note', 'created_at'])->unique('order_id');
        if ($events->isEmpty()) return;
        $customers = DB::table('users')->whereIn('id', $events->pluck('actor_id')->filter()->unique())->get(['id', 'f_name', 'l_name'])->keyBy('id');
        foreach ($events as $event) {
            $customer = $customers->get($event->actor_id);
            $name = trim(($customer->f_name ?? '').' '.($customer->l_name ?? ''));
            $items->push($this->item('order:customer-canceled:'.$event->order_id, 'orders', 'العميل ألغى الطلب #'.$event->order_id,
                ($name !== '' ? $name.' · ' : '').translate('customer').' #'.$event->actor_id,
                $event->note ? 'السبب: '.$event->note : 'تواصل مع التاجر والعميل من صفحة الطلب.',
                $event->created_at, route('admin.orders.details', $event->order_id), 'cross-circle'));
        }
    }

    /** New customer withdrawal requests and payout methods waiting for the administration. */
    private function pushCustomerMoneyRequests(\Illuminate\Support\Collection $items): void
    {
        if (!Helpers::module_permission_check('people')) return;
        $since = now()->subDays(self::WINDOW_DAYS);
        $names = function ($ids) { return DB::table('users')->whereIn('id', $ids)->get(['id', 'f_name', 'l_name'])->keyBy('id'); };
        if (Schema::hasTable('customer_wallet_withdrawals')) {
            $rows = DB::table('customer_wallet_withdrawals')->where('created_at', '>=', $since)->orderByDesc('id')->limit(100)->get();
            $customers = $names($rows->pluck('customer_id')->unique());
            foreach ($rows as $row) {
                $c = $customers->get($row->customer_id);
                $items->push($this->item('customer-withdrawal:'.$row->id, 'customer_withdrawals', 'طلب سحب #'.$row->id.' من عميل',
                    trim(($c->f_name ?? '').' '.($c->l_name ?? '')).' · '.translate('customer').' #'.$row->customer_id,
                    'الصافي '.formatOrderMoney($row->net_amount), $row->created_at, route('admin.customer-withdrawals.index', ['tab' => 'requests']), 'credit-card'));
            }
        }
        if (Schema::hasTable('customer_payout_methods')) {
            $rows = DB::table('customer_payout_methods')->where('created_at', '>=', $since)->where('status', '!=', 'removed')->orderByDesc('id')->limit(100)->get();
            $customers = $names($rows->pluck('customer_id')->unique());
            foreach ($rows as $row) {
                $c = $customers->get($row->customer_id);
                $items->push($this->item('customer-payout-method:'.$row->id, 'customer_withdrawals', 'طريقة استلام جديدة محتاجة اعتماد',
                    trim(($c->f_name ?? '').' '.($c->l_name ?? '')).' · '.translate('customer').' #'.$row->customer_id,
                    \App\Models\CustomerPayoutMethod::TYPES[$row->type] ?? $row->type, $row->created_at, route('admin.customer-withdrawals.index', ['tab' => 'methods']), 'credit-card'));
            }
        }
    }

    private function item(string $key, string $category, string $title, string $detail, ?string $preview, $time, string $url, string $icon): array
    {
        $title = (string) \App\Models\Contact::humanize($title);
        $preview = \App\Models\Contact::humanize($preview);
        return compact('key', 'category', 'title', 'detail', 'url', 'icon') + ['badge' => translate('inbox_'.$category), 'preview' => \Illuminate\Support\Str::limit(strip_tags($preview ?? ''), 120), 'time' => $time ? \Carbon\Carbon::parse($time)->toIso8601String() : null];
    }

    public function snapshot(?string $category = null): array
    {
        return $this->preview($this->filter($this->items(), $category));
    }

    public function filter(\Illuminate\Support\Collection $items, ?string $category): \Illuminate\Support\Collection
    {
        return $category ? $items->whereIn('category', self::CHANNELS[$category] ?? [$category])->values() : $items;
    }

    public function headerSnapshots(?string $openedUrl = null): array
    {
        $items = $this->markOpenedPage($this->items(), $openedUrl);
        $channels = ['inbox' => $this->preview($items)];
        foreach (self::CHANNELS as $channel => $categories) {
            $channels['inbox_'.$channel] = $this->preview($items->whereIn('category', $categories));
        }
        return $channels;
    }

    /**
     * Opening the page a notification points to reads it, however the admin got
     * there (the bell, a link, the address bar), so the counter goes down.
     */
    public function markOpenedPage(\Illuminate\Support\Collection $items, ?string $url = null): \Illuminate\Support\Collection
    {
        if (!Schema::hasTable('admin_notification_reads') || !auth('admin')->check()) return $items;
        $normalize = fn (string $u) => rtrim(strtok($u, '#'), '/');
        $current = $normalize($url ?? request()->fullUrl());
        $opened = $items->filter(fn ($item) => !empty($item['unread']) && $normalize((string) $item['url']) === $current);
        if ($opened->isEmpty()) return $items;
        DB::table('admin_notification_reads')->insertOrIgnore($opened->map(fn ($item) => [
            'admin_id' => auth('admin')->id(), 'event_key' => $item['key'], 'read_at' => now(),
        ])->values()->all());
        $keys = $opened->pluck('key')->flip();
        return $items->map(fn ($item) => $keys->has($item['key']) ? ['unread' => false] + $item : $item);
    }

    private function preview(\Illuminate\Support\Collection $filtered): array
    {
        return ['count' => $filtered->where('unread', true)->count(),
            'items' => $filtered->take(20)->values()->all()];
    }
}

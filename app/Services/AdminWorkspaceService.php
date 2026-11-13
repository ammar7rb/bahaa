<?php

namespace App\Services;

use App\Models\{Order, Product, User, Seller, AccountActivationCase};
use App\Utils\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read models shared by the header, dashboard and communication center. */
class AdminWorkspaceService
{
    private ?string $currencyCode = null;

    /** Recent completed wallet operations are informational, never payment approvals. */
    public function recentCustomerSubscriptionEvents(): array
    {
        if (!Schema::hasTable('customer_subscription_payments') || !Schema::hasColumn('customer_subscription_payments', 'wallet_policy_version')) return [];
        $events = \App\Models\CustomerSubscriptionPayment::with('customer')
            ->where('wallet_policy_version', 2)->where('status', 'approved')->where('payment_method', 'wallet_balance')
            ->where('approved_at', '>=', now()->subMonthNoOverflow())
            ->orderByDesc('approved_at')->orderByDesc('id')->limit(6)->get()->map(function ($payment) {
                $kind = ['activation' => 'اشتراك', 'upgrade' => 'ترقية', 'downgrade' => 'تغيير لباقة أقل', 'renew_package' => 'تجديد الباقة', 'renew_limit' => 'تجديد الحد الائتماني', 'increase' => 'زيادة الحد الائتماني'][$payment->purchase_kind] ?? 'معاملة باقة';
                $customer = trim(($payment->customer?->f_name ?? '').' '.($payment->customer?->l_name ?? ''));
                return ['id' => $payment->id, 'kind' => $kind, 'customer' => $customer ?: 'عميل',
                    'account' => AdministrativeReferenceService::format('customer', (int) $payment->customer_id),
                    'package' => $payment->terms_name, 'time' => $payment->approved_at?->format('Y/m/d H:i'),
                    'url' => route('admin.customer.monthly-subscriptions.index')];
            });
        if (Schema::hasTable('seller_ledger_entries') && Schema::hasTable('seller_package_subscriptions') && Schema::hasTable('sellers')) {
            $vendorEvents = DB::table('seller_ledger_entries as ledger')
                ->join('seller_package_subscriptions as subscription', 'subscription.id', '=', 'ledger.reference_id')
                ->join('sellers as seller', 'seller.id', '=', 'ledger.seller_id')
                ->where('ledger.event_type', 'seller_package_purchase')->where('ledger.direction', 'debit')
                ->where('ledger.reference_type', \App\Models\SellerPackageSubscription::class)
                ->where('subscription.payment_status', 'paid')->where('ledger.created_at', '>=', now()->subMonthNoOverflow())
                ->orderByDesc('ledger.created_at')->orderByDesc('ledger.id')->limit(6)
                ->get(['ledger.id', 'ledger.seller_id', 'ledger.created_at', 'seller.f_name', 'seller.l_name', 'subscription.package_name'])
                ->map(fn ($row) => ['id' => $row->id, 'kind' => 'اشتراك تاجر',
                    'customer' => trim(($row->f_name ?? '').' '.($row->l_name ?? '')) ?: 'تاجر',
                    'account' => AdministrativeReferenceService::format('seller', (int) $row->seller_id),
                    'package' => $row->package_name, 'time' => \Carbon\Carbon::parse($row->created_at)->format('Y/m/d H:i'),
                    'url' => route('admin.vendors.view', ['id' => $row->seller_id])]);
            $events = $events->concat($vendorEvents);
        }
        return $events->sortByDesc('time')->take(6)->values()->all();
    }
    public function totals(): array
    {
        return [
            'orders' => Helpers::module_permission_check('orders') ? Order::count() : null,
            'customers' => Helpers::module_permission_check('people') ? User::where(fn ($q) => $q->whereNull('email')->orWhere('email', '!=', 'walking@customer.com'))->count() : null,
            'vendors' => Helpers::module_permission_check('people') ? Seller::count() : null,
            'products' => Helpers::module_permission_check('catalog') ? Product::count() : null,
            'visits' => Helpers::module_permission_check('reports') ? (Schema::hasTable('platform_daily_metrics') ? (int) DB::table('platform_daily_metrics')->where('channel', 'web')->sum('page_views') : 0) : null,
        ];
    }

    public function pendingOrders()
    {
        return Order::query()->where(function ($q) {
            if (Schema::hasColumn('orders', 'commerce_flow_status')) {
                $q->where('commerce_flow_status', 'pending_admin_review')
                    ->orWhere(fn ($legacy) => $legacy->whereNull('commerce_flow_status')->where('order_status', 'pending'));
            } else {
                $q->where('order_status', 'pending');
            }
        });
    }

    public function activation(): array
    {
        return ['activation_enabled'=>false, 'pending_activation_count'=>0, 'recent_activation_cases'=>collect()];
    }

    /** Each specification is also used for transaction search, avoiding divergent status rules. */
    public function paymentSources(): array
    {
        return [
            ['customer_subscription_payments', 'people', 'quoted_amount', ['status' => 'pending_review'], 'admin.payment-reviews.index', ['audience' => 'customer', 'kind' => 'subscription']],
            ['orders', 'orders', 'order_amount', ['payment_method' => 'offline_payment', 'payment_status' => 'unpaid'], 'admin.payment-reviews.index'],
            ['seller_balance_deposits', 'people', 'amount', ['source' => 'offline', 'status' => 'pending'], 'admin.payment-reviews.index', ['audience' => 'vendor', 'kind' => 'balance_deposit']],
            ['vendor_extra_ad_purchases', 'people', 'total_price', ['payment_method' => 'offline_payment', 'status' => 'pending_review'], 'admin.payment-reviews.index', ['audience' => 'vendor', 'kind' => 'package']],
            ['vendor_extra_ad_purchases', 'people', 'total_price', ['payment_method' => 'offline_payment', 'status' => 'manual_settlement'], 'admin.payment-reviews.index', ['audience' => 'vendor', 'kind' => 'package']],
            ['seller_package_subscriptions', 'people', 'paid_package_price', ['payment_method' => 'offline_payment', 'status' => 'pending_review'], 'admin.payment-reviews.index', ['audience' => 'vendor', 'kind' => 'package']],
            ['customer_balance_deposits', 'people', 'amount', ['status' => 'pending', 'wallet_type' => 'purchase'], 'admin.payment-reviews.index', ['audience'=>'customer', 'kind'=>'balance_deposit']],
            ['post_purchase_invoices', 'orders', 'total_amount', ['status' => 'awaiting_review'], 'admin.payment-reviews.index'],
        ];
    }

    public function payments(): array
    {
        $query = $this->pendingPaymentRows();
        if (!$query) return ['count' => 0, 'items' => []];
        // The badge must equal the pending total shown on the payment reviews page
        // and on the dashboard card, so it uses the same source (cached briefly because
        // the sidebar polls this snapshot).
        $adminId = (int) auth('admin')->id();
        $count = \Illuminate\Support\Facades\Cache::remember('admin_pending_payments_count_'.$adminId, 20,
            fn () => app(\App\Http\Controllers\Admin\PaymentReviewController::class)->pendingSummary()->count());
        return ['count' => (int) $count, 'items' => $query->orderByDesc('occurred_at')->limit(6)->get()->map(fn ($row) => $this->paymentItem($row))->all()];
    }

    public function pendingPaymentRows(): ?\Illuminate\Database\Query\Builder
    {
        $union = null;
        foreach ($this->paymentSources() as [$table, $module, $amount, $filters, $route]) {
            if (!Helpers::module_permission_check($module) || !Schema::hasTable($table)) continue;
            $q = DB::table($table)->where(collect($filters)->mapWithKeys(fn ($value, $column) => [$table.'.'.$column => $value])->all());
            if ($table === 'orders') $q->where(fn ($q) => $q->whereNull('orders.activation_status')->orWhere('orders.activation_status', '!=', 'offline_payment_rejected'));
            if ($table === 'orders' && Schema::hasColumn('orders', 'customer_initial_payment_review_status')) {
                $q->orWhere(fn ($q) => $q->where('orders.payment_status', 'paid')->where('orders.customer_initial_payment_review_status', 'pending'));
            }
            if ($table === 'seller_balance_deposits' && Schema::hasColumn($table, 'metadata')) $q->where(fn ($q) => $q->whereNull('metadata->wallet_target')->orWhere('metadata->wallet_target', '!=', 'insurance')->orWhereNotNull('metadata->insurance_retirement'));
            $actorType = (str_starts_with($table, 'seller_') || $table === 'vendor_extra_ad_purchases') ? 'vendor' : 'customer';
            $foreign = $actorType === 'vendor' ? 'seller_id' : 'customer_id';
            $q->selectRaw("'".$table."' as source, ".$table.".id, ".$table.".updated_at, COALESCE(".$table.".created_at, ".$table.".updated_at) as occurred_at, ".($table === 'post_purchase_invoices' ? $table.'.order_id' : 'NULL')." as order_id, '".$actorType."' as audience");
            $q->selectRaw($table.'.'.$amount.' as review_amount');
            $q->selectRaw((Schema::hasColumn($table, 'currency_code') ? $table.'.currency_code' : (Schema::hasColumn($table, 'currency') ? $table.'.currency' : 'NULL')).' as review_currency');
            if (Schema::hasColumn($table, $foreign)) {
                $q->leftJoin(($actorType === 'vendor' ? 'sellers' : 'users').' as actor', 'actor.id', '=', $table.'.'.$foreign)
                    ->addSelect('actor.f_name as actor_first', 'actor.l_name as actor_last');
            } else {
                $q->selectRaw("'' as actor_first, '' as actor_last");
            }
            $union = $union ? $union->unionAll($q) : $q;
        }
        return $union ? DB::query()->fromSub($union, 'payment_reviews') : null;
    }

    public function paymentItem(object $row): array
    {
        $actor = trim($row->actor_first.' '.$row->actor_last);
        return ['title' => $this->paymentLabel($row->source).' #'.$row->id, 'detail' => translate($row->audience).($actor ? ' · '.$actor : ''), 'url' => $this->paymentUrl($row->source, $row), 'time' => $this->timeIso($row->occurred_at ?? $row->updated_at), 'time_label' => $this->timeLabel($row->occurred_at ?? $row->updated_at), 'meta' => $this->money($row->review_amount ?? 0, $row->review_currency ?? null), 'badge' => translate('payments_waiting_for_review'), 'icon' => 'credit-card'];
    }

    private function timeLabel($time): string
    {
        return $time ? \Carbon\Carbon::parse($time)->locale(session('local', 'en'))->diffForHumans() : '';
    }

    private function timeIso($time): ?string
    {
        return $time ? \Carbon\Carbon::parse($time)->toIso8601String() : null;
    }

    private function money($amount, ?string $currency = null): string
    {
        $this->currencyCode ??= Schema::hasTable('currencies') ? (string) DB::table('currencies')->where('id', getWebConfig(name: 'system_default_currency'))->value('code') : '';
        return trim(number_format((float) $amount, 2).' '.($currency ?: $this->currencyCode));
    }

    private function productImage(Product $product): string
    {
        return getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product');
    }

    private function orderItems($orders): array
    {
        $details = Schema::hasTable('order_details') ? DB::table('order_details')->whereIn('order_id', $orders->pluck('id'))->get(['order_id','product_details','qty'])->groupBy('order_id') : collect();
        return $orders->map(function ($order) use ($details) {
            $lines = $details->get($order->id, collect());
            $images = $lines->take(3)->map(function ($line) {
                $data = json_decode($line->product_details ?? '{}', true) ?: [];
                return ['url' => $this->productImage(new Product(['thumbnail'=>$data['thumbnail'] ?? '', 'thumbnail_storage_type'=>$data['thumbnail_storage_type'] ?? 'public'])), 'alt' => $data['name'] ?? translate('product')];
            })->all();
            $customer = $order->customer;
            return ['title'=>translate('Order_id').' #'.$order->id, 'detail'=>trim(($customer?->f_name ?? '').' '.($customer?->l_name ?? '')) ?: translate('customer'), 'preview'=>translate('workspace_order_review_hint'), 'meta'=>$this->money($order->order_amount).' · '.(int) $lines->sum('qty').' '.translate('workspace_items'), 'images'=>$images, 'icon'=>'shopping-bag', 'badge'=>translate('pending_Orders'), 'time'=>($order->created_at ?? $order->updated_at)?->toIso8601String(), 'time_label'=>$this->timeLabel($order->created_at ?? $order->updated_at), 'url'=>route('admin.orders.details',$order->id)];
        })->all();
    }

    public function paymentLabel(string $table): string
    {
        return translate(match ($table) {
            'customer_subscription_payments' => 'Monthly_Packages',
            'orders' => 'purchase_payment',
            'seller_balance_deposits', 'customer_balance_deposits' => 'purchase_balance_deposit',
            'vendor_extra_ad_purchases' => 'مساحات إعلانية إضافية',
            'seller_package_subscriptions' => 'seller_package',
            'seller_insurances' => 'seller_insurance',
            'seller_order_insurances' => 'seller_order_insurance',
            'post_purchase_invoices' => 'post_purchase_invoice_payment',
            'order_insurances' => 'insurance_payment',
        });
    }

    public function paymentUrl(string $table, object $row): string
    {
        foreach ($this->paymentSources() as $source) {
            if ($source[0] !== $table) continue;
            $params = $source[5] ?? [];
            if ($table === 'orders') {
                $order = DB::table('orders')->where('id', $row->id)->first();
                if ($order->payment_method !== 'offline_payment' && empty($order->customer_initial_payment_review_status)) return route('admin.orders.details', $row->id);
                return route($source[4], ['record_type'=>$order->payment_method !== 'offline_payment' ? 'customer_initial_order' : 'customer_order', 'record_id'=>$row->id]);
            }
            if ($table === 'post_purchase_invoices') return ($row->status ?? DB::table($table)->where('id',$row->id)->value('status')) === 'awaiting_review'
                ? route($source[4], ['record_type'=>'customer_legacy_invoice', 'record_id'=>$row->id]) : route('admin.orders.details',$row->order_id);
            if ($table === 'customer_balance_deposits') return route($source[4], ['record_type'=>'customer_balance_deposit', 'record_id'=>$row->id]);
            $recordType = match ($table) {
                'customer_subscription_payments' => 'customer_subscription',
                'seller_balance_deposits' => 'vendor_balance_deposit',
                'vendor_extra_ad_purchases' => 'vendor_extra_ad',
                'seller_package_subscriptions' => 'vendor_package',
                'seller_insurances' => 'vendor_insurance',
                'seller_order_insurances' => 'vendor_order_insurance',
            };
            return route($source[4], $params + ['record_type' => $recordType, 'record_id' => $row->id]);
        }
        abort(404);
    }

    /** Unified SQL projection: pagination and text search happen in the database. */
    public function conversations()
    {
        $concat = DB::getDriverName() === 'sqlite' ? "COALESCE(%s.f_name,'') || ' ' || COALESCE(%s.l_name,'')" : "CONCAT(COALESCE(%s.f_name,''),' ',COALESCE(%s.l_name,''))";
        $contacts = DB::table('contacts')->selectRaw("'contact' as kind, id, name as sender, COALESCE(sender_type, CASE WHEN subject LIKE '%تاجر%' OR EXISTS (SELECT 1 FROM sellers s WHERE s.email = contacts.email AND s.email <> '') THEN 'vendor' ELSE 'customer' END) as audience, subject, COALESCE((SELECT body FROM contact_conversation_messages m WHERE m.contact_id=contacts.id AND m.sender='requester' ORDER BY m.id DESC LIMIT 1),message) as preview, updated_at, CASE WHEN seen = 0 THEN 1 ELSE 0 END as unread");
        $tickets = DB::table('support_tickets as t')->leftJoin('users as u', 'u.id', '=', 't.customer_id')
            ->selectRaw("'ticket' as kind, t.id, ".sprintf($concat, 'u', 'u')." as sender, 'customer' as audience, t.subject, COALESCE((SELECT customer_message FROM support_ticket_convs m WHERE m.support_ticket_id=t.id AND m.customer_message IS NOT NULL ORDER BY m.id DESC LIMIT 1),t.description) as preview, t.updated_at, CASE WHEN t.admin_read_at IS NULL OR EXISTS (SELECT 1 FROM support_ticket_convs c WHERE c.support_ticket_id=t.id AND (c.customer_message IS NOT NULL OR ((c.admin_id IS NULL OR c.admin_id = 0) AND c.admin_message IS NULL)) AND c.id > COALESCE(t.admin_read_message_id,0)) THEN 1 ELSE 0 END as unread")
            ->where(fn ($q) => $q->whereNull('t.purpose')->orWhere('t.purpose', '!=', 'account_activation'));
        $vendors = DB::table('vendor_support_threads as t')->leftJoin('sellers as s', 's.id', '=', 't.seller_id')
            ->selectRaw("'vendor' as kind, t.id, ".sprintf($concat, 's', 's')." as sender, 'vendor' as audience, t.subject, COALESCE((SELECT body FROM vendor_support_messages m WHERE m.vendor_support_thread_id=t.id ORDER BY m.id DESC LIMIT 1),'') as preview, t.updated_at, 0 as unread");
        $chats = DB::table('chattings as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->selectRaw("'chat' as kind, c.user_id as id, MAX(".sprintf($concat, 'u', 'u').") as sender, 'customer' as audience, '' as subject, COALESCE((SELECT message FROM chattings m WHERE m.user_id=c.user_id AND m.admin_id=0 ORDER BY m.id DESC LIMIT 1),'') as preview, MAX(c.created_at) as updated_at, SUM(CASE WHEN c.sent_by_customer = 1 AND c.seen_by_admin = 0 THEN 1 ELSE 0 END) as unread")
            ->where('c.admin_id', 0)->whereNotNull('c.user_id')->groupBy('c.user_id');
        return DB::query()->fromSub($contacts->unionAll($tickets)->unionAll($vendors)->unionAll($chats), 'conversations');
    }

    /** Only acknowledge messages included in the response; concurrent replies stay unread. */
    public function markTicketRead(int $ticketId, int $visibleMessageId): void
    {
        DB::table('support_tickets')->where('id', $ticketId)
            ->where(fn ($query) => $query->whereNull('admin_read_message_id')->orWhere('admin_read_message_id', '<=', $visibleMessageId))
            ->update(['admin_read_at' => now(), 'admin_read_message_id' => $visibleMessageId]);
    }

    public function conversationUrl(object $row): string
    {
        return match ($row->kind) {
            'contact' => route('admin.contact.view', $row->id),
            'ticket' => route('admin.support-ticket.singleTicket', $row->id),
            'vendor' => route('admin.vendor-support.show', $row->id),
            'chat' => route('admin.workspace.conversation', ['kind' => 'chat', 'id' => $row->id]),
        };
    }

    private function inquiryNotificationUrl(object $row): string
    {
        if ($row->kind === 'ticket' && Helpers::module_permission_check('catalog') && Schema::hasTable('medical_device_inquiries')) {
            $id = DB::table('medical_device_inquiries')->where('support_ticket_id', $row->id)->value('id');
            if ($id) return route('admin.operations.medical-devices.inquiry', $id);
        }
        return $this->conversationUrl($row);
    }

    public function snapshot(): array
    {
        $categories = [];
        if (Helpers::module_permission_check('orders')) {
            $q = $this->pendingOrders();
            $categories['orders'] = ['count' => (clone $q)->count(), 'items' => $this->orderItems($q->with('customer:id,f_name,l_name')->latest('id')->limit(6)->get())];
        }
        if (Helpers::module_permission_check('catalog')) {
            $q = Product::withoutGlobalScope('translate')->where('added_by', 'seller')->reviewRequestStatus(0);
            $categories['products'] = ['count' => \App\Http\Controllers\Admin\Product\VendorProductReviewQueueController::pendingCount(), 'items' => $q->setEagerLoads([])->with('seller:id,f_name,l_name')->latest('updated_at')->limit(6)->get(['id','name','user_id','thumbnail','thumbnail_storage_type','unit_price','updated_at'])->map(fn ($p) => ['title'=>$p->name, 'detail'=>translate('vendor').' · '.(trim(($p->seller?->f_name ?? '').' '.($p->seller?->l_name ?? '')) ?: '#'.$p->user_id), 'preview'=>translate('workspace_product_review_hint'), 'meta'=>$this->money($p->unit_price).' · P'.$p->id, 'images'=>[['url'=>$this->productImage($p), 'alt'=>$p->name]], 'icon'=>'box', 'badge'=>translate('product_pending_review'), 'time'=>$p->updated_at?->toIso8601String(), 'time_label'=>$this->timeLabel($p->updated_at), 'url'=>route('admin.products.view', ['addedBy'=>'vendor','id'=>$p->id])])->all()];
        }
        $categories['payments'] = $this->payments();
        if (Helpers::module_permission_check('people')) {
            $q = $this->conversations();
            $categories['messages'] = ['count' => (int) (clone $q)->sum('unread'), 'items' => $q->orderByDesc('unread')->orderByDesc('updated_at')->limit(6)->get()->map(fn ($r) => ['title'=>$r->sender ?: translate($r->audience), 'detail'=>translate($r->audience).' · '.($r->subject ?: translate('messages')), 'preview'=>\Illuminate\Support\Str::limit(strip_tags($r->preview),100), 'icon'=>$r->audience==='vendor'?'shop':'user', 'badge'=>$r->unread ? translate('workspace_unread') : translate('workspace_channel_'.$r->kind), 'time'=>$this->timeIso($r->updated_at), 'time_label'=>$this->timeLabel($r->updated_at), 'url'=>$this->inquiryNotificationUrl($r), 'unread'=>$r->unread])->all()];
        }
        return ['totals' => $this->totals(), 'categories' => $categories];
    }
}

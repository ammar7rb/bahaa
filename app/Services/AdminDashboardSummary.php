<?php

namespace App\Services;

use App\Models\{Seller, Product, Order, User, PlatformDailyMetric};
use App\Utils\Helpers;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminDashboardSummary
{
    public function subscriptions(string $audience)
    {
        $vendor = $audience === 'vendor';
        $q = DB::table($vendor ? 'seller_package_subscriptions' : 'customer_monthly_subscriptions');
        if ($vendor) $q->where('status', 'active')->where('payment_status', 'paid');
        return $q->where('starts_at', '<=', now())->where(fn ($q) => $vendor ? $q->whereNull('expires_at')->orWhere('expires_at', '>', now()) : $q->where('expires_at', '>', now()));
    }

    public function cards(): array
    {
        $people = Helpers::module_permission_check('people');
        $orders = Helpers::module_permission_check('orders');
        $pending = ($people || $orders) ? app(\App\Http\Controllers\Admin\PaymentReviewController::class)->pendingSummary() : collect();
        $sales = Helpers::module_permission_check('reports') ? app(\App\Services\Admin\CompanyFinancialsService::class)->totals('sales', [])['merchandise_sale'] : null;
        return [
            ['vendors', 'summary_vendors', 'shop', $people ? Seller::count() : null, route('admin.vendors.vendor-list'), 'summary_all_records'],
            ['customers', 'summary_customers', 'users', $people ? $this->customers()->count() : null, route('admin.account-directory.index', ['type' => 'customer']), 'summary_all_records'],
            ['products', 'summary_products', 'box', Helpers::module_permission_check('catalog') ? Product::count() : null, route('admin.products.product-gallery', ['summary_scope'=>'all']), 'summary_all_records'],
            ['sales', 'summary_sales', 'chart-histogram', $sales?->map(fn ($r) => number_format($r->amount, 2).' '.$r->currency)->implode(' · ') ?: ($sales === null ? null : '0'), route('admin.report.financials.company', ['tab'=>'sales', 'metric'=>'merchandise_sale']), 'summary_sales_scope'],
            ['orders', 'summary_orders', 'shopping-cart', $orders ? $this->checkoutCount() : null, route('admin.orders.list', ['status'=>'all']), 'summary_all_records'],
            ['customer_subscriptions', 'summary_customer_subscriptions', 'users', $people ? $this->subscriptions('customer')->count() : null, route('admin.workspace.subscriptions', ['audience'=>'customer']), 'summary_active_subscriptions'],
            ['vendor_subscriptions', 'summary_vendor_subscriptions', 'shop', $people ? $this->subscriptions('vendor')->count() : null, route('admin.workspace.subscriptions', ['audience'=>'vendor']), 'summary_active_subscriptions'],
            ['vendor_payments', 'summary_vendor_payments', 'credit-card', $people ? $pending->where('audience', 'vendor')->count() : null, route('admin.payment-reviews.index', ['audience'=>'vendor', 'status'=>'pending']), 'summary_pending_review'],
            ['customer_payments', 'summary_customer_payments', 'credit-card', ($people || $orders) ? $pending->where('audience', 'customer')->count() : null, route('admin.payment-reviews.index', ['audience'=>'customer', 'status'=>'pending']), 'summary_pending_review'],
        ];
    }

    /** One checkout split between vendors is still one customer order. */
    private function checkoutCount(): int
    {
        return (int) DB::table('orders')->selectRaw('COUNT(DISTINCT '.app(CustomerOrderGroupService::class)->keySql().') as c')->value('c');
    }

    private function customers()
    {
        return User::query()->where(fn ($q) => $q->whereNull('email')->orWhere('email', '!=', 'walking@customer.com'));
    }

    /**
     * Series for the dashboard charts. Every block is limited by the same module
     * permissions as the cards, cached briefly, and uses counts only so no
     * currency is ever mixed.
     */
    public function charts(): array
    {
        $people = Helpers::module_permission_check('people');
        $orders = Helpers::module_permission_check('orders');
        $reports = Helpers::module_permission_check('reports');
        $today = now()->toDateString();
        $charts = [];

        if ($orders) {
            $charts['orders_daily'] = Cache::remember('admin_dash_orders_daily:'.$today, 300, function () {
                $rows = Order::query()->where('created_at', '>=', now()->subDays(29)->startOfDay())
                    ->selectRaw('DATE(created_at) as d, COUNT(*) as c')->groupBy('d')->pluck('c', 'd');
                $labels = [];
                $values = [];
                for ($i = 29; $i >= 0; $i--) {
                    $day = now()->subDays($i)->toDateString();
                    $labels[] = $day;
                    $values[] = (int) ($rows[$day] ?? 0);
                }
                return ['labels' => $labels, 'values' => $values];
            });
            $charts['orders_status'] = Cache::remember('admin_dash_orders_status', 300, fn () => Order::query()
                ->selectRaw('order_status as s, COUNT(*) as c')->groupBy('order_status')->pluck('c', 's')
                ->map(fn ($c) => (int) $c)->all());
        }

        if ($people) {
            $charts['growth'] = Cache::remember('admin_dash_growth:'.now()->format('Y-m'), 300, function () {
                $labels = [];
                $customers = [];
                $vendors = [];
                for ($i = 5; $i >= 0; $i--) {
                    $start = now()->subMonthsNoOverflow($i)->startOfMonth();
                    $end = (clone $start)->endOfMonth();
                    $labels[] = $start->format('Y-m');
                    $customers[] = $this->customers()->whereBetween('created_at', [$start, $end])->count();
                    $vendors[] = Seller::query()->whereBetween('created_at', [$start, $end])->count();
                }
                return ['labels' => $labels, 'customers' => $customers, 'vendors' => $vendors];
            });
        }

        if ($reports && Schema::hasTable('platform_daily_metrics')) {
            $charts['visits'] = Cache::remember('admin_dash_visits:'.$today, 300, function () {
                $rows = PlatformDailyMetric::query()->where('metric_date', '>=', now()->subDays(13)->toDateString())
                    ->selectRaw('metric_date as d, SUM(page_views) as v')->groupBy('metric_date')->pluck('v', 'd');
                $labels = [];
                $values = [];
                for ($i = 13; $i >= 0; $i--) {
                    $day = now()->subDays($i)->toDateString();
                    $labels[] = $day;
                    $values[] = (int) ($rows[$day] ?? 0);
                }
                return ['labels' => $labels, 'values' => $values];
            });
        }

        return $charts;
    }
}

<?php

namespace App\Services;

use App\Models\CustomerMonthlySubscription;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerPackageAutoRenewalService
{
    public function run(): void
    {
        // Customers waiting for a deposit stay in the list until the renewal succeeds.
        User::query()->where('package_auto_renew', true)
            ->where('is_active', true)->whereNull('account_deleted_at')
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('customer_monthly_subscriptions as subscription')
                    ->whereColumn('subscription.customer_id', 'users.id')
                    ->whereNotNull('subscription.package_id')->where('subscription.expires_at', '<=', now())
                    ->whereNotExists(fn ($newer) => $newer->selectRaw('1')->from('customer_monthly_subscriptions as newer')
                        ->whereColumn('newer.customer_id', 'subscription.customer_id')
                        ->whereColumn('newer.id', '>', 'subscription.id'));
            })->select('id')->chunkById(100, function ($customers) {
                foreach ($customers as $customer) {
                    $this->renew($customer->id);
                }
            });
    }

    public function renewIfDue(int $id): void
    {
        $this->renew($id);
    }

    private function renew(int $id): void
    {
        DB::transaction(function () use ($id) {
            $customer = User::lockForUpdate()->find($id);
            if (!$customer?->package_auto_renew || !$customer->is_active || $customer->account_deleted_at) {
                return;
            }

            $subscription = CustomerMonthlySubscription::where('customer_id', $id)->latest('id')->first();
            if (!$subscription?->package_id || $subscription->expires_at->isFuture()) {
                return;
            }

            try {
                $catalog = app(CustomerPackageCatalogService::class);
                $package = $catalog->available()->find($subscription->package_id);
                if (!$package || $package->package_price <= 0) {
                    throw new DomainException('الباقة الحالية غير متاحة للتجديد.');
                }
                app(CustomerPackageWalletService::class)->transact($id, [
                    'request_key' => (string) Str::uuid(),
                    'operation' => 'purchase',
                    'package_id' => $package->id,
                    'expected_revision' => 0,
                    'quote_token' => $catalog->token($package, 'package'),
                    'expected_amount' => $package->package_price,
                ]);
            } catch (DomainException $error) {
                // The package stays stopped and the next deposit or scheduled run
                // tries again. The customer is told once per ended subscription.
                if ($customer->package_auto_renew_failed_at) {
                    return;
                }
                $customer->package_auto_renew_failed_at = now();
                $customer->save();
                app(CustomerPaymentNotificationService::class)->notify($id, 'package-renew-failed-'.$subscription->id,
                    'تعذر التجديد التلقائي. '.$error->getMessage().' باقتك متوقفة، وبمجرد إيداع قيمة الباقة في محفظتك تتجدد تلقائيًا.');
            }
        }, 3);
    }
}

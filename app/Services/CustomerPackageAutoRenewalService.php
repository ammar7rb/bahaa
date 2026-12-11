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
                    // One account's failure must never stop the rest of the batch.
                    try {
                        $this->renew($customer->id);
                    } catch (\Throwable $error) {
                        report($error);
                    }
                }
            });
    }

    /** Safe after any deposit: a renewal problem never fails the deposit that paid for it. */
    public function renewIfDue(int $id): void
    {
        try {
            $this->renew($id);
        } catch (\Throwable $error) {
            report($error);
        }
    }

    private function renew(int $id): void
    {
        DB::transaction(function () use ($id) {
            $customer = User::lockForUpdate()->find($id);
            if (!$customer?->package_auto_renew || !$customer->is_active || $customer->account_deleted_at) {
                return;
            }

            $subscription = CustomerMonthlySubscription::where('customer_id', $id)->latest('id')->first();
            if (!$subscription?->package_id || !$subscription->expires_at || $subscription->expires_at->isFuture()) {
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
            } catch (\Throwable $error) {
                // Any failure (not only a DomainException) leaves the package stopped;
                // the next deposit or scheduled run tries again. The customer is told
                // once per ended subscription.
                if (!$error instanceof DomainException) report($error);
                if ($customer->package_auto_renew_failed_at) {
                    return;
                }
                $message = $error instanceof DomainException
                    ? $error->getMessage()
                    : ($error instanceof \Illuminate\Validation\ValidationException
                        ? (string) (collect($error->errors())->flatten()->first() ?: '')
                        : '');
                $customer->package_auto_renew_failed_at = now();
                $customer->save();
                try {
                    app(CustomerPaymentNotificationService::class)->notify($id, 'package-renew-failed-'.$subscription->id,
                        'تعذر التجديد التلقائي. '.($message ?: 'تعذر إتمام العملية الآن.').' باقتك متوقفة، وبمجرد إيداع قيمة الباقة في محفظتك تتجدد تلقائيًا.');
                } catch (\Throwable $noticeError) {
                    report($noticeError);
                }
            }
        }, 3);
    }
}

<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\AdminCheckoutCancellationService;
use App\Services\CustomerPaymentNotificationService;
use App\Services\CustomerPayoutMethodService;
use App\Services\CustomerWalletWithdrawalService;
use App\Services\OrderFinancialAuditService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class CustomerPayoutAndCancellationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('business_settings', function (Blueprint $t) { $t->id(); $t->string('type'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('f_name')->nullable(); $t->string('phone')->nullable(); $t->decimal('wallet_balance', 24, 3)->default(0);
            $t->boolean('is_active')->default(true); $t->timestamp('account_deleted_at')->nullable(); $t->timestamps();
        });
        Schema::create('wallet_transactions', function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->string('transaction_id'); $t->string('reference'); $t->string('transaction_type'); $t->string('payment_method');
            foreach (['credit', 'debit', 'admin_bonus', 'balance'] as $f) $t->decimal($f, 24, 3);
            $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->boolean('is_guest')->default(0);
            $t->string('payment_status')->default('paid'); $t->string('order_status')->default('canceled');
            foreach (['order_amount', 'init_order_amount', 'paid_amount'] as $f) $t->decimal($f, 24, 3)->default(0);
            foreach (['commerce_flow_status', 'operational_blocked_by', 'operational_block_reason'] as $f) $t->string($f)->nullable();
            $t->timestamp('commerce_flow_status_updated_at')->nullable(); $t->timestamps();
        });
        Schema::create('order_cancellation_settlements', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('order_id'); $t->timestamps(); });
        (require dirname(__DIR__, 2).'/database/migrations/2026_11_04_160000_create_customer_wallet_withdrawals.php')->up();
        Schema::create('order_admin_purchase_refunds', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('order_id')->unique(); $t->unsignedBigInteger('customer_id'); $t->decimal('amount', 24, 3);
            $t->string('status', 30)->default('scheduled'); $t->dateTime('due_at'); $t->dateTime('completed_at')->nullable();
            $t->string('reference')->nullable(); $t->text('reason'); $t->unsignedBigInteger('admin_id')->nullable();
            $t->string('refund_method')->nullable(); $t->text('admin_note')->nullable(); $t->timestamps();
        });
        (require dirname(__DIR__, 2).'/database/migrations/2026_11_25_000001_customer_payout_methods_and_cancellation_fees.php')->up();
        DB::table('users')->insert(['id' => 1, 'f_name' => 'سارة', 'phone' => '01012345678', 'wallet_balance' => 1000]);
        $notification = Mockery::mock(CustomerPaymentNotificationService::class);
        $notification->shouldReceive('notify')->byDefault();
        $this->app->instance(CustomerPaymentNotificationService::class, $notification);
        $audit = Mockery::mock(OrderFinancialAuditService::class);
        $audit->shouldReceive('record')->byDefault();
        $this->app->instance(OrderFinancialAuditService::class, $audit);
    }

    public function test_withdrawal_needs_a_payout_method_the_administration_approved(): void
    {
        $methods = app(CustomerPayoutMethodService::class);
        $method = $methods->add(1, ['type' => 'instapay', 'holder_name' => 'سارة علي', 'address' => 'sara.ali@instapay']);
        $this->assertSame('pending', $method->status);

        try {
            app(CustomerWalletWithdrawalService::class)->request(1, 100, 10, (string) \Illuminate\Support\Str::uuid(), $method->id);
            $this->fail('A withdrawal went to a method that was not approved.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payout_method_id', $e->errors());
        }
        $this->assertEquals(1000, DB::table('users')->value('wallet_balance'));

        $methods->review($method->id, 7, true, null);
        $row = app(CustomerWalletWithdrawalService::class)->request(1, 100, 10, (string) \Illuminate\Support\Str::uuid(), $method->id);
        $this->assertSame($method->id, (int) $row->payout_method_id);
        $this->assertSame('sara.ali@instapay', json_decode($row->payout_details, true)['address']);
        $this->assertEquals(900, DB::table('users')->value('wallet_balance'));
    }

    public function test_payout_method_details_are_checked(): void
    {
        $this->expectException(ValidationException::class);
        app(CustomerPayoutMethodService::class)->add(1, ['type' => 'mobile_wallet', 'holder_name' => 'سارة علي', 'phone' => '12345']);
    }

    public function test_payout_days_default_to_three_and_allow_one_to_thirty(): void
    {
        $service = app(CustomerWalletWithdrawalService::class);
        $this->assertSame(3, $service->days());
        DB::table('business_settings')->insert(['type' => 'customer_withdrawal_days', 'value' => '1']);
        $this->assertSame(1, $service->days());
    }

    public function test_cancellation_fee_is_shared_between_parts_and_refunds_are_scheduled(): void
    {
        DB::table('orders')->insert([
            ['id' => 10, 'customer_id' => 1, 'order_amount' => 300, 'init_order_amount' => 300, 'paid_amount' => 300],
            ['id' => 11, 'customer_id' => 1, 'order_amount' => 100, 'init_order_amount' => 100, 'paid_amount' => 100],
        ]);
        $service = app(AdminCheckoutCancellationService::class);
        $refunds = DB::transaction(fn () => $service->schedule(Order::query()->whereIn('id', [10, 11])->get(), 40, 5, 'طلب العميل', 7));

        $this->assertCount(2, $refunds);
        $this->assertEquals([270.0, 90.0], $refunds->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals(40.0, (float) DB::table('order_admin_purchase_refunds')->sum('fee_amount'));
        $this->assertTrue(now()->addDays(5)->isSameDay($refunds->first()->due_at));
        $this->assertSame('scheduled', $refunds->first()->status);
        $this->assertEquals(1000, DB::table('users')->value('wallet_balance'), 'nothing is credited before the date');
    }

    public function test_manual_deposit_replaces_the_automatic_refund_once(): void
    {
        DB::table('orders')->insert(['id' => 12, 'customer_id' => 1, 'order_amount' => 200, 'init_order_amount' => 200, 'paid_amount' => 200]);
        $service = app(AdminCheckoutCancellationService::class);
        $refund = DB::transaction(fn () => $service->schedule(Order::query()->whereKey(12)->get(), 0, 7, '', 7))->first();

        $service->depositManually($refund->id, 200, 'اتفقنا مع العميل', 7);
        $this->assertSame('completed', $refund->fresh()->status);
        $this->assertSame('manual_deposit', $refund->fresh()->refund_method);
        $this->assertEquals(1200, DB::table('users')->value('wallet_balance'));

        $this->expectException(\DomainException::class);
        $service->depositManually($refund->id, 200, '', 7);
    }
}

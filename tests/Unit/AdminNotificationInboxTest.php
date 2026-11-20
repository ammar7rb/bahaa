<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Services\AdminNotificationInbox;
use App\Services\AdminWorkspaceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminNotificationInboxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
        });
        DB::table('business_settings')->insert(['type' => 'language', 'value' => '[{"code":"en","default":true,"direction":"ltr"}]']);
        foreach (['sellers', 'users'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('f_name');
                $table->string('l_name');
            });
        }
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->string('customer_event_key')->nullable()->unique();
            $table->string('sent_by');
            $table->string('sent_to');
            $table->integer('seller_id')->nullable();
            $table->string('title');
            $table->text('description');
            $table->string('image');
            $table->integer('status');
            $table->integer('notification_count');
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->integer('customer_id');
            $table->boolean('is_guest');
            $table->decimal('order_amount');
            $table->string('payment_method');
            $table->string('payment_status');
            $table->string('order_status');
            $table->timestamps();
        });
        Schema::create('offline_payments', function (Blueprint $table) {
            $table->id();
            $table->integer('order_id');
            $table->timestamps();
        });
        $this->mock(AdminWorkspaceService::class, function ($mock) {
            $mock->shouldReceive('conversations')->andReturnUsing(fn () => DB::table('notifications')->whereRaw('1 = 0'));
        });
    }

    public function test_order_alert_stays_inside_order_permissions_even_if_description_mentions_a_product(): void
    {
        $this->notice('admin-order:21:canceled:1', 'طلب #21 — تفاصيل الإلغاء للمنتج #99');
        $this->notice('admin-product:99:price:2', 'تعديل سعر المنتج');
        $this->asAdminWith('catalog');
        $this->assertSame(['vendor_products'], app(AdminNotificationInbox::class)->items()->pluck('category')->all());
        $this->asAdminWith('orders');
        $items = app(AdminNotificationInbox::class)->items();
        $this->assertSame(['vendor_orders'], $items->pluck('category')->all());
        $this->assertSame(route('admin.orders.details', 21), $items->first()['url']);
    }

    public function test_guest_order_and_payment_never_resolve_a_registered_customer_with_the_same_id(): void
    {
        DB::table('users')->insert(['id' => 7, 'f_name' => 'Unrelated', 'l_name' => 'Customer']);
        DB::table('orders')->insert(['id' => 21, 'customer_id' => 7, 'is_guest' => 1, 'order_amount' => 100,
            'payment_method' => 'offline_payment', 'payment_status' => 'paid', 'order_status' => 'pending', 'created_at' => now()]);
        DB::table('offline_payments')->insert(['id' => 1, 'order_id' => 21, 'created_at' => now()]);

        $this->asAdminWith('orders');
        $this->assertSame(['ضيف', 'ضيف'], app(AdminNotificationInbox::class)->items()->pluck('detail')->all());
    }

    public function test_snapshot_counts_only_the_selected_category_and_recent_notices(): void
    {
        $admin = (new Admin)->forceFill(['id' => 1, 'admin_role_id' => 1]);
        $admin->setRelation('role', null);
        auth('admin')->setUser($admin);
        $this->notice('admin-order:21:canceled:1', 'إلغاء الطلب');
        $this->notice('admin-product:99:price:2', 'تعديل سعر المنتج');
        $this->notice('admin-product:98:price:1', 'تنبيه قديم');
        DB::table('notifications')->where('customer_event_key', 'admin-product:98:price:1')->update(['created_at' => now()->subDays(15)]);

        $inbox = app(AdminNotificationInbox::class);
        $snapshot = $inbox->snapshot('vendor_products');
        $this->assertSame(1, $snapshot['count']);
        $this->assertSame(2, $inbox->snapshot()['count']);
        $this->assertSame(['vendor_products'], array_column($snapshot['items'], 'category'));
    }

    private function asAdminWith(string $module): void
    {
        $admin = (new Admin)->forceFill(['id' => 10, 'admin_role_id' => 2]);
        $admin->setRelation('role', (new AdminRole)->forceFill(['status' => 1, 'module_access' => json_encode([$module])]));
        auth('admin')->setUser($admin);
    }

    private function notice(string $key, string $description): void
    {
        AdminNotificationInbox::recordVendorAlert($key, ['sent_by' => 'seller', 'sent_to' => 'admin',
            'status' => 1, 'notification_count' => 1, 'title' => 'تنبيه', 'description' => $description]);
    }
}

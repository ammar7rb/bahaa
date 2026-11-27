<?php

namespace Tests\Unit;

use App\Services\ProductGroupService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductGroupServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('code')->nullable(); $t->integer('user_id'); $t->string('added_by');
            $t->integer('request_status')->default(1); $t->integer('status')->default(1); $t->decimal('unit_price')->default(10);
            $t->integer('current_stock')->default(5); $t->string('thumbnail')->nullable();
        });
        Schema::create('sellers', function (Blueprint $t) { $t->id(); $t->string('f_name')->nullable(); $t->string('l_name')->nullable(); $t->string('status'); $t->timestamp('created_at')->nullable(); });
        Schema::create('shops', function (Blueprint $t) { $t->id(); $t->integer('seller_id'); $t->string('name'); });
        Schema::create('seller_packages', function (Blueprint $t) { $t->id(); $t->integer('search_priority')->default(0); });
        Schema::create('seller_package_subscriptions', function (Blueprint $t) {
            $t->id(); $t->integer('seller_id'); $t->integer('seller_package_id'); $t->string('package_name')->nullable();
            $t->string('payment_status'); $t->string('status'); $t->timestamp('starts_at'); $t->timestamp('expires_at');
        });
        (require base_path('database/migrations/2026_11_21_000001_create_product_groups.php'))->up();
        DB::table('sellers')->insert([
            ['id' => 1, 'status' => 'approved', 'created_at' => '2026-01-01 10:00:00'],
            ['id' => 2, 'status' => 'approved', 'created_at' => '2025-06-01 10:00:00'],
            ['id' => 3, 'status' => 'approved', 'created_at' => '2025-06-01 18:00:00'],
        ]);
        foreach ([1, 2, 3] as $id) DB::table('shops')->insert(['seller_id' => $id, 'name' => 'Shop '.$id]);
        DB::table('products')->insert([
            ['id' => 11, 'name' => 'جهاز قياس الضغط', 'user_id' => 1, 'added_by' => 'seller', 'code' => 'BP-1'],
            ['id' => 12, 'name' => 'جهاز  قياس الضغط', 'user_id' => 2, 'added_by' => 'seller', 'code' => null],
            ['id' => 13, 'name' => 'Other', 'user_id' => 3, 'added_by' => 'seller', 'code' => 'bp-1'],
        ]);
    }

    private function package(int $sellerId, int $priority): void
    {
        $packageId = DB::table('seller_packages')->insertGetId(['search_priority' => $priority]);
        DB::table('seller_package_subscriptions')->insert(['seller_id' => $sellerId, 'seller_package_id' => $packageId, 'package_name' => 'P'.$priority,
            'payment_status' => 'paid', 'status' => 'active', 'starts_at' => now()->subDay(), 'expires_at' => now()->addMonth()]);
    }

    public function test_review_context_suggests_groups_and_same_product_at_other_vendors(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->string('public_code')->nullable());
        $groups = app(ProductGroupService::class);
        // Not grouped yet: product 12 (same name, other vendor) is offered; product 13 (other name) is not.
        $context = $groups->reviewContext(11, 1, 'جهاز قياس الضغط');
        $this->assertNull($context['group']);
        $this->assertSame([12], $context['similar']->pluck('id')->all());

        // Once 12 and 13 form a group named like the product, it is suggested for product 11.
        $groupId = $groups->create('جهاز قياس الضغط', [12, 13], 1);
        DB::table('products')->insert(['id' => 15, 'name' => 'جهاز قياس الضغط', 'user_id' => 4, 'added_by' => 'seller']);
        $context = $groups->reviewContext(15, 4, 'جهاز قياس الضغط');
        $this->assertSame([$groupId], $context['suggested']->pluck('id')->all());
        $this->assertSame([11], $context['similar']->pluck('id')->all(), 'grouped products are not offered again');

        // A vendor that already has a product in the group cannot join it with another one.
        DB::table('products')->insert(['id' => 16, 'name' => 'جهاز قياس الضغط', 'user_id' => 2, 'added_by' => 'seller']);
        $this->assertTrue($groups->reviewContext(16, 2, 'جهاز قياس الضغط')['suggested']->isEmpty());

        // A grouped product shows its group.
        $this->assertSame($groupId, $groups->reviewContext(12, 2, 'x')['group']->id);
        $this->assertSame(2, $groups->reviewContext(12, 2, 'x')['group']->members);
    }

    public function test_suggestions_match_by_normalized_name_and_by_code_across_vendors(): void
    {
        DB::table('products')->insert(['id' => 14, 'name' => 'Unrelated product', 'user_id' => 3, 'added_by' => 'seller']);
        $suggestions = app(ProductGroupService::class)->suggestions();
        $sets = $suggestions->map(fn ($s) => $s['products']->pluck('id')->sort()->values()->all())->all();
        $this->assertContains([11, 12], $sets);
        $this->assertContains([11, 13], $sets);
        $this->assertCount(2, $sets);
    }

    public function test_oldest_vendor_wins_then_higher_package_then_admin_choice_on_a_full_tie(): void
    {
        // Owner's rule (2026-11-27): the oldest vendor is shown; on the same join day the higher package;
        // only a tie on both is the administration's call.
        $service = app(ProductGroupService::class);
        $this->package(1, 5);
        $group = $service->create('ضغط', [11, 12, 13], 9);
        $row = DB::table('product_groups')->find($group);
        // Seller 1 has the best package but joined last; sellers 2 and 3 joined the same day with no package.
        $this->assertNotSame(11, (int) $row->leader_product_id, 'a newer vendor never wins on package alone');
        $this->assertTrue((bool) $row->needs_admin_decision);

        $this->package(3, 2);
        $service->refresh($group);
        $row = DB::table('product_groups')->find($group);
        $this->assertSame(13, (int) $row->leader_product_id, 'same join day: higher package');
        $this->assertFalse((bool) $row->needs_admin_decision);
        try { $service->setLeader($group, 12); $this->fail('no manual pick without a tie'); } catch (\DomainException) {}

        DB::table('seller_package_subscriptions')->delete();
        $service->refresh($group);
        $service->setLeader($group, 13);
        $row = DB::table('product_groups')->find($group);
        $this->assertSame(13, (int) $row->leader_product_id);
        $this->assertFalse((bool) $row->needs_admin_decision);
        $this->assertStringContainsString('اختيار الإدارة', $row->leader_reason);
        try { $service->setLeader($group, 11); $this->fail('only tied vendors can be picked'); } catch (\DomainException) {}
    }

    public function test_storefront_hides_every_member_except_the_leader(): void
    {
        $service = app(ProductGroupService::class);
        $this->package(2, 3);
        $service->create('ضغط', [11, 12], 9);
        $query = DB::table('products');
        app(\App\Services\VendorAdvertisingAccessService::class)->constrain($query);
        $this->assertSame([12, 13], $query->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_groups_need_two_vendors_and_a_product_belongs_to_one_group(): void
    {
        $service = app(ProductGroupService::class);
        $service->create('ضغط', [11, 12], 9);
        $this->expectException(\DomainException::class);
        $service->create('مكرر', [11, 13], 9);
    }
}

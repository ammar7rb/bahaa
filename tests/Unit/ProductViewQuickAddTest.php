<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\Settings\ProductViewsController;
use App\Models\Admin;
use App\Models\VendorProductWorkspace;
use App\Services\ProductViewCountService;
use App\Services\VendorProductWorkspaceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Adding views from the small window, and the vendor never seeing an administration stop. */
class ProductViewQuickAddTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['products', 'product_view_adjustments', 'product_view_adjustment_batches', 'vendor_product_unpromoted_visits'] as $table) Schema::dropIfExists($table);
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->string('added_by'); $t->unsignedBigInteger('user_id'); $t->string('name');
            $t->integer('status')->default(1); $t->integer('request_status')->default(1); $t->timestamps();
        });
        Schema::create('product_view_adjustments', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('product_id'); $t->unsignedBigInteger('admin_id'); $t->unsignedInteger('amount');
            $t->unsignedBigInteger('batch_id')->nullable(); $t->string('reason', 500)->nullable(); $t->timestamps();
        });
        Schema::create('product_view_adjustment_batches', function (Blueprint $t) {
            $t->id(); $t->uuid('request_key')->unique(); $t->unsignedBigInteger('admin_id'); $t->unsignedBigInteger('vendor_id')->nullable();
            $t->unsignedInteger('amount'); $t->unsignedInteger('product_count'); $t->string('reason', 500); $t->timestamps();
        });
        Schema::create('vendor_product_unpromoted_visits', function (Blueprint $t) {
            $t->unsignedBigInteger('product_id')->primary(); $t->unsignedBigInteger('seller_id'); $t->unsignedBigInteger('visits')->default(0); $t->timestamps();
        });
        DB::table('products')->insert([
            ['id' => 1, 'added_by' => 'seller', 'user_id' => 5, 'name' => 'Syringe', 'status' => 1, 'request_status' => 1],
            ['id' => 2, 'added_by' => 'seller', 'user_id' => 5, 'name' => 'Pending', 'status' => 0, 'request_status' => 0],
        ]);
        DB::table('vendor_product_unpromoted_visits')->insert(['product_id' => 1, 'seller_id' => 5, 'visits' => 15]);
        $admin = new Admin(); $admin->id = 9;
        auth('admin')->setUser($admin);
    }

    private function add(int $productId, int $amount)
    {
        $request = Request::create('/admin/settings/product-views/quick', 'POST', ['product_id' => $productId, 'amount' => $amount]);
        $request->headers->set('Accept', 'application/json');
        return app(ProductViewsController::class)->quick($request, app(ProductViewCountService::class));
    }

    public function test_the_window_adds_views_in_one_step_and_returns_the_new_totals(): void
    {
        $response = $this->add(1, 66);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['actual' => 15, 'added' => 66, 'total' => 81], $response->getData(true)['totals']);
        $this->assertSame(1, DB::table('product_view_adjustment_batches')->count());
        $this->assertSame(9, (int) DB::table('product_view_adjustments')->value('admin_id'));
        $this->assertSame(422, $this->add(2, 10)->getStatusCode(), 'only approved vendor products');
    }

    public function test_the_vendor_sees_a_product_as_active_even_after_the_administration_stops_it(): void
    {
        DB::table('products')->where('id', 1)->update(['status' => 0]);
        $state = new VendorProductWorkspace(); $state->product_id = 1;
        $this->assertTrue(app(VendorProductWorkspaceService::class)->vendorDisplayActive($state));
        $gone = new VendorProductWorkspace(); $gone->product_id = 999;
        $this->assertFalse(app(VendorProductWorkspaceService::class)->vendorDisplayActive($gone));
    }
}

<?php

namespace Tests\Unit;

use App\Models\CompanyMedicalDevice;
use App\Models\Product;
use App\Models\User;
use App\Services\MedicalDeviceCartService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Owner's rule (2026-11-27): after the technical report the customer can buy the device through the normal cart. */
class MedicalDeviceCartTest extends TestCase
{
    private const TABLES = ['company_medical_devices', 'medical_device_report_purchases', 'products', 'carts', 'order_details', 'orders', 'business_settings', 'translations', 'reviews'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES as $table) Schema::dropIfExists($table);
        Schema::create('company_medical_devices', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->text('description')->nullable(); $t->json('images')->nullable(); $t->boolean('is_published')->default(true);
            $t->unsignedInteger('sort_order')->default(1); $t->decimal('price', 24, 3)->nullable(); $t->decimal('report_price', 24, 3)->nullable(); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('medical_device_report_purchases', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('device_id'); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('inquiry_id')->default(0);
            $t->unsignedBigInteger('wallet_transaction_id')->default(0); $t->decimal('amount', 24, 3)->default(0); $t->timestamp('confirmed_at')->nullable();
            $t->timestamp('report_sent_at')->nullable(); $t->timestamp('report_hidden_at')->nullable(); $t->timestamp('purchase_requested_at')->nullable(); $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->string('added_by'); $t->unsignedBigInteger('user_id'); $t->string('name'); $t->string('slug')->nullable(); $t->string('code')->nullable();
            $t->string('product_type')->default('physical'); $t->string('unit')->nullable(); $t->text('details')->nullable(); $t->text('category_ids')->nullable();
            $t->text('images')->nullable(); $t->text('color_image')->nullable(); $t->text('colors')->nullable(); $t->text('attributes')->nullable();
            $t->text('choice_options')->nullable(); $t->text('variation')->nullable(); $t->decimal('unit_price', 24, 3)->default(0); $t->decimal('purchase_price', 24, 3)->default(0);
            $t->decimal('tax', 24, 3)->default(0); $t->string('tax_type')->nullable(); $t->string('tax_model')->nullable(); $t->decimal('discount', 24, 3)->default(0);
            $t->string('discount_type')->nullable(); $t->decimal('shipping_cost', 24, 3)->default(0); $t->boolean('multiply_qty')->default(false);
            $t->integer('current_stock')->default(0); $t->integer('minimum_order_qty')->default(1); $t->integer('status')->default(1); $t->integer('request_status')->default(1);
            $t->string('thumbnail')->nullable(); $t->unsignedBigInteger('medical_device_id')->nullable()->unique(); $t->timestamps();
        });
        Schema::create('carts', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('customer_id'); $t->boolean('is_guest')->default(false); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('orders', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('customer_id'); $t->boolean('is_guest')->default(false); $t->string('order_status')->default('pending'); $t->timestamps(); });
        Schema::create('order_details', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('order_id'); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('business_settings', function (Blueprint $t) { $t->id(); $t->string('type'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('translations', function (Blueprint $t) { $t->id(); $t->string('translationable_type'); $t->unsignedBigInteger('translationable_id'); $t->string('locale'); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('reviews', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('product_id')->nullable(); $t->unsignedBigInteger('delivery_man_id')->nullable(); $t->integer('status')->default(1); $t->timestamps(); });
        DB::table('business_settings')->insert(['type' => 'language', 'value' => '[{"code":"en","default":true,"direction":"ltr"}]']);
        DB::table('company_medical_devices')->insert(['id' => 1, 'name' => 'Scanner', 'price' => 1500, 'report_price' => 800, 'images' => '[]']);
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) Schema::dropIfExists($table);
        parent::tearDown();
    }

    private function report(int $customerId, bool $sent = true): void
    {
        DB::table('medical_device_report_purchases')->insert(['device_id' => 1, 'customer_id' => $customerId, 'confirmed_at' => now(), 'report_sent_at' => $sent ? now() : null]);
    }

    public function test_only_the_customer_with_the_report_may_buy_the_hidden_device_product(): void
    {
        $this->report(7);
        $this->report(8, sent: false);
        $service = app(MedicalDeviceCartService::class);
        $product = $service->product(CompanyMedicalDevice::findOrFail(1));

        $this->assertSame(1, (int) $product->medical_device_id);
        $this->assertSame(1500.0, (float) $product->unit_price);
        $this->assertSame('admin', $product->added_by);
        $this->assertSame($product->id, $service->product(CompanyMedicalDevice::findOrFail(1))->id, 'one product per device');

        $this->assertTrue($service->customerMayBuy($product, 7));
        $this->assertFalse($service->customerMayBuy($product, 8), 'report not sent yet');
        $this->assertFalse($service->customerMayBuy($product, null), 'guests never');
        $this->assertSame('available', $service->state(CompanyMedicalDevice::findOrFail(1), 7)['state']);
        $this->assertSame('unavailable', $service->state(CompanyMedicalDevice::findOrFail(1), 8)['state']);

        DB::table('carts')->insert(['customer_id' => 7, 'product_id' => $product->id]);
        $this->assertSame('in_cart', $service->state(CompanyMedicalDevice::findOrFail(1), 7)['state']);
    }

    public function test_the_device_product_is_hidden_from_the_store_except_for_its_customer(): void
    {
        $this->report(7);
        $service = app(MedicalDeviceCartService::class);
        $product = $service->product(CompanyMedicalDevice::findOrFail(1));
        $listed = fn () => Product::query()->where(fn ($q) => $q->whereNull('medical_device_id')
            ->when($service->viewerDeviceIds(), fn ($own, $ids) => $own->orWhereIn('medical_device_id', $ids)))->pluck('id')->all();

        $this->assertNotContains($product->id, $listed(), 'a visitor never sees it');
        $other = new User(); $other->id = 99;
        auth('customer')->setUser($other);
        $this->assertNotContains($product->id, $listed(), 'another customer never sees it');
        $owner = new User(); $owner->id = 7;
        auth('customer')->setUser($owner);
        $this->assertContains($product->id, $listed(), 'its customer keeps it in cart and checkout');
    }

    public function test_adding_before_the_report_is_refused(): void
    {
        $this->report(8, sent: false);
        $this->expectException(ValidationException::class);
        app(MedicalDeviceCartService::class)->addToCart(1, 8);
    }
}

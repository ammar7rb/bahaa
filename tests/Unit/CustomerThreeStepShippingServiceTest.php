<?php

namespace Tests\Unit;

use App\Services\CustomerThreeStepShippingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerThreeStepShippingServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('shipping_methods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type')->default('admin');
            $table->string('title')->nullable();
            $table->decimal('cost', 24, 3)->default(0);
            $table->string('duration')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $settings = [
            'customer_three_step_shipping_status' => '1',
            'customer_shipping_sigma_status' => '1',
            'customer_shipping_sigma_title' => 'Sigma Delivery',
            'shipping_promise_sigma_mode' => 'range',
            'shipping_promise_sigma_min_days' => '2',
            'shipping_promise_sigma_max_days' => '7',
            'customer_shipping_normal_status' => '1',
            'customer_shipping_normal_title' => 'Normal Delivery',
            'shipping_promise_normal_mode' => 'range',
            'shipping_promise_normal_min_days' => '7',
            'shipping_promise_normal_max_days' => '14',
        ];

        foreach ($settings as $type => $value) {
            DB::table('business_settings')->insert([
                'type' => $type,
                'value' => $value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Cache::flush();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('carts');
        foreach (['products', 'translations', 'reviews'] as $table) Schema::dropIfExists($table);
        Cache::flush();
        Schema::dropIfExists('shipping_methods');
        Schema::dropIfExists('business_settings');
        parent::tearDown();
    }

    public function test_sigma_and_normal_have_the_admin_configured_delivery_ranges(): void
    {
        $service = app(CustomerThreeStepShippingService::class);
        $options = $service->getThreeStepOptionsWithAvailability();

        $this->assertCount(2, $options);
        $this->assertSame(['sigma', 'normal'], $options->pluck('option_key')->all());
        $this->assertSame('2-7 أيام عمل', $options->firstWhere('option_key', 'sigma')['duration']);
        $this->assertSame('7-14 أيام عمل', $options->firstWhere('option_key', 'normal')['duration']);
    }

    public function test_fixed_tariff_selection_matches_preview_without_route_coordinates(): void
    {
        Schema::create('carts', function (Blueprint $table): void {
            $table->id();
            $table->string('cart_group_id');
            $table->string('product_type');
            $table->boolean('is_checked');
        });
        $address = ['country' => 'Egypt', 'state' => 'Cairo'];
        $zones = \Mockery::mock(\App\Services\EgyptShippingRateService::class);
        $zones->shouldReceive('isEgyptAddress')->andReturn(true);
        $zones->shouldReceive('hasConfiguredRates')->andReturn(true);
        $zones->shouldReceive('pricingDistanceFromDispatch')->andReturn(0.0);
        $zones->shouldReceive('quote')->andReturnUsing(fn ($address, $option) => ['total' => $option === 'normal' ? 80.0 : 240.0]);
        $this->app->instance(\App\Services\EgyptShippingRateService::class, $zones);

        $service = app(CustomerThreeStepShippingService::class);
        $preview = $service->quoteAutomaticDistanceDeliveryOptions('test-group', $address);
        foreach (['normal' => 80.0, 'sigma' => 240.0] as $key => $expected) {
            $method = $service->resolveSelectableMethod($preview['options'][$key]['method']->id);
            $this->assertNotNull($method);
            $this->assertSame($expected, $preview['options'][$key]['cost']);
            $this->assertSame($expected, $service->calculateCartGroupCost('test-group', $method, $address));
        }
    }

    private function twoVendorBasket(): void
    {
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([['code' => 'en', 'default' => true, 'direction' => 'ltr']])]);
        Cache::flush();
        Schema::create('translations', function (Blueprint $t) { $t->id(); $t->string('translationable_type'); $t->integer('translationable_id'); $t->string('locale'); $t->string('key')->nullable(); $t->text('value')->nullable(); });
        Schema::create('reviews', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->integer('delivery_man_id')->nullable(); $t->integer('status')->default(1); });
        Schema::create('products', function (Blueprint $table): void {
            $table->id(); $table->boolean('is_credit_listing')->default(false); $table->boolean('status')->default(true);
            $table->decimal('normal_shipping_cost', 12, 3)->nullable(); $table->decimal('next_day_shipping_cost', 12, 3)->nullable();
        });
        Schema::create('carts', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('customer_id'); $table->boolean('is_guest')->default(false);
            $table->unsignedBigInteger('product_id'); $table->string('cart_group_id'); $table->string('product_type')->default('physical');
            $table->boolean('is_checked')->default(true); $table->integer('quantity')->default(1);
        });
        DB::table('products')->insert([['id' => 1, 'normal_shipping_cost' => 10, 'next_day_shipping_cost' => 20], ['id' => 2, 'normal_shipping_cost' => 30, 'next_day_shipping_cost' => 40]]);
        DB::table('carts')->insert([
            ['customer_id' => 42, 'product_id' => 1, 'cart_group_id' => 'group-a', 'quantity' => 6],
            ['customer_id' => 42, 'product_id' => 2, 'cart_group_id' => 'group-b', 'quantity' => 1],
        ]);
    }

    public function test_two_vendor_checkout_pays_one_zone_delivery(): void
    {
        $this->twoVendorBasket();
        $zones = \Mockery::mock(\App\Services\EgyptShippingRateService::class);
        $zones->shouldReceive('isEgyptAddress')->andReturn(true);
        $zones->shouldReceive('hasConfiguredRates')->andReturn(true);
        $zones->shouldReceive('pricingDistanceFromDispatch')->andReturn(0.0);
        $zones->shouldReceive('quote')->andReturn(['total' => 120.0]);
        $this->app->instance(\App\Services\EgyptShippingRateService::class, $zones);

        $service = app(CustomerThreeStepShippingService::class);
        $address = ['country' => 'Egypt', 'state' => 'Cairo'];
        $a = $service->quoteAutomaticDistanceDeliveryOptions('group-a', $address)['options']['normal']['cost'];
        $b = $service->quoteAutomaticDistanceDeliveryOptions('group-b', $address)['options']['normal']['cost'];
        $this->assertSame(60.0, $a);
        $this->assertSame(60.0, $b);
    }

    public function test_two_vendor_checkout_applies_the_quantity_surcharge_once(): void
    {
        $this->twoVendorBasket();
        foreach (['customer_product_shipping_quantity_threshold' => '5', 'customer_product_shipping_extra_charge_type' => 'fixed', 'customer_product_shipping_extra_charge_value' => '9'] as $type => $value) {
            DB::table('business_settings')->insert(['type' => $type, 'value' => $value]);
        }
        Cache::flush();
        $zones = \Mockery::mock(\App\Services\EgyptShippingRateService::class);
        $zones->shouldReceive('isEgyptAddress')->andReturn(true);
        $zones->shouldReceive('hasConfiguredRates')->andReturn(false);
        $this->app->instance(\App\Services\EgyptShippingRateService::class, $zones);

        $service = app(CustomerThreeStepShippingService::class);
        $service->syncMethods();
        $normal = $service->getThreeStepOptionsWithAvailability()->firstWhere('option_key', 'normal');
        $method = $service->resolveSelectableMethod($normal['id']);
        $address = ['country' => 'Egypt', 'state' => 'Cairo'];
        // Rates: 6 x 10 + 1 x 30 = 90, plus one fixed surcharge of 9 for 7 items = 99 in total.
        $a = $service->calculateCartGroupCost('group-a', $method, $address);
        $b = $service->calculateCartGroupCost('group-b', $method, $address);
        $this->assertEqualsWithDelta(99.0, $a + $b, 0.0001);
        $this->assertEqualsWithDelta(66.0, $a, 0.0001);
        $this->assertEqualsWithDelta(33.0, $b, 0.0001);
    }
}

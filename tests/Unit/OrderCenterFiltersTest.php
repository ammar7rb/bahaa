<?php

namespace Tests\Unit;

use App\Support\OrderCenterFilters;
use Tests\TestCase;

class OrderCenterFiltersTest extends TestCase
{
    public function test_grouped_queues_include_the_underlying_states(): void
    {
        \Illuminate\Support\Facades\Schema::create('orders', function ($table) { $table->id(); $table->string('order_status'); });
        \Illuminate\Support\Facades\Schema::create('order_work_items', function ($table) { $table->id(); $table->integer('order_id'); $table->string('status'); });
        \Illuminate\Support\Facades\DB::table('orders')->insert([['id'=>1,'order_status'=>'processing'],['id'=>2,'order_status'=>'failed']]);
        foreach (['sent_to_vendor','overdue','accepted','rejected','canceled','completed'] as $i=>$status) {
            \Illuminate\Support\Facades\DB::table('order_work_items')->insert(['id'=>$i+1,'order_id'=>1,'status'=>$status]);
        }
        \Illuminate\Support\Facades\DB::table('order_work_items')->insert(['id'=>7,'order_id'=>2,'status'=>'accepted']);
        $method = new \ReflectionMethod(\App\Http\Controllers\Admin\Order\OrderCenterController::class, 'applyQueue');
        foreach (['waiting_vendor'=>[1,2],'active'=>[3],'stopped'=>[4,5,7],'completed'=>[6]] as $queue=>$expected) {
            $query = \App\Models\OrderWorkItem::query();
            $method->invoke(app(\App\Http\Controllers\Admin\Order\OrderCenterController::class), $query, $queue);
            $this->assertSame($expected, $query->orderBy('id')->pluck('id')->all());
        }
    }

    public function test_old_filters_resolve_to_the_seven_visible_groups(): void
    {
        $this->assertCount(7, OrderCenterFilters::OPTIONS);
        $this->assertSame('guests', OrderCenterFilters::normalize('guests'));
        foreach (['sent_to_vendor'=>'waiting_vendor','overdue'=>'waiting_vendor','accepted'=>'active','processing'=>'active','out_for_delivery'=>'active','canceled'=>'stopped','failed'=>'stopped','returned'=>'stopped','rejected'=>'stopped','history'=>'completed'] as $old=>$group) {
            $this->assertSame($group, OrderCenterFilters::normalize($old));
        }
        $this->assertSame('all', OrderCenterFilters::normalize('invalid'));
    }

    public function test_guest_queue_includes_the_first_order_of_an_account_created_at_checkout(): void
    {
        \Illuminate\Support\Facades\Schema::create('users', function ($table) { $table->id(); $table->string('onboarding_journey')->nullable(); $table->string('first_checkout_operation_id')->nullable(); });
        \Illuminate\Support\Facades\Schema::create('orders', function ($table) { $table->id(); $table->integer('customer_id')->nullable(); $table->boolean('is_guest')->default(false); $table->string('customer_checkout_operation_id')->nullable(); $table->string('order_status')->default('pending'); });
        \Illuminate\Support\Facades\Schema::create('order_work_items', function ($table) { $table->id(); $table->integer('order_id'); $table->string('status'); });
        \Illuminate\Support\Facades\DB::table('users')->insert([['id' => 1, 'onboarding_journey' => 'checkout_first', 'first_checkout_operation_id' => 'op-1'], ['id' => 2, 'onboarding_journey' => 'standard', 'first_checkout_operation_id' => null]]);
        \Illuminate\Support\Facades\DB::table('orders')->insert([
            ['id' => 10, 'customer_id' => 1, 'is_guest' => 0, 'customer_checkout_operation_id' => 'op-1'],
            ['id' => 11, 'customer_id' => 1, 'is_guest' => 0, 'customer_checkout_operation_id' => 'op-2'],
            ['id' => 12, 'customer_id' => 2, 'is_guest' => 0, 'customer_checkout_operation_id' => 'op-9'],
            ['id' => 13, 'customer_id' => null, 'is_guest' => 1, 'customer_checkout_operation_id' => null],
        ]);
        foreach ([10, 11, 12, 13] as $i => $orderId) \Illuminate\Support\Facades\DB::table('order_work_items')->insert(['id' => $i + 1, 'order_id' => $orderId, 'status' => 'awaiting_admin']);
        $method = new \ReflectionMethod(\App\Http\Controllers\Admin\Order\OrderCenterController::class, 'applyQueue');
        $query = \App\Models\OrderWorkItem::query();
        $method->invoke(app(\App\Http\Controllers\Admin\Order\OrderCenterController::class), $query, 'guests');
        $this->assertSame([10, 13], $query->orderBy('order_id')->pluck('order_id')->map(fn ($id) => (int) $id)->all());
    }
}

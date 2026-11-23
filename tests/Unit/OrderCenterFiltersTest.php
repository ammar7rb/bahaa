<?php

namespace Tests\Unit;

use App\Support\OrderCenterFilters;
use Tests\TestCase;

class OrderCenterFiltersTest extends TestCase
{
    public function test_grouped_queues_include_the_underlying_states(): void
    {
        \Illuminate\Support\Facades\Schema::create('orders', function ($table) { $table->id(); $table->string('order_status'); });
        \Illuminate\Support\Facades\Schema::create('order_work_items', function ($table) { $table->id(); $table->integer('order_id'); $table->string('status'); $table->timestamp('vendor_response_due_at')->nullable(); });
        \Illuminate\Support\Facades\DB::table('orders')->insert([['id'=>1,'order_status'=>'processing'],['id'=>2,'order_status'=>'failed'],['id'=>3,'order_status'=>'canceled']]);
        foreach (['sent_to_vendor','overdue','accepted','rejected','canceled','completed','awaiting_admin'] as $i=>$status) {
            \Illuminate\Support\Facades\DB::table('order_work_items')->insert(['id'=>$i+1,'order_id'=>1,'status'=>$status,'vendor_response_due_at'=>null]);
        }
        \Illuminate\Support\Facades\DB::table('order_work_items')->insert([
            ['id'=>8,'order_id'=>2,'status'=>'accepted','vendor_response_due_at'=>null],
            // Sent more than 24h ago without an answer: suspended, not sent.
            ['id'=>9,'order_id'=>1,'status'=>'sent_to_vendor','vendor_response_due_at'=>now()->subHour()],
            // The customer canceled before the admin review: canceled, not active.
            ['id'=>10,'order_id'=>3,'status'=>'awaiting_admin','vendor_response_due_at'=>null],
        ]);
        $method = new \ReflectionMethod(\App\Http\Controllers\Admin\Order\OrderCenterController::class, 'applyQueue');
        foreach (['awaiting_admin'=>[7],'sent_to_vendor'=>[1],'overdue'=>[2,9],'accepted'=>[3],'canceled'=>[4,5,8,10],'completed'=>[6]] as $queue=>$expected) {
            $query = \App\Models\OrderWorkItem::query();
            $method->invoke(app(\App\Http\Controllers\Admin\Order\OrderCenterController::class), $query, $queue);
            $this->assertSame($expected, $query->orderBy('id')->pluck('id')->all());
        }
    }

    public function test_old_filters_resolve_to_the_seven_visible_groups(): void
    {
        $this->assertSame(['all','awaiting_admin','sent_to_vendor','accepted','overdue','canceled','completed'], array_keys(OrderCenterFilters::OPTIONS));
        $this->assertSame('طلبات نشطة', OrderCenterFilters::OPTIONS['awaiting_admin'][0]);
        foreach (['guests'=>'awaiting_admin','waiting_vendor'=>'sent_to_vendor','active'=>'accepted','processing'=>'accepted','out_for_delivery'=>'accepted','stopped'=>'canceled','failed'=>'canceled','returned'=>'canceled','rejected'=>'canceled','history'=>'completed'] as $old=>$group) {
            $this->assertSame($group, OrderCenterFilters::normalize($old));
        }
        $this->assertSame('all', OrderCenterFilters::normalize('invalid'));
    }

    public function test_active_queue_includes_guest_and_registered_orders_awaiting_review(): void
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
        $method->invoke(app(\App\Http\Controllers\Admin\Order\OrderCenterController::class), $query, 'awaiting_admin');
        $this->assertSame([10, 11, 12, 13], $query->orderBy('order_id')->pluck('order_id')->map(fn ($id) => (int) $id)->all());
    }
}

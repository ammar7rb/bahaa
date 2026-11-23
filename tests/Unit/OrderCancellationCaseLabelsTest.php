<?php

namespace Tests\Unit;

use App\Models\OrderWorkItem;
use App\Services\OrderCancellationCaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderCancellationCaseLabelsTest extends TestCase
{
    public function test_each_stopped_product_says_who_stopped_it(): void
    {
        Schema::create('orders', function ($table) { $table->id(); $table->string('order_status'); });
        Schema::create('order_work_items', function ($table) { $table->id(); $table->integer('order_id'); $table->integer('order_detail_id'); $table->string('status'); });
        Schema::create('order_logistics_events', function ($table) { $table->id(); $table->integer('order_id'); $table->string('order_status')->nullable(); $table->string('actor_type')->nullable(); });
        DB::table('orders')->insert([
            ['id' => 1, 'order_status' => 'canceled'], ['id' => 2, 'order_status' => 'canceled'],
            ['id' => 3, 'order_status' => 'returned'], ['id' => 4, 'order_status' => 'confirmed'], ['id' => 5, 'order_status' => 'confirmed'],
        ]);
        DB::table('order_logistics_events')->insert([
            ['order_id' => 1, 'order_status' => 'canceled', 'actor_type' => 'admin'],
            ['order_id' => 1, 'order_status' => 'canceled', 'actor_type' => 'customer'],
            ['order_id' => 2, 'order_status' => 'canceled', 'actor_type' => 'admin'],
        ]);
        foreach ([[1, 1, 'awaiting_admin'], [2, 2, 'sent_to_vendor'], [3, 3, 'accepted'], [4, 4, 'rejected'], [5, 5, 'accepted']] as [$id, $order, $status]) {
            DB::table('order_work_items')->insert(['id' => $id, 'order_id' => $order, 'order_detail_id' => $id, 'status' => $status]);
        }

        $labels = app(OrderCancellationCaseService::class)->labels(OrderWorkItem::with('order')->orderBy('id')->get());

        $this->assertSame([1 => 'ألغاه العميل', 2 => 'ألغته الإدارة', 3 => 'مرتجع', 4 => 'رفضه التاجر قبل القبول'], $labels->all());
    }
}

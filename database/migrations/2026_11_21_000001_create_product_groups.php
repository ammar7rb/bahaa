<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The same product offered by several vendors. The administration links the
 * products into a group; one product (the leader) is shown publicly and orders
 * can be routed by the administration to any vendor in the group.
 * Additive only: no existing column or row is changed.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('product_groups')) {
            Schema::create('product_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name', 255);
                // Administration's choice; null means "use the automatic ranking".
                $table->unsignedBigInteger('admin_leader_product_id')->nullable();
                // Materialized result used by the storefront query (admin choice or ranking winner).
                $table->unsignedBigInteger('leader_product_id')->nullable()->index();
                $table->boolean('needs_admin_decision')->default(false);
                $table->string('leader_reason', 255)->nullable();
                $table->unsignedBigInteger('created_by_admin_id')->nullable();
                $table->timestamp('ranked_at')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('product_group_items')) {
            Schema::create('product_group_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_group_id')->index();
                $table->unsignedBigInteger('product_id')->unique();
                $table->unsignedBigInteger('seller_id')->nullable()->index();
                $table->unsignedBigInteger('added_by_admin_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_group_items');
        Schema::dropIfExists('product_groups');
    }
};

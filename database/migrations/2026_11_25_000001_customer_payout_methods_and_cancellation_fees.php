<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer withdrawals go to a payout method the customer added and the
 * administration approved (mobile wallet, InstaPay or bank account), and an
 * administrative cancellation records the fee kept from the refunded amount.
 * Additive only: new table, nullable columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('customer_payout_methods')) {
            Schema::create('customer_payout_methods', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id')->index();
                $table->string('type', 20); // mobile_wallet | instapay | bank
                $table->json('details');
                $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_note')->nullable();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('customer_wallet_withdrawals')) {
            Schema::table('customer_wallet_withdrawals', function (Blueprint $table) {
                if (!Schema::hasColumn('customer_wallet_withdrawals', 'payout_method_id')) $table->unsignedBigInteger('payout_method_id')->nullable()->index();
                if (!Schema::hasColumn('customer_wallet_withdrawals', 'payout_details')) $table->json('payout_details')->nullable();
            });
        }
        if (Schema::hasTable('order_admin_purchase_refunds')) {
            Schema::table('order_admin_purchase_refunds', function (Blueprint $table) {
                if (!Schema::hasColumn('order_admin_purchase_refunds', 'gross_amount')) $table->decimal('gross_amount', 24, 3)->nullable();
                if (!Schema::hasColumn('order_admin_purchase_refunds', 'fee_amount')) $table->decimal('fee_amount', 24, 3)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_admin_purchase_refunds')) {
            Schema::table('order_admin_purchase_refunds', function (Blueprint $table) {
                foreach (['gross_amount', 'fee_amount'] as $column) if (Schema::hasColumn('order_admin_purchase_refunds', $column)) $table->dropColumn($column);
            });
        }
        if (Schema::hasTable('customer_wallet_withdrawals')) {
            Schema::table('customer_wallet_withdrawals', function (Blueprint $table) {
                foreach (['payout_method_id', 'payout_details'] as $column) if (Schema::hasColumn('customer_wallet_withdrawals', $column)) $table->dropColumn($column);
            });
        }
        Schema::dropIfExists('customer_payout_methods');
    }
};

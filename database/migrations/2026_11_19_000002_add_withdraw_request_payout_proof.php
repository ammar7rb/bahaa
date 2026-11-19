<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('withdraw_requests') && !Schema::hasColumn('withdraw_requests', 'payout_proof')) {
            Schema::table('withdraw_requests', function (Blueprint $table) {
                // Optional transfer receipt uploaded by administration; stored on the private disk.
                $table->string('payout_proof', 255)->nullable()->after('payout_reference');
                $table->timestamp('paid_at')->nullable()->after('payout_proof');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('withdraw_requests') && Schema::hasColumn('withdraw_requests', 'payout_proof')) {
            Schema::table('withdraw_requests', function (Blueprint $table) {
                $table->dropColumn(['payout_proof', 'paid_at']);
            });
        }
    }
};

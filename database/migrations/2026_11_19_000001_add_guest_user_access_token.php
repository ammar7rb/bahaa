<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('guest_users') && !Schema::hasColumn('guest_users', 'access_token_hash')) {
            Schema::table('guest_users', function (Blueprint $table) {
                // SHA-256 of the secret returned once by /api/v1/get-guest-id.
                $table->string('access_token_hash', 64)->nullable()->after('fcm_token');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('guest_users') && Schema::hasColumn('guest_users', 'access_token_hash')) {
            Schema::table('guest_users', function (Blueprint $table) {
                $table->dropColumn('access_token_hash');
            });
        }
    }
};

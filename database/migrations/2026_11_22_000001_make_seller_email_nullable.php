<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor registration treats email as optional (web and API), but the column
 * was still NOT NULL, so signing up without an email failed with a 500.
 * The unique index stays: MySQL allows many NULLs under a unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sellers') || !Schema::hasColumn('sellers', 'email')) {
            return;
        }
        Schema::table('sellers', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Only restore NOT NULL when no vendor relies on the optional email.
        if (!Schema::hasTable('sellers') || DB::table('sellers')->whereNull('email')->exists()) {
            return;
        }
        Schema::table('sellers', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });
    }
};

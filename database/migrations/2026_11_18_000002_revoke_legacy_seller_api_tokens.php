<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('sellers')->whereNotNull('auth_token')->update(['auth_token' => null]);
    }

    public function down(): void
    {
        // Sellers obtain new credentials by signing in.
    }
};

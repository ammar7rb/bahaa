<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Legacy routes let clients write codes to this table.
        DB::table('phone_or_email_verifications')->delete();
    }

    public function down(): void
    {
        // Verification codes must be reissued.
    }
};

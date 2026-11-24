<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How the Sigma (express) price of each Egypt shipping rate is decided:
 * x3 / x5 = that many times the normal price, manual = the stored sigma_cost.
 * Existing rows keep today's behaviour (x3).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('egypt_shipping_zone_rates') || Schema::hasColumn('egypt_shipping_zone_rates', 'sigma_pricing')) {
            return;
        }
        Schema::table('egypt_shipping_zone_rates', function (Blueprint $table) {
            $table->string('sigma_pricing', 10)->default('x3')->after('sigma_cost');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('egypt_shipping_zone_rates') && Schema::hasColumn('egypt_shipping_zone_rates', 'sigma_pricing')) {
            Schema::table('egypt_shipping_zone_rates', function (Blueprint $table) {
                $table->dropColumn('sigma_pricing');
            });
        }
    }
};

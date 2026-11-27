<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A company medical device is sold through a hidden company product so the customer who received
 * the technical report can add it to the normal cart and pay at checkout. The product never shows
 * in the store (Product::scopeActive skips it) and only that customer can add it (CartManager).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('products', 'medical_device_id')) return;
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('medical_device_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('products', 'medical_device_id')) return;
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['medical_device_id']);
            $table->dropColumn('medical_device_id');
        });
    }
};

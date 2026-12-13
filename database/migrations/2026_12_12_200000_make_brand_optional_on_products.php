<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Products (and therefore report lines) may exist without a brand, e.g. after a NAME + SKU import. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->change();
        });

        Schema::table('report_items', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Only reversible when every product and report line has a brand again.
        Schema::table('report_items', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable(false)->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable(false)->change();
        });
    }
};

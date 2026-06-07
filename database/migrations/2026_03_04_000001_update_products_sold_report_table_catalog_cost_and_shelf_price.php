<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align products_sold_report with mysql_raw_query/products_sold_query.sql:
     * - Rename unit_price → shelf_price
     * - Add catalog cost columns (unit_catalog_cost, line_catalog_cost, order_catalog_cost)
     */
    public function up(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->renameColumn('unit_price', 'shelf_price');
        });

        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->decimal('unit_catalog_cost', 12, 4)->nullable()->after('order_cost');
            $table->decimal('line_catalog_cost', 12, 2)->nullable()->after('unit_catalog_cost');
            $table->decimal('order_catalog_cost', 12, 2)->nullable()->after('line_catalog_cost');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->dropColumn(['unit_catalog_cost', 'line_catalog_cost', 'order_catalog_cost']);
        });

        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->renameColumn('shelf_price', 'unit_price');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align products_sold_report with mysql_raw_query/products_sold_query.sql:
     * - Rename shelf_price → unit_shelf_price
     * - Add line_shelf_price
     */
    public function up(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->renameColumn('shelf_price', 'unit_shelf_price');
        });

        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->decimal('line_shelf_price', 12, 2)->nullable()->after('unit_shelf_price');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->dropColumn('line_shelf_price');
        });

        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->renameColumn('unit_shelf_price', 'shelf_price');
        });
    }
};


<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align products_sold_report with mysql_raw_query/products_sold_query.sql:
     * - Add seal_broken_unit_count, left_store_unit_count, unsellable_unit_count
     *   (from soi_return_counts join; NULL for TRANSACTION/PURCHASE_RECEIPT).
     */
    public function up(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->unsignedInteger('seal_broken_unit_count')->nullable()->after('category');
            $table->unsignedInteger('left_store_unit_count')->nullable()->after('seal_broken_unit_count');
            $table->unsignedInteger('unsellable_unit_count')->nullable()->after('left_store_unit_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->dropColumn([
                'seal_broken_unit_count',
                'left_store_unit_count',
                'unsellable_unit_count',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align products_sold_report with mysql_raw_query/products_sold_query.sql:
     * - Add line_total_discounts (line_price_pre_discount_pre_tax - line_price_post_discount_pre_tax, with void handling).
     */
    public function up(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->decimal('line_total_discounts', 12, 2)->nullable()->after('coupon_cart_discount_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->dropColumn('line_total_discounts');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align products_sold_report with mysql_raw_query/products_sold_query.sql:
     * - Add order_debit_fee (from Payomi ptl)
     * - Drop order_debit_cash_back (no longer in query output)
     */
    public function up(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->decimal('order_debit_fee', 12, 2)->nullable()->after('order_debit_received');
        });

        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->dropColumn('order_debit_cash_back');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->decimal('order_debit_cash_back', 12, 2)->nullable()->after('order_other_received');
        });

        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->dropColumn('order_debit_fee');
        });
    }
};

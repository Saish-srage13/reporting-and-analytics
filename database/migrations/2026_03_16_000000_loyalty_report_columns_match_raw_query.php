<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align customer_loyalty_report columns with raw query: add credit_rewards_percentage,
     * rename receipt_id -> order_id, sale_store_id -> store_id, sale_store -> store_name.
     */
    public function up(): void
    {
        Schema::table('customer_loyalty_report', function (Blueprint $table) {
            $table->decimal('credit_rewards_percentage', 10, 2)->nullable()->after('credit_accrued_redeemed');
        });

        Schema::table('customer_loyalty_report', function (Blueprint $table) {
            $table->integer('order_id')->nullable()->after('employee_name');
            $table->unsignedBigInteger('store_id')->nullable()->after('order_id');
            $table->string('store_name', 512)->nullable()->after('store_id');
        });

        // Copy data then drop old columns (avoid renameColumn/doctrine dependency)
        \Illuminate\Support\Facades\DB::statement('
            UPDATE customer_loyalty_report
            SET order_id = receipt_id,
                store_id = sale_store_id,
                store_name = sale_store
        ');
        Schema::table('customer_loyalty_report', function (Blueprint $table) {
            $table->dropColumn(['receipt_id', 'sale_store_id', 'sale_store']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_loyalty_report', function (Blueprint $table) {
            $table->integer('receipt_id')->nullable()->after('employee_name');
            $table->integer('sale_store_id')->nullable()->after('receipt_id');
            $table->string('sale_store', 512)->nullable()->after('sale_store_id');
        });
        \Illuminate\Support\Facades\DB::statement('
            UPDATE customer_loyalty_report
            SET receipt_id = order_id,
                sale_store_id = store_id,
                sale_store = store_name
        ');
        Schema::table('customer_loyalty_report', function (Blueprint $table) {
            $table->dropColumn(['order_id', 'store_id', 'store_name']);
        });
        Schema::table('customer_loyalty_report', function (Blueprint $table) {
            $table->dropColumn('credit_rewards_percentage');
        });
    }
};

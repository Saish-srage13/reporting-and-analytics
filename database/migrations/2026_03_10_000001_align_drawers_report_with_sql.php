<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align drawers_report table with output of mysql_raw_query/drawers_report.sql:
     * add new columns and drop columns no longer returned by the query.
     */
    public function up(): void
    {
        Schema::table('drawers_report', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id')->nullable()->after('name');
            $table->string('store_name', 255)->nullable()->after('store_id');
            $table->unsignedTinyInteger('is_void')->nullable()->after('receipt_id');
            $table->decimal('debit_sales_collected', 15, 2)->nullable()->after('debit_tips');
            $table->decimal('debit_recorded_tender', 15, 2)->nullable()->after('debit_sales_collected');
            $table->decimal('debit_change_given', 15, 2)->nullable()->after('debit_recorded_tender');
            $table->unsignedTinyInteger('drawer_popped')->nullable()->after('dropped_reason');
            $table->decimal('cash_sales_collected', 15, 2)->nullable()->after('pop_reason_custom_notes');
            $table->decimal('cash_recorded_tender', 15, 2)->nullable()->after('cash_sales_collected');
        });

        Schema::table('drawers_report', function (Blueprint $table) {
            $table->dropColumn([
                'cash_correct',
                'debit_correct',
                'prepaid_correct',
                'active',
                'prepaid_balance',
                'payout_balance',
                'payout_reason',
                'payin_balance',
                'payin_reason',
                'payout_amount',
                '_payout_reason',
                'payin_amount',
                '_payin_reason',
                'number_of_pops',
                'cash_collected',
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('drawers_report', function (Blueprint $table) {
            $table->string('cash_correct', 16)->nullable();
            $table->string('debit_correct', 16)->nullable();
            $table->string('prepaid_correct', 16)->nullable();
            $table->string('active', 32)->nullable();
            $table->decimal('prepaid_balance', 15, 4)->nullable();
            $table->decimal('payout_balance', 15, 4)->nullable();
            $table->text('payout_reason')->nullable();
            $table->decimal('payin_balance', 15, 4)->nullable();
            $table->text('payin_reason')->nullable();
            $table->decimal('payout_amount', 15, 4)->nullable();
            $table->text('_payout_reason')->nullable();
            $table->decimal('payin_amount', 15, 4)->nullable();
            $table->text('_payin_reason')->nullable();
            $table->unsignedInteger('number_of_pops')->nullable();
            $table->decimal('cash_collected', 15, 4)->nullable();
        });

        Schema::table('drawers_report', function (Blueprint $table) {
            $table->dropColumn([
                'store_id',
                'store_name',
                'is_void',
                'debit_sales_collected',
                'debit_recorded_tender',
                'debit_change_given',
                'drawer_popped',
                'cash_sales_collected',
                'cash_recorded_tender',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Add total_debits_balance, debit_tips_balance, debit_cash_back_balance to
     * drawers_report to match mysql_raw_query/drawers_report.sql output.
     */
    public function up(): void
    {
        Schema::table('drawers_report', function (Blueprint $table) {
            $table->decimal('total_debits_balance', 15, 2)->nullable()->after('debit_change_given');
            $table->decimal('debit_tips_balance', 15, 2)->nullable()->after('total_debits_balance');
            $table->decimal('debit_cash_back_balance', 15, 2)->nullable()->after('debit_tips_balance');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('drawers_report', function (Blueprint $table) {
            $table->dropColumn([
                'total_debits_balance',
                'debit_tips_balance',
                'debit_cash_back_balance',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align with raw query: add debit_fee (from ptl), drop debit_cash_back (commented out in SELECT).
     */
    public function up(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->decimal('debit_fee', 12, 2)->nullable()->after('debit_received');
        });

        Schema::table('transactions_report', function (Blueprint $table) {
            $table->dropColumn('debit_cash_back');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->decimal('debit_cash_back', 12, 2)->nullable()->after('other_received');
        });

        Schema::table('transactions_report', function (Blueprint $table) {
            $table->dropColumn('debit_fee');
        });
    }
};

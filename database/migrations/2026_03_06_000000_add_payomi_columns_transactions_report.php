<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Add Payomi/debit card metadata columns (from ptl subquery); debit_tip now from ptl.
     */
    public function up(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->string('debit_card_name', 255)->nullable()->after('last_4_of_debit_card');
            $table->string('debit_card_expiry', 32)->nullable()->after('debit_card_name');
            $table->string('payomi_transaction_id', 128)->nullable()->after('debit_card_expiry');
            $table->string('payomi_from_uid', 128)->nullable()->after('payomi_transaction_id');
            $table->string('payomi_muid', 128)->nullable()->after('payomi_from_uid');
            $table->string('payomi_tid', 128)->nullable()->after('payomi_muid');
            $table->dateTime('debit_transaction_datetime')->nullable()->after('payomi_tid');
            $table->string('payomi_transaction_state', 64)->nullable()->after('debit_transaction_datetime');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->dropColumn([
                'debit_card_name',
                'debit_card_expiry',
                'payomi_transaction_id',
                'payomi_from_uid',
                'payomi_muid',
                'payomi_tid',
                'debit_transaction_datetime',
                'payomi_transaction_state',
            ]);
        });
    }
};

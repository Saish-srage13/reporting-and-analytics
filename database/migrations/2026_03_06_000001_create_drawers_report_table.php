<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Drawers report: one row per register_activity_log.id, populated from
     * mysql_raw_query/drawers_report.sql.
     */
    public function up(): void
    {
        Schema::create('drawers_report', function (Blueprint $table) {
            $table->unsignedBigInteger('activity_log_id')->primary();

            $table->unsignedInteger('register_id')->nullable();
            $table->unsignedInteger('session_id')->nullable();

            $table->timestamp('date_time')->nullable();
            $table->string('name', 255)->nullable();
            $table->text('rooms')->nullable();
            $table->string('performed_by_name', 512)->nullable();
            $table->string('operation', 64)->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('receipt_id')->nullable();

            $table->timestamp('open_time')->nullable();
            $table->string('opened_by', 512)->nullable();
            $table->timestamp('close_time')->nullable();
            $table->string('closed_by', 512)->nullable();
            $table->string('assignees_names', 1024)->nullable();
            $table->string('assignees_badges', 512)->nullable();
            $table->string('original_assignee', 512)->nullable();
            $table->string('latest_assignee', 512)->nullable();

            $table->string('cash_correct', 16)->nullable();
            $table->string('debit_correct', 16)->nullable();
            $table->string('prepaid_correct', 16)->nullable();
            $table->string('active', 32)->nullable();

            $table->decimal('beginning_balance', 15, 4)->nullable();
            $table->decimal('cash_in_drawer', 15, 4)->nullable();
            $table->decimal('current_balance', 15, 4)->nullable();
            $table->decimal('cash_balance', 15, 4)->nullable();
            $table->decimal('debit_balance', 15, 4)->nullable();
            $table->decimal('gift_card_balance', 15, 4)->nullable();
            $table->decimal('prepaid_balance', 15, 4)->nullable();
            $table->decimal('debit_tips', 15, 4)->nullable();
            $table->decimal('expected_cash_in_drawer', 15, 4)->nullable();
            $table->decimal('expected_cash', 15, 4)->nullable();
            $table->decimal('closed_balance', 15, 4)->nullable();

            $table->decimal('payout_balance', 15, 4)->nullable();
            $table->text('payout_reason')->nullable();
            $table->decimal('payin_balance', 15, 4)->nullable();
            $table->text('payin_reason')->nullable();
            $table->decimal('dropped_balance', 15, 4)->nullable();
            $table->decimal('dropped_amount', 15, 4)->nullable();
            $table->text('dropped_reason')->nullable();
            $table->decimal('payout_amount', 15, 4)->nullable();
            $table->text('_payout_reason')->nullable();
            $table->decimal('payin_amount', 15, 4)->nullable();
            $table->text('_payin_reason')->nullable();

            $table->unsignedInteger('number_of_pops')->nullable();
            $table->text('pop_reason')->nullable();
            $table->text('pop_reason_custom_notes')->nullable();

            $table->decimal('cash_collected', 15, 4)->nullable();
            $table->decimal('change_given', 15, 4)->nullable();
            $table->text('daily_notes')->nullable();
            $table->decimal('daily_revenue', 15, 4)->nullable();

            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('drawers_report');
    }
};

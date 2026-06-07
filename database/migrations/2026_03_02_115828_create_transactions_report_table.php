<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Transactions report: one row per (order_id, receipt_id), populated from
     * mysql_raw_query/transactions_report_query.sql (receipt grain).
     * Column order matches the SELECT output (loyalty/next-order before total_discounts).
     */
    public function up(): void
    {
        Schema::create('transactions_report', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('receipt_id');

            $table->string('transaction_type', 64)->nullable();
            $table->string('order_type', 64)->nullable();

            $table->timestamp('updated_at')->nullable();
            $table->timestamp('receipt_generated_at_utc')->nullable();
            $table->timestamp('receipt_generated_at')->nullable();
            $table->timestamp('order_received_at_utc')->nullable();
            $table->timestamp('order_received_at')->nullable();
            $table->timestamp('fulfillment_began_at_utc')->nullable();
            $table->timestamp('fulfillment_began_at')->nullable();
            $table->timestamp('fulfilled_at_utc')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->unsignedInteger('sent_to_fulfillment_by_id')->nullable();
            $table->string('sent_to_fulfillment_by', 512)->nullable();
            $table->unsignedInteger('fulfilled_by_id')->nullable();
            $table->string('fulfilled_by', 512)->nullable();
            $table->string('budtender_id', 64)->nullable()->comment('From budtender_id_json');
            $table->string('budtender_name', 512)->nullable();
            $table->string('sold_by', 512)->nullable();
            $table->unsignedInteger('sold_by_employee_id')->nullable();
            $table->unsignedInteger('delivered_by_id')->nullable();
            $table->string('delivered_by', 512)->nullable();

            $table->unsignedInteger('customer_id')->nullable();
            $table->string('customer_name', 512)->nullable();
            $table->string('groups', 128)->nullable();
            $table->string('purchase_type', 64)->nullable();
            $table->string('customer_medical_id', 128)->nullable();
            $table->string('caregiver_name', 512)->nullable();
            $table->string('caregiver_medical_id', 128)->nullable();
            $table->string('customer_address', 512)->nullable();
            $table->string('customer_city', 128)->nullable();
            $table->string('customer_zipcode', 32)->nullable();
            $table->string('customer_state', 64)->nullable();

            $table->unsignedInteger('store_id')->nullable();
            $table->string('store_name', 512)->nullable();
            $table->string('order_source', 128)->nullable();
            $table->string('sub_order_sources', 512)->nullable();

            $table->unsignedInteger('room_id')->nullable();
            $table->string('room_name', 255)->nullable();
            $table->unsignedInteger('drawer_id')->nullable();
            $table->string('drawer_name', 255)->nullable();
            $table->timestamp('checked_in_at_utc')->nullable();
            $table->timestamp('checked_in_at')->nullable();

            $table->decimal('quantity', 12, 2)->nullable();
            $table->decimal('pre_discount_pre_tax_total', 12, 2)->nullable();
            $table->decimal('post_discount_pre_tax_total', 12, 2)->nullable();
            $table->decimal('cart_level_discounts', 12, 2)->nullable();
            $table->decimal('product_level_discounts', 12, 2)->nullable();
            /* loyalty + next-order (before total_discounts, per query section 7) */
            $table->decimal('loyalty_discount_amount', 12, 2)->nullable();
            $table->decimal('loyalty_discount_percentage', 8, 2)->nullable();
            $table->decimal('next_order_discount_amount', 12, 2)->nullable();
            $table->decimal('next_order_discount_percentage', 8, 2)->nullable();
            $table->decimal('total_discounts', 12, 2)->nullable();
            $table->decimal('taxes', 12, 2)->nullable();
            $table->decimal('local_cannabis_tax', 12, 2)->nullable();
            $table->decimal('excise_tax', 12, 2)->nullable();
            $table->decimal('sales_tax', 12, 2)->nullable();
            $table->decimal('total_collected_post_discount_post_tax_post_fees', 12, 2)->nullable();

            $table->decimal('cost', 12, 2)->nullable();
            $table->decimal('order_net_profit_pre_tax', 12, 2)->nullable();
            $table->decimal('order_net_profit_post_tax', 12, 2)->nullable();
            $table->decimal('cannabis_revenue', 12, 2)->nullable();
            $table->decimal('non_cannabis_revenue', 12, 2)->nullable();

            $table->decimal('wallet_credits_spent', 12, 2)->nullable();
            $table->decimal('wallet_credits_received', 12, 2)->nullable();
            $table->decimal('wallet_credits_rewards_deducted', 12, 2)->nullable();

            $table->decimal('cash_received', 12, 2)->nullable();
            $table->decimal('debit_received', 12, 2)->nullable();
            $table->decimal('debit_change_given', 12, 2)->nullable();
            $table->decimal('cash_change_given', 12, 2)->nullable();
            $table->decimal('change_given', 12, 2)->nullable();
            $table->string('last_4_of_debit_card', 8)->nullable();
            $table->decimal('aeropay_received', 12, 2)->nullable();
            $table->decimal('credit_received', 12, 2)->nullable();
            $table->decimal('other_received', 12, 2)->nullable();
            $table->decimal('debit_cash_back', 12, 2)->nullable();
            $table->decimal('debit_tip', 12, 2)->nullable();
            $table->decimal('gift_cards_sold', 12, 2)->nullable();
            $table->decimal('gift_cards_received', 12, 2)->nullable();
            $table->decimal('prepaid_received', 12, 2)->nullable();

            $table->unsignedBigInteger('deal_id')->nullable();
            $table->string('cart_deal_used', 512)->nullable();
            $table->string('inline_cart_discount_type', 512)->nullable();
            $table->string('inline_cart_discount_used', 64)->nullable();

            $table->timestamp('void_timestamp')->nullable();
            $table->string('voided_by', 512)->nullable();
            $table->unsignedInteger('voided_by_id')->nullable();
            $table->string('void_reason', 512)->nullable();
            $table->text('void_notes')->nullable();

            $table->timestamp('created_at')->nullable();

            $table->primary(['order_id', 'receipt_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions_report');
    }
};

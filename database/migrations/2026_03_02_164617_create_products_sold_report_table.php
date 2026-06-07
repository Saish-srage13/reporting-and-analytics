<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Products sold report: one row per (order_id, receipt_id, product_id, package_tag), populated from
     * mysql_raw_query/products_sold_query.sql (package-level grain).
     */
    public function up(): void
    {
        Schema::create('products_sold_report', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('package_tag', 128)->nullable();

            $table->string('transaction_type', 64)->nullable();
            $table->string('order_type', 64)->nullable();

            $table->unsignedInteger('sent_to_fulfillment_by_id')->nullable();
            $table->string('sent_to_fulfillment_by', 512)->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('receipt_generated_at_utc')->nullable();
            $table->timestamp('receipt_generated_at')->nullable();
            $table->timestamp('order_received_at_utc')->nullable();
            $table->timestamp('order_received_at')->nullable();
            $table->unsignedInteger('fulfilled_by_id')->nullable();
            $table->string('fulfilled_by', 512)->nullable();
            $table->timestamp('fulfillment_began_at_utc')->nullable();
            $table->timestamp('fulfillment_began_at')->nullable();
            $table->timestamp('fulfilled_at_utc')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->string('sold_by', 512)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('delivered_by_id')->nullable();
            $table->string('delivered_by', 512)->nullable();

            $table->unsignedInteger('customer_id')->nullable();
            $table->string('customer_name', 512)->nullable();
            $table->string('groups', 128)->nullable();
            $table->string('purchase_type', 64)->nullable();
            $table->string('customer_medical_id', 128)->nullable();
            $table->string('customer_address', 512)->nullable();
            $table->string('customer_city', 128)->nullable();
            $table->string('customer_zipcode', 32)->nullable();
            $table->string('customer_state', 64)->nullable();
            $table->string('caregiver_name', 512)->nullable();
            $table->string('caregiver_medical_id', 128)->nullable();

            $table->unsignedInteger('store_id')->nullable();
            $table->string('store_name', 512)->nullable();
            $table->string('order_source', 128)->nullable();
            $table->string('sub_order_sources', 512)->nullable();
            $table->string('budtender_id', 64)->nullable();
            $table->string('budtender_name', 512)->nullable();

            $table->string('erp_id', 128)->nullable();
            $table->string('erp_name', 256)->nullable();
            $table->string('tag', 128)->nullable();
            $table->string('manufacturer', 256)->nullable();
            $table->string('product_name', 512)->nullable();
            $table->string('brand', 256)->nullable();
            $table->decimal('product_weight', 12, 4)->nullable();
            $table->decimal('weight_volume', 12, 4)->nullable();
            $table->string('unit_of_measure', 64)->nullable();
            $table->string('product_type', 128)->nullable();
            $table->string('metrc_tag', 128)->nullable();
            $table->decimal('product_quantity', 12, 4)->nullable();
            $table->string('strain_species', 128)->nullable();
            $table->string('category', 256)->nullable();

            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->decimal('line_cost', 12, 2)->nullable();
            $table->decimal('order_cost', 12, 2)->nullable();
            $table->string('supplier_name', 256)->nullable();
            $table->string('supplier_license', 128)->nullable();
            $table->decimal('unit_price_pre_discount_pre_tax', 12, 4)->nullable();
            $table->decimal('unit_price_post_discount_pre_tax', 12, 4)->nullable();
            $table->decimal('unit_price', 12, 4)->nullable();
            $table->decimal('original_markup_pct', 8, 2)->nullable();
            $table->decimal('final_markup_pct', 8, 2)->nullable();

            $table->decimal('wallet_credits_earned_total', 12, 2)->nullable();
            $table->decimal('wallet_credits_rewards_deducted_total', 12, 2)->nullable();
            $table->decimal('wallet_credit_spent_share', 12, 4)->nullable();
            $table->decimal('order_total_wallet_credits_spent', 12, 2)->nullable();
            $table->decimal('line_price_pre_discount_pre_tax', 12, 4)->nullable();
            $table->decimal('line_price_post_discount_pre_tax', 12, 4)->nullable();
            $table->decimal('line_loyalty_discount_amount', 12, 2)->nullable();
            $table->decimal('line_loyalty_discount_percentage', 8, 2)->nullable();
            $table->decimal('line_next_order_discount_amount', 12, 2)->nullable();
            $table->decimal('line_next_order_discount_percentage', 8, 2)->nullable();

            $table->unsignedBigInteger('product_deal_id')->nullable();
            $table->string('product_deal_name', 256)->nullable();
            $table->decimal('product_deal_discount_amount', 12, 2)->nullable();
            $table->decimal('admin_item_discount_amount', 12, 2)->nullable();
            $table->string('admin_item_discount_type', 128)->nullable();
            $table->string('admin_item_discount_reason', 512)->nullable();
            $table->unsignedBigInteger('coupon_item_discount_id')->nullable();
            $table->string('coupon_item_discount_name', 256)->nullable();
            $table->string('coupon_item_discount_type', 128)->nullable();
            $table->decimal('coupon_item_discount_amount', 12, 2)->nullable();
            $table->unsignedBigInteger('buy_get_id')->nullable();
            $table->string('buy_get_name', 256)->nullable();
            $table->decimal('buy_get_discount_amount', 12, 2)->nullable();
            $table->decimal('admin_cart_discount_amount', 12, 2)->nullable();
            $table->string('admin_cart_discount_name', 256)->nullable();
            $table->string('admin_cart_discount_type', 128)->nullable();
            $table->decimal('coupon_cart_discount_amount', 12, 2)->nullable();
            $table->string('coupon_cart_discount_name', 256)->nullable();
            $table->string('coupon_cart_discount_type', 128)->nullable();

            $table->decimal('line_local_cannabis_tax', 12, 2)->nullable();
            $table->decimal('line_excise_tax', 12, 2)->nullable();
            $table->decimal('line_sales_tax', 12, 2)->nullable();
            $table->decimal('line_total_tax', 12, 2)->nullable();
            $table->decimal('line_total_post_discount_post_tax', 12, 2)->nullable();

            $table->unsignedInteger('room_id')->nullable();
            $table->string('room_name', 255)->nullable();
            $table->unsignedInteger('drawer_id')->nullable();
            $table->string('drawer_name', 255)->nullable();
            $table->timestamp('checked_in_at_utc')->nullable();
            $table->timestamp('checked_in_at')->nullable();

            $table->decimal('order_quantity', 12, 2)->nullable();
            $table->decimal('order_pre_discount_pre_tax_total', 12, 2)->nullable();
            $table->decimal('order_total_post_discount_pre_tax_total', 12, 2)->nullable();
            $table->decimal('order_cart_level_discounts', 12, 2)->nullable();
            $table->decimal('order_total_item_level_discounts', 12, 2)->nullable();
            $table->decimal('order_loyalty_discount_amount', 12, 2)->nullable();
            $table->decimal('order_loyalty_discount_percentage', 8, 2)->nullable();
            $table->decimal('order_next_order_discount_amount', 12, 2)->nullable();
            $table->decimal('order_next_order_discount_percentage', 8, 2)->nullable();
            $table->decimal('order_total_discounts', 12, 2)->nullable();
            $table->decimal('order_total_taxes', 12, 2)->nullable();
            $table->decimal('order_total_local_cannabis_tax', 12, 2)->nullable();
            $table->decimal('order_total_excise_tax', 12, 2)->nullable();
            $table->decimal('order_total_sales_tax', 12, 2)->nullable();
            $table->decimal('order_total_collected_post_discount_post_tax_post_fees', 12, 2)->nullable();
            $table->decimal('order_gift_cards_sold', 12, 2)->nullable();
            $table->decimal('order_gift_cards_received', 12, 2)->nullable();
            $table->decimal('order_cash_received', 12, 2)->nullable();
            $table->decimal('order_debit_received', 12, 2)->nullable();
            $table->decimal('order_debit_change_given', 12, 2)->nullable();
            $table->decimal('order_cash_change_given', 12, 2)->nullable();
            $table->decimal('order_total_change_given', 12, 2)->nullable();
            $table->decimal('order_credit_received', 12, 2)->nullable();
            $table->decimal('order_other_received', 12, 2)->nullable();
            $table->decimal('order_debit_cash_back', 12, 2)->nullable();
            $table->string('order_last_4_of_debit_card', 8)->nullable();
            $table->decimal('order_debit_tip', 12, 2)->nullable();

            $table->timestamp('void_timestamp')->nullable();
            $table->string('voided_by', 512)->nullable();
            $table->unsignedInteger('voided_by_id')->nullable();
            $table->string('void_reason', 512)->nullable();
            $table->text('void_notes')->nullable();

            $table->timestamp('created_at')->nullable();

            $table->unique(['order_id', 'receipt_id', 'product_id', 'package_tag'], 'products_sold_report_grain_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products_sold_report');
    }
};

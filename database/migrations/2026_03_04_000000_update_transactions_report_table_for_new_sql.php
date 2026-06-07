<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align transactions_report with updated transactions_report_query.sql:
     * - Rename wallet_credits_received → wallet_credits_earned
     * - Add catalog_cost
     * - Drop cart_deal_used, inline_cart_discount_type, inline_cart_discount_used
     * - Add cart_deals, buyxgety_*, product_deal_*, product_coupon_*
     */
    public function up(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->renameColumn('wallet_credits_received', 'wallet_credits_earned');
        });

        Schema::table('transactions_report', function (Blueprint $table) {
            $table->decimal('catalog_cost', 12, 2)->nullable()->after('cost');
        });

        Schema::table('transactions_report', function (Blueprint $table) {
            $table->dropColumn([
                'cart_deal_used',
                'inline_cart_discount_type',
                'inline_cart_discount_used',
            ]);
        });

        Schema::table('transactions_report', function (Blueprint $table) {
            $table->text('cart_deals')->nullable()->after('deal_id');
            $table->decimal('buyxgety_discount_total', 12, 2)->nullable()->after('cart_deals');
            $table->text('buyxgety_campaigns')->nullable()->after('buyxgety_discount_total');
            $table->decimal('product_deal_discount_total', 12, 2)->nullable()->after('buyxgety_campaigns');
            $table->text('product_deals')->nullable()->after('product_deal_discount_total');
            $table->decimal('product_coupon_discounts_total', 12, 2)->nullable()->after('product_deals');
            $table->text('product_coupons')->nullable()->after('product_coupon_discounts_total');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->dropColumn([
                'cart_deals',
                'buyxgety_discount_total',
                'buyxgety_campaigns',
                'product_deal_discount_total',
                'product_deals',
                'product_coupon_discounts_total',
                'product_coupons',
            ]);
        });

        Schema::table('transactions_report', function (Blueprint $table) {
            $table->string('cart_deal_used', 512)->nullable()->after('deal_id');
            $table->string('inline_cart_discount_type', 512)->nullable();
            $table->string('inline_cart_discount_used', 64)->nullable();
        });

        Schema::table('transactions_report', function (Blueprint $table) {
            $table->dropColumn('catalog_cost');
        });

        Schema::table('transactions_report', function (Blueprint $table) {
            $table->renameColumn('wallet_credits_earned', 'wallet_credits_received');
        });
    }
};

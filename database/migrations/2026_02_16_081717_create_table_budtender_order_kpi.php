<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('budtender_order_kpi', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('order_id')->comment('FK to oc_order.order_id');
            $table->unsignedInteger('budtender_id')->comment('FK to oc_customer.customer_id');
            $table->unsignedInteger('register_id')->nullable()->comment('FK to registers.id');
            $table->string('register_name', 255)->nullable()->comment('Drawer/register name from receipt payload');
            $table->unsignedInteger('customer_id')->nullable()->comment('FK to oc_customer.customer_id');
            $table->unsignedInteger('domain_id');
            $table->unsignedInteger('location_id');
            $table->timestamp('transaction_date')->nullable()->comment('Date/time of the transaction');

            // ── Order Totals ──
            $table->decimal('order_total', 12, 2)->default(0.00)->comment('Final OTD total');
            $table->decimal('pre_discount_subtotal', 12, 2)->default(0.00)->comment('Pre-discount subtotal');
            $table->decimal('post_discount_subtotal', 12, 2)->default(0.00)->comment('Post-discount subtotal');

            // ── Items ──
            $table->integer('total_quantity')->default(0)->comment('Total quantity of items');
            $table->integer('total_units')->default(0)->comment('Distinct line items');

            // ── Payment Method ──
            $table->decimal('cash_amount', 12, 2)->default(0.00)->comment('Cash payment amount');
            $table->decimal('debit_amount', 12, 2)->default(0.00)->comment('Debit/card payment amount');
            $table->decimal('gift_card_amount', 12, 2)->default(0.00)->comment('Gift card payment amount');
            $table->decimal('wallet_credits_used', 12, 2)->default(0.00)->comment('Wallet credits spent');
            $table->decimal('wallet_credits_earned', 12, 2)->default(0.00)->comment('Wallet credits earned');
            $table->decimal('change_due', 12, 2)->default(0.00)->comment('Change given back');

            // ── Discounts ──
            $table->decimal('total_discount', 12, 2)->default(0.00)->comment('Total discount amount');
            $table->decimal('coupon_discount', 12, 2)->default(0.00)->comment('Coupon discount');
            $table->decimal('referral_discount', 12, 2)->default(0.00)->comment('Referral discount');
            $table->decimal('deal_discount', 12, 2)->default(0.00)->comment('Deal discount');
            $table->decimal('campaign_discount', 12, 2)->default(0.00)->comment('Campaign (buyXgetY) discount');
            $table->decimal('loyalty_discount', 12, 2)->default(0.00)->comment('Loyalty discount');
            $table->boolean('has_discount')->default(false)->comment('Whether order has any discount');

            // ── Tax Breakdown ──
            $table->decimal('total_tax', 12, 2)->default(0.00)->comment('Total tax');
            $table->decimal('excise_tax', 12, 2)->default(0.00)->comment('Excise tax');
            $table->decimal('sales_tax', 12, 2)->default(0.00)->comment('Sales tax');
            $table->decimal('local_tax', 12, 2)->default(0.00)->comment('Local cannabis tax');
            $table->decimal('tips_amount', 12, 2)->default(0.00)->comment('Tips');

            // ── Cannabis vs Non-Cannabis ──
            $table->decimal('cannabis_sales', 12, 2)->default(0.00)->comment('Cannabis product sales');
            $table->decimal('non_cannabis_sales', 12, 2)->default(0.00)->comment('Non-cannabis product sales');
            $table->integer('cannabis_quantity')->default(0)->comment('Cannabis items quantity');
            $table->integer('non_cannabis_quantity')->default(0)->comment('Non-cannabis items quantity');

            // ── Customer Info ──
            $table->boolean('is_new_customer')->default(false)->comment('First-time purchaser');
            $table->boolean('is_returning_customer')->default(false);
            $table->boolean('is_customer_captured')->default(false)->comment('Customer was verified/registered');
            $table->boolean('is_customer_certified')->default(false)->comment('Has medical certification');
            $table->boolean('is_customer_certified_irregularly')->default(false);
            $table->boolean('is_legal_18_plus')->default(false)->comment('Customer 18+ verified');
            $table->boolean('was_checked_in')->default(false)->comment('Customer was in queue');

            // ── Receipt metadata ──
            $table->string('receipt_type', 50)->nullable()->comment('TRANSACTION, RETURN_RECEIPT, etc.');
            $table->string('transaction_type', 50)->nullable()->comment('PURCHASE_TRANSACTION, etc.');

            // ── Per-product detail (JSON) ──
            $table->json('products')->nullable()->comment('JSON array of per-product KPI data');

            // ── Deal usage detail (JSON) ──
            $table->json('deal_usage')->nullable()->comment('JSON: [{name, type, amount}]');

            // ── Category sales detail (JSON) ──
            $table->json('category_sales')->nullable()->comment('JSON: {cat_id: {name, sales, qty}}');

            // ── Brand sales detail (JSON) ──
            $table->json('brand_sales')->nullable()->comment('JSON: {brand: {sales, qty}}');

            // ── Void/Refund tracking ──
            $table->boolean('is_voided')->default(false);
            $table->decimal('refund_amount', 12, 2)->default(0.00);

            $table->timestamps();

            // Unique: one KPI row per order
            $table->unique('order_id', 'budtender_order_kpi_order_unique');

            // Indexes
            $table->index('budtender_id');
            $table->index('register_id');
            $table->index('customer_id');
            $table->index('transaction_date');
            $table->index(['domain_id', 'location_id', 'transaction_date'], 'boki_domain_loc_date');
            $table->index(['budtender_id', 'transaction_date'], 'boki_budtender_date');
            $table->index(['register_id', 'transaction_date'], 'boki_register_date');
            $table->index(['domain_id', 'location_id', 'is_voided', 'transaction_date'], 'boki_domain_loc_void_date');
            $table->index(['budtender_id', 'is_voided', 'transaction_date'], 'boki_budtender_void_date');
            $table->index(['domain_id', 'location_id', 'has_discount', 'transaction_date'], 'boki_domain_loc_discount_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('budtender_order_kpi', function (Blueprint $table) {
            //
        });
    }
};

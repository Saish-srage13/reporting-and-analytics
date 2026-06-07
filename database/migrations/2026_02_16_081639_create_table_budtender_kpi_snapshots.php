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
        Schema::create('budtender_kpi_snapshots', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('budtender_id')->comment('FK to oc_customer.customer_id');
            $table->unsignedInteger('domain_id');
            $table->unsignedInteger('location_id');
            $table->date('snapshot_date');

            // ── Order & Transaction Metrics ──
            $table->unsignedInteger('total_orders')->default(0)->comment('Count of completed orders');
            $table->unsignedInteger('total_transactions')->default(0)->comment('Count of register transactions (sales type)');

            // ── Sales Metrics (ATV source) ──
            $table->decimal('total_sales', 12, 2)->default(0.00)->comment('Sum of final OTD totals');
            $table->decimal('pre_discount_subtotal', 12, 2)->default(0.00)->comment('Sum of pre-discount subtotals');
            $table->decimal('post_discount_subtotal', 12, 2)->default(0.00)->comment('Sum of post-discount subtotals');
            $table->decimal('actual_total_sales', 12, 2)->default(0.00)->comment('Sum of actual_total before discounts');
            $table->integer('total_quantity')->default(0)->comment('Sum of product quantities sold (AIT source)');
            $table->integer('total_units')->default(0)->comment('Total distinct product line items');

            // ── Payment Breakdown ──
            $table->decimal('cash_sales', 12, 2)->default(0.00)->comment('Total cash sales');
            $table->decimal('debit_sales', 12, 2)->default(0.00)->comment('Total debit/card sales');
            $table->decimal('gift_card_sales', 12, 2)->default(0.00)->comment('Total gift card payments');
            $table->decimal('wallet_credits_used', 12, 2)->default(0.00)->comment('Total wallet credits spent');
            $table->decimal('wallet_credits_earned', 12, 2)->default(0.00)->comment('Total wallet credits earned');

            // ── Discount & Deals Metrics ──
            $table->decimal('total_discount_amount', 12, 2)->default(0.00)->comment('Sum of all discounts on orders');
            $table->decimal('total_coupon_discount', 12, 2)->default(0.00)->comment('Sum of coupon discounts');
            $table->decimal('total_referral_discount', 12, 2)->default(0.00)->comment('Sum of referral discounts');
            $table->decimal('total_deals_amount', 12, 2)->default(0.00)->comment('Sum of deal discounts on products');
            $table->decimal('total_campaign_discount', 12, 2)->default(0.00)->comment('Sum of campaign (buyXgetY) discounts');
            $table->decimal('total_loyalty_discount', 12, 2)->default(0.00)->comment('Sum of loyalty discounts');
            $table->unsignedInteger('discounted_orders_count')->default(0)->comment('Count of orders with any discount');
            $table->unsignedInteger('deal_usage_count')->default(0)->comment('Number of deal applications');
            $table->unsignedInteger('campaign_usage_count')->default(0)->comment('Number of campaign applications');
            $table->unsignedInteger('coupon_usage_count')->default(0)->comment('Number of coupon applications');
            $table->unsignedInteger('loyalty_usage_count')->default(0)->comment('Number of loyalty discount applications');

            // ── Refunds ──
            $table->decimal('total_refunds', 12, 2)->default(0.00)->comment('Total refund amount');
            $table->unsignedInteger('refund_count')->default(0)->comment('Count of refund transactions');

            // ── Tax Breakdown ──
            $table->decimal('total_tax', 12, 2)->default(0.00)->comment('Sum of all tax');
            $table->decimal('total_excise_tax', 12, 2)->default(0.00)->comment('Sum of excise tax');
            $table->decimal('total_sales_tax', 12, 2)->default(0.00)->comment('Sum of sales tax');
            $table->decimal('total_local_tax', 12, 2)->default(0.00)->comment('Sum of local cannabis tax');
            $table->decimal('total_tips', 12, 2)->default(0.00)->comment('Sum of tips');

            // ── Cannabis vs Non-Cannabis Sales ──
            $table->decimal('cannabis_sales', 12, 2)->default(0.00)->comment('Cannabis product sales');
            $table->decimal('non_cannabis_sales', 12, 2)->default(0.00)->comment('Non-cannabis product sales');
            $table->integer('cannabis_quantity')->default(0)->comment('Cannabis items sold');
            $table->integer('non_cannabis_quantity')->default(0)->comment('Non-cannabis items sold');

            // ── Customer Metrics ──
            $table->unsignedInteger('customers_served')->default(0)->comment('Unique customers served');
            $table->unsignedInteger('new_customers_served')->default(0)->comment('First-time customers served (FTP)');
            $table->unsignedInteger('returning_customers')->default(0)->comment('Returning customers served');
            $table->unsignedInteger('customers_checked_in')->default(0)->comment('Customers checked in from queue');
            $table->unsignedInteger('customers_purchased')->default(0)->comment('Customers who completed purchase');
            $table->unsignedInteger('customers_captured')->default(0)->comment('Walk-in customers converted to registered');
            $table->unsignedInteger('customers_certified')->default(0)->comment('Customers with medical certification');
            $table->unsignedInteger('customers_certified_irregularly')->default(0)->comment('Customers with irregular certification');

            // ── Legal / Compliance Metrics ──
            $table->unsignedInteger('legal_18_plus_count')->default(0)->comment('Orders with 18+ verified customers');
            $table->unsignedInteger('legal_delta_count')->default(0)->comment('Legal delta compliance count');

            // ── Hourly Breakdown (for TPH) ──
            $table->json('hourly_transactions')->nullable()->comment('JSON: {hour(0-23): count}');
            $table->json('hourly_sales')->nullable()->comment('JSON: {hour(0-23): amount}');

            // ── Category-level Sales Breakdown ──
            $table->json('category_sales')->nullable()->comment('JSON: {category_id: {name, sales, quantity}}');

            // ── Deal Usage Breakdown ──
            $table->json('deal_usage_breakdown')->nullable()->comment('JSON: [{name, type, count, amount}]');

            // ── Brand Sales Breakdown ──
            $table->json('brand_sales')->nullable()->comment('JSON: {brand: {sales, quantity}}');

            // ── Register tracking ──
            $table->json('register_ids_used')->nullable()->comment('JSON: [register_id, ...] registers used this day');

            $table->timestamps();

            // Unique constraint: one row per budtender per day per domain per location
            $table->unique(
                ['budtender_id', 'domain_id', 'location_id', 'snapshot_date'],
                'budtender_kpi_unique'
            );

            // Indexes for efficient queries
            $table->index('snapshot_date');
            $table->index(['domain_id', 'location_id', 'snapshot_date'], 'budtender_kpi_domain_loc_date');
            $table->index(['budtender_id', 'snapshot_date'], 'budtender_kpi_budtender_date');
            $table->index(['domain_id', 'location_id', 'snapshot_date', 'budtender_id'], 'bks_domain_loc_date_budtender');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('budtender_kpi_snapshots', function (Blueprint $table) {
            //
        });
    }
};

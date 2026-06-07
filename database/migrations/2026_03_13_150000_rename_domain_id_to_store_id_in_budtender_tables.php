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
        // ── budtender_order_kpi ──
        Schema::table('budtender_order_kpi', function (Blueprint $table) {
            $table->dropIndex('boki_domain_loc_date');
            $table->dropIndex('boki_domain_loc_void_date');
            $table->dropIndex('boki_domain_loc_discount_date');

            $table->dropColumn('location_id');
            $table->renameColumn('domain_id', 'store_id');
        });

        Schema::table('budtender_order_kpi', function (Blueprint $table) {
            $table->string('store_name', 255)->nullable()->after('store_id');

            $table->index(['store_id', 'transaction_date'], 'boki_store_date');
            $table->index(['store_id', 'is_voided', 'transaction_date'], 'boki_store_void_date');
            $table->index(['store_id', 'has_discount', 'transaction_date'], 'boki_store_discount_date');
        });

        // ── budtender_kpi_snapshots ──
        Schema::table('budtender_kpi_snapshots', function (Blueprint $table) {
            $table->dropUnique('budtender_kpi_unique');
            $table->dropIndex('budtender_kpi_domain_loc_date');
            $table->dropIndex('bks_domain_loc_date_budtender');

            $table->dropColumn('location_id');
            $table->renameColumn('domain_id', 'store_id');
        });

        Schema::table('budtender_kpi_snapshots', function (Blueprint $table) {
            $table->string('store_name', 255)->nullable()->after('store_id');

            $table->unique(
                ['budtender_id', 'store_id', 'snapshot_date'],
                'budtender_kpi_unique'
            );
            $table->index(['store_id', 'snapshot_date'], 'bks_store_date');
            $table->index(['store_id', 'snapshot_date', 'budtender_id'], 'bks_store_date_budtender');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // ── budtender_kpi_snapshots ──
        Schema::table('budtender_kpi_snapshots', function (Blueprint $table) {
            $table->dropUnique('budtender_kpi_unique');
            $table->dropIndex('bks_store_date');
            $table->dropIndex('bks_store_date_budtender');

            $table->dropColumn('store_name');
            $table->renameColumn('store_id', 'domain_id');
        });

        Schema::table('budtender_kpi_snapshots', function (Blueprint $table) {
            $table->unsignedInteger('location_id')->after('domain_id');

            $table->unique(
                ['budtender_id', 'domain_id', 'location_id', 'snapshot_date'],
                'budtender_kpi_unique'
            );
            $table->index(['domain_id', 'location_id', 'snapshot_date'], 'budtender_kpi_domain_loc_date');
            $table->index(['domain_id', 'location_id', 'snapshot_date', 'budtender_id'], 'bks_domain_loc_date_budtender');
        });

        // ── budtender_order_kpi ──
        Schema::table('budtender_order_kpi', function (Blueprint $table) {
            $table->dropIndex('boki_store_date');
            $table->dropIndex('boki_store_void_date');
            $table->dropIndex('boki_store_discount_date');

            $table->dropColumn('store_name');
            $table->renameColumn('store_id', 'domain_id');
        });

        Schema::table('budtender_order_kpi', function (Blueprint $table) {
            $table->unsignedInteger('location_id')->after('domain_id');

            $table->index(['domain_id', 'location_id', 'transaction_date'], 'boki_domain_loc_date');
            $table->index(['domain_id', 'location_id', 'is_voided', 'transaction_date'], 'boki_domain_loc_void_date');
            $table->index(['domain_id', 'location_id', 'has_discount', 'transaction_date'], 'boki_domain_loc_discount_date');
        });
    }
};

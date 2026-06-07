<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Align with transactions_report_query.sql: add return/damage counts and unsellable costs
     * (seal_broken_unit_count, left_store_unit_count, unsellable_unit_count, unsellable_cost, unsellable_catalog_cost).
     */
    public function up(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->unsignedInteger('seal_broken_unit_count')->nullable()->after('catalog_cost');
            $table->unsignedInteger('left_store_unit_count')->nullable()->after('seal_broken_unit_count');
            $table->unsignedInteger('unsellable_unit_count')->nullable()->after('left_store_unit_count');
            $table->decimal('unsellable_cost', 12, 2)->nullable()->after('unsellable_unit_count');
            $table->decimal('unsellable_catalog_cost', 12, 2)->nullable()->after('unsellable_cost');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->dropColumn([
                'seal_broken_unit_count',
                'left_store_unit_count',
                'unsellable_unit_count',
                'unsellable_cost',
                'unsellable_catalog_cost',
            ]);
        });
    }
};

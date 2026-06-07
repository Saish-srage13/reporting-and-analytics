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
        Schema::table('budtender_order_kpi', function (Blueprint $table) {
            $table->string('budtender_name', 255)->nullable()->after('budtender_id');
        });

        Schema::table('budtender_kpi_snapshots', function (Blueprint $table) {
            $table->string('budtender_name', 255)->nullable()->after('budtender_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('budtender_order_kpi', function (Blueprint $table) {
            $table->dropColumn('budtender_name');
        });

        Schema::table('budtender_kpi_snapshots', function (Blueprint $table) {
            $table->dropColumn('budtender_name');
        });
    }
};

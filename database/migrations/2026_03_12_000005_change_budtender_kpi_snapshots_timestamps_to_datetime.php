<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Change budtender_kpi_snapshots timestamp columns to datetime for consistent storage
     * and to avoid MySQL timestamp range/timezone quirks.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE budtender_kpi_snapshots
            MODIFY created_at DATETIME NULL,
            MODIFY updated_at DATETIME NULL'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE budtender_kpi_snapshots
            MODIFY created_at TIMESTAMP NULL,
            MODIFY updated_at TIMESTAMP NULL'
        );
    }
};

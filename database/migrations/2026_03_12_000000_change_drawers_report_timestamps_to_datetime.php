<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Change drawers_report timestamp columns to datetime for consistent storage
     * and to avoid MySQL timestamp range/timezone quirks.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE drawers_report
            MODIFY date_time DATETIME NULL,
            MODIFY open_time DATETIME NULL,
            MODIFY close_time DATETIME NULL,
            MODIFY created_at_utc DATETIME NULL'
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

        DB::statement('ALTER TABLE drawers_report
            MODIFY date_time TIMESTAMP NULL,
            MODIFY open_time TIMESTAMP NULL,
            MODIFY close_time TIMESTAMP NULL,
            MODIFY created_at_utc TIMESTAMP NULL'
        );
    }
};

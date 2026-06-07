<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Change customer_loyalty_report timestamp columns to datetime for consistent storage
     * and to avoid MySQL timestamp range/timezone quirks.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver !== 'mysql') {
            return;
        }

        // Allow zero dates during ALTER so existing '0000-00-00 00:00:00' values are not changed.
        $originalMode = DB::selectOne('SELECT @@session.sql_mode AS mode')->mode ?? '';
        DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(REPLACE(@@session.sql_mode, 'NO_ZERO_DATE', ''), 'STRICT_TRANS_TABLES', ''), 'STRICT_ALL_TABLES', '')");

        try {
            DB::statement('ALTER TABLE customer_loyalty_report
                MODIFY points_changed_at DATETIME NULL,
                MODIFY created_at DATETIME NULL,
                MODIFY last_updated DATETIME NULL,
                MODIFY report_created_at DATETIME NULL,
                MODIFY report_updated_at DATETIME NULL'
            );
        } finally {
            if ($originalMode !== '') {
                DB::statement("SET SESSION sql_mode = ?", [$originalMode]);
            }
        }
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

        $originalMode = DB::selectOne('SELECT @@session.sql_mode AS mode')->mode ?? '';
        DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(REPLACE(@@session.sql_mode, 'NO_ZERO_DATE', ''), 'STRICT_TRANS_TABLES', ''), 'STRICT_ALL_TABLES', '')");

        try {
            DB::statement('ALTER TABLE customer_loyalty_report
                MODIFY points_changed_at TIMESTAMP NULL,
                MODIFY created_at TIMESTAMP NULL,
                MODIFY last_updated TIMESTAMP NULL,
                MODIFY report_created_at TIMESTAMP NULL,
                MODIFY report_updated_at TIMESTAMP NULL'
            );
        } finally {
            if ($originalMode !== '') {
                DB::statement("SET SESSION sql_mode = ?", [$originalMode]);
            }
        }
    }
};

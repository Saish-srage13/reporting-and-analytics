<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Change customer_activity timestamp columns to datetime for consistent storage
     * and to avoid MySQL timestamp range/timezone quirks.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE customer_activity
            MODIFY date_time DATETIME NULL,
            MODIFY last_updated DATETIME NULL,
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

        DB::statement('ALTER TABLE customer_activity
            MODIFY date_time TIMESTAMP NULL,
            MODIFY last_updated TIMESTAMP NULL,
            MODIFY created_at TIMESTAMP NULL,
            MODIFY updated_at TIMESTAMP NULL'
        );
    }
};

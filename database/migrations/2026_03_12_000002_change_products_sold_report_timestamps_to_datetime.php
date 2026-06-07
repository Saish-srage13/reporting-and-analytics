<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Change products_sold_report timestamp columns to datetime for consistent storage
     * and to avoid MySQL timestamp range/timezone quirks.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE products_sold_report
            MODIFY updated_at_utc DATETIME NULL,
            MODIFY receipt_generated_at_utc DATETIME NULL,
            MODIFY receipt_generated_at DATETIME NULL,
            MODIFY order_received_at_utc DATETIME NULL,
            MODIFY order_received_at DATETIME NULL,
            MODIFY fulfillment_began_at_utc DATETIME NULL,
            MODIFY fulfillment_began_at DATETIME NULL,
            MODIFY fulfilled_at_utc DATETIME NULL,
            MODIFY fulfilled_at DATETIME NULL,
            MODIFY completed_at DATETIME NULL,
            MODIFY checked_in_at_utc DATETIME NULL,
            MODIFY checked_in_at DATETIME NULL,
            MODIFY void_timestamp DATETIME NULL,
            MODIFY created_at DATETIME NULL'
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

        DB::statement('ALTER TABLE products_sold_report
            MODIFY updated_at_utc TIMESTAMP NULL,
            MODIFY receipt_generated_at_utc TIMESTAMP NULL,
            MODIFY receipt_generated_at TIMESTAMP NULL,
            MODIFY order_received_at_utc TIMESTAMP NULL,
            MODIFY order_received_at TIMESTAMP NULL,
            MODIFY fulfillment_began_at_utc TIMESTAMP NULL,
            MODIFY fulfillment_began_at TIMESTAMP NULL,
            MODIFY fulfilled_at_utc TIMESTAMP NULL,
            MODIFY fulfilled_at TIMESTAMP NULL,
            MODIFY completed_at TIMESTAMP NULL,
            MODIFY checked_in_at_utc TIMESTAMP NULL,
            MODIFY checked_in_at TIMESTAMP NULL,
            MODIFY void_timestamp TIMESTAMP NULL,
            MODIFY created_at TIMESTAMP NULL'
        );
    }
};

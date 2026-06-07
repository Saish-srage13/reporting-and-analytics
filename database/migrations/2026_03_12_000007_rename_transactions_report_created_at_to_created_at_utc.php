<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Rename created_at to created_at_utc on transactions_report for explicit UTC semantics.
     */
    public function up(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->renameColumn('created_at', 'created_at_utc');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions_report', function (Blueprint $table) {
            $table->renameColumn('created_at_utc', 'created_at');
        });
    }
};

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
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->renameColumn('updated_at', 'updated_at_utc');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products_sold_report', function (Blueprint $table) {
            $table->renameColumn('updated_at_utc', 'updated_at');
        });
    }
};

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
        Schema::create('customer_loyalty_report', function (Blueprint $table) {
            // Primary key - wallet_transaction_id
            $table->bigInteger('wallet_transaction_id')->primary();
            
            // Customer information
            $table->integer('customer_id')->nullable();
            $table->string('customer_name', 512)->nullable();
            $table->string('customer_type', 512)->nullable();
            
            // Transaction details
            $table->decimal('credit_accrued_redeemed', 15, 2)->nullable();
            $table->timestamp('points_changed_at')->nullable();
            $table->string('points_source', 512)->nullable();
            
            // Employee information
            $table->integer('employee_id')->nullable();
            $table->string('employee_name', 512)->nullable();
            
            // Order/Receipt information
            $table->integer('receipt_id')->nullable();
            $table->integer('sale_store_id')->nullable();
            $table->string('sale_store', 512)->nullable();
            $table->decimal('total_sale_price', 15, 2)->nullable();
            $table->string('is_new_customer', 10)->nullable(); // 'TRUE' or 'FALSE'
            
            // Transaction metadata
            $table->text('description')->nullable();
            $table->integer('type')->nullable();
            $table->string('causer', 512)->nullable();
            $table->text('comments')->nullable();
            
            // Expiration and redemption
            $table->boolean('expired')->nullable();
            $table->date('expiration_date')->nullable();
            $table->boolean('redeemed')->nullable();
            
            // Timestamps from query data
            $table->timestamp('created_at')->nullable();
            $table->timestamp('last_updated')->nullable();
            
            // Laravel automatic timestamps with custom names
            $table->timestamp('report_created_at')->useCurrent();
            $table->timestamp('report_updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_loyalty_report');
    }
};

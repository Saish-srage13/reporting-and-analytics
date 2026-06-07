<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_to_room_report', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_movement_id');
            $table->date('report_date')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedInteger('location_id')->nullable();
            $table->string('location_name', 255)->nullable();
            $table->string('warehouse_name', 255)->nullable();
            $table->unsignedInteger('warehouse_id')->nullable();
            $table->string('operation', 191)->nullable();
            $table->dateTime('datetime_of_movement')->nullable();
            $table->unsignedBigInteger('movement_id')->nullable();
            $table->string('sale_or_po_id', 191)->nullable();
            $table->string('erp_id', 255)->nullable();
            $table->string('product_name', 255)->nullable();
            $table->string('product_type', 255)->nullable();
            $table->string('brand', 255)->nullable();
            $table->text('manifest')->nullable();
            $table->string('metrc_source_tag', 255)->nullable();
            $table->string('metrc_child_tag', 255)->nullable();
            $table->string('source', 255)->nullable();
            $table->string('destination', 255)->nullable();
            $table->bigInteger('qty_moved')->nullable();
            $table->string('uom', 50)->nullable();
            $table->string('employee_name', 191)->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('reason_note', 255)->nullable();
            $table->unsignedInteger('vendor_purchase_id')->nullable();
            $table->integer('starting_qty')->nullable();
            $table->integer('remaining_qty')->nullable();

            $table->unsignedInteger('store_id')->nullable();
            $table->string('store_name', 255)->nullable();
            $table->string('erp_name', 255)->nullable();

            $table->unsignedBigInteger('room_id')->nullable();

            $table->timestamp('created_at')->nullable();

            $table->unique('stock_movement_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_to_room_report');
    }
};

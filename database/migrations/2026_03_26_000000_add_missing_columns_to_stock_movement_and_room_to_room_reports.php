<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movement_report', function (Blueprint $table) {
            $table->integer('overall_starting_qty')->nullable()->after('starting_qty');
            $table->integer('overall_remaining_qty')->nullable()->after('remaining_qty');
            $table->integer('packed_qty')->nullable()->after('overall_remaining_qty');
            $table->integer('bulk_qty')->nullable()->after('packed_qty');
            $table->integer('in_alldrivers_qty')->nullable()->after('bulk_qty');
            $table->integer('in_fullbag_qty')->nullable()->after('in_alldrivers_qty');
            $table->integer('in_schedule_order_qty')->nullable()->after('in_fullbag_qty');
            $table->integer('adjusted_qty')->nullable()->after('in_schedule_order_qty');
            $table->integer('defective_qty')->nullable()->after('adjusted_qty');
            $table->unsignedInteger('schedule_order_inventory_id')->nullable()->after('defective_qty');
            $table->unsignedInteger('order_inventory_id')->nullable()->after('schedule_order_inventory_id');
            $table->unsignedBigInteger('warehouse_transfer_id')->nullable()->after('order_inventory_id');
            $table->unsignedBigInteger('order_id')->nullable()->after('warehouse_transfer_id');
            $table->unsignedBigInteger('source_room_id')->nullable()->after('order_id');
            $table->string('source_room_name', 255)->nullable()->after('source_room_id');
            $table->unsignedBigInteger('destination_room_id')->nullable()->after('source_room_name');
            $table->string('destination_room_name', 255)->nullable()->after('destination_room_id');
            $table->unsignedBigInteger('inventory_pack_detail_id')->nullable()->after('destination_room_name');
            $table->timestamp('updated_at')->nullable()->after('store_name');
            $table->renameColumn('created_at', 'created_at_utc');
            $table->renameColumn('operation', 'type_of_movement');
            $table->dropColumn('erp_name');
        });

        Schema::table('room_to_room_report', function (Blueprint $table) {
            $table->integer('overall_starting_qty')->nullable()->after('starting_qty');
            $table->integer('overall_remaining_qty')->nullable()->after('remaining_qty');
            $table->integer('packed_qty')->nullable()->after('overall_remaining_qty');
            $table->integer('bulk_qty')->nullable()->after('packed_qty');
            $table->integer('in_alldrivers_qty')->nullable()->after('bulk_qty');
            $table->integer('in_fullbag_qty')->nullable()->after('in_alldrivers_qty');
            $table->integer('in_schedule_order_qty')->nullable()->after('in_fullbag_qty');
            $table->integer('adjusted_qty')->nullable()->after('in_schedule_order_qty');
            $table->integer('defective_qty')->nullable()->after('adjusted_qty');
            $table->unsignedInteger('schedule_order_inventory_id')->nullable()->after('defective_qty');
            $table->unsignedInteger('order_inventory_id')->nullable()->after('schedule_order_inventory_id');
            $table->unsignedBigInteger('warehouse_transfer_id')->nullable()->after('order_inventory_id');
            $table->unsignedBigInteger('order_id')->nullable()->after('warehouse_transfer_id');
            $table->unsignedBigInteger('source_room_id')->nullable()->after('order_id');
            $table->string('source_room_name', 255)->nullable()->after('source_room_id');
            $table->unsignedBigInteger('destination_room_id')->nullable()->after('source_room_name');
            $table->string('destination_room_name', 255)->nullable()->after('destination_room_id');
            $table->unsignedBigInteger('inventory_pack_detail_id')->nullable()->after('destination_room_name');
            $table->timestamp('updated_at')->nullable()->after('store_name');
            $table->renameColumn('created_at', 'created_at_utc');
            $table->renameColumn('operation', 'type_of_movement');
            $table->dropColumn(['room_id', 'erp_name']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movement_report', function (Blueprint $table) {
            $table->renameColumn('created_at_utc', 'created_at');
            $table->renameColumn('type_of_movement', 'operation');
            $table->string('erp_name', 255)->nullable()->after('store_name');
            $table->dropColumn([
                'overall_starting_qty',
                'overall_remaining_qty',
                'packed_qty',
                'bulk_qty',
                'in_alldrivers_qty',
                'in_fullbag_qty',
                'in_schedule_order_qty',
                'adjusted_qty',
                'defective_qty',
                'schedule_order_inventory_id',
                'order_inventory_id',
                'warehouse_transfer_id',
                'order_id',
                'source_room_id',
                'source_room_name',
                'destination_room_id',
                'destination_room_name',
                'inventory_pack_detail_id',
                'updated_at',
            ]);
        });

        Schema::table('room_to_room_report', function (Blueprint $table) {
            $table->renameColumn('created_at_utc', 'created_at');
            $table->renameColumn('type_of_movement', 'operation');
            $table->string('erp_name', 255)->nullable()->after('store_name');
            $table->unsignedBigInteger('room_id')->nullable()->after('erp_name');
            $table->dropColumn([
                'overall_starting_qty',
                'overall_remaining_qty',
                'packed_qty',
                'bulk_qty',
                'in_alldrivers_qty',
                'in_fullbag_qty',
                'in_schedule_order_qty',
                'adjusted_qty',
                'defective_qty',
                'schedule_order_inventory_id',
                'order_inventory_id',
                'warehouse_transfer_id',
                'order_id',
                'source_room_id',
                'source_room_name',
                'destination_room_id',
                'destination_room_name',
                'inventory_pack_detail_id',
                'updated_at',
            ]);
        });
    }
};

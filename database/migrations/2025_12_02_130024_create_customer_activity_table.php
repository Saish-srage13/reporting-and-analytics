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
        Schema::create('customer_activity', function (Blueprint $table) {
            $table->id();
            $table->timestamp('date_time')->nullable();
            $table->string('performed_by_name', 512)->nullable();
            $table->text('performed_by_badge_number')->nullable();
            $table->string('store_name', 512)->nullable();
            $table->string('operation', 512)->nullable();
            $table->integer('customer_id')->nullable();
            $table->string('customer_name', 512)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('phone', 512)->nullable();
            $table->string('address', 512)->nullable();
            $table->string('state', 512)->nullable();
            $table->string('med_id', 512)->nullable();
            $table->date('med_exp')->nullable();
            $table->integer('has_data_permission')->nullable();
            $table->text('notes')->nullable();
            $table->string('state_id', 512)->nullable();
            $table->string('alt_id', 512)->nullable();
            $table->string('alt_id_exp', 512)->nullable();
            $table->string('alt_id_type', 512)->nullable();
            $table->string('email', 512)->nullable();
            $table->text('flags')->nullable();
            $table->string('reason', 512)->nullable();
            $table->timestamp('last_updated')->nullable();
            $table->date('state_id_exp')->nullable();
            $table->string('consents_to_sms', 512)->nullable();
            $table->string('consents_to_email', 512)->nullable();
            $table->string('customer_groups', 512)->nullable();
            $table->string('performed_by_id', 512)->nullable();
            $table->bigInteger('store_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_activity');
    }
};

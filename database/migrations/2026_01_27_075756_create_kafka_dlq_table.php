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
        Schema::create('kafka_dlq', function (Blueprint $table) {
            $table->id();
            
            // Original Kafka message metadata
            $table->string('original_topic', 255);
            $table->integer('original_partition')->nullable();
            $table->bigInteger('original_offset')->nullable();
            $table->string('consumer_group_id', 255)->nullable();
            
            // Message content
            $table->longText('message_body'); // JSON encoded original message
            $table->json('message_headers')->nullable(); // Kafka headers if any
            
            // Error information
            $table->string('error_class', 255)->nullable(); // Exception class name
            $table->text('error_message'); // Exception message
            $table->longText('error_trace')->nullable(); // Full stack trace
            $table->string('handler_class', 255)->nullable(); // Which handler failed
            
            // Retry information
            $table->integer('retry_attempts')->default(0); // Number of retries attempted
            $table->integer('max_retry_attempts')->default(3); // Max retries configured
            $table->json('retry_history')->nullable(); // Array of retry timestamps and errors
            
            // Processing status
            $table->enum('status', ['pending', 'reprocessed', 'ignored', 'failed'])->default('pending');
            $table->timestamp('reprocessed_at')->nullable();
            $table->text('reprocess_notes')->nullable(); // Notes when manually reprocessed
            
            // DLQ topic information (if published to DLQ topic)
            $table->string('dlq_topic', 255)->nullable();
            $table->integer('dlq_partition')->nullable();
            $table->bigInteger('dlq_offset')->nullable();
            $table->timestamp('published_to_dlq_at')->nullable();
            
            // Additional metadata
            $table->string('table_name', 255)->nullable(); // Source table name (if available)
            $table->string('event_type', 255)->nullable(); // Event type (if available)
            $table->json('extracted_data')->nullable(); // Parsed data from message (for easier querying)
            
            // Timestamps
            $table->timestamps();
            
            // Indexes for common queries
            $table->index('original_topic');
            $table->index('status');
            $table->index('handler_class');
            $table->index('created_at');
            $table->index(['status', 'created_at']); // For finding pending items
            $table->index('original_offset'); // For deduplication checks
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kafka_dlq');
    }
};

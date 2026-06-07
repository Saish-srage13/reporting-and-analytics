<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;

class KafkaDlq extends Model
{
    protected $table = 'kafka_dlq';

    protected $fillable = [
        'original_topic',
        'original_partition',
        'original_offset',
        'consumer_group_id',
        'message_body',
        'message_headers',
        'error_class',
        'error_message',
        'error_trace',
        'handler_class',
        'retry_attempts',
        'max_retry_attempts',
        'retry_history',
        'status',
        'reprocessed_at',
        'reprocess_notes',
        'dlq_topic',
        'dlq_partition',
        'dlq_offset',
        'published_to_dlq_at',
        'table_name',
        'event_type',
        'extracted_data',
    ];

    protected $casts = [
        'message_headers' => 'array',
        'retry_history' => 'array',
        'extracted_data' => 'array',
        'reprocessed_at' => 'datetime',
        'published_to_dlq_at' => 'datetime',
        'retry_attempts' => 'integer',
        'max_retry_attempts' => 'integer',
        'original_partition' => 'integer',
        'original_offset' => 'integer',
        'dlq_partition' => 'integer',
        'dlq_offset' => 'integer',
    ];

    /**
     * Scope to get pending items
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope to get items by handler
     */
    public function scopeByHandler($query, string $handlerClass)
    {
        return $query->where('handler_class', $handlerClass);
    }

    /**
     * Scope to get items by topic
     */
    public function scopeByTopic($query, string $topic)
    {
        return $query->where('original_topic', $topic);
    }

    /**
     * Get the decoded message body
     */
    public function getDecodedMessageBody(): array
    {
        $decoded = json_decode($this->message_body, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Mark as reprocessed
     */
    public function markAsReprocessed(?string $notes = null): void
    {
        $this->update([
            'status' => 'reprocessed',
            'reprocessed_at' => now(),
            'reprocess_notes' => $notes,
        ]);
    }

    /**
     * Mark as ignored
     */
    public function markAsIgnored(?string $notes = null): void
    {
        $this->update([
            'status' => 'ignored',
            'reprocess_notes' => $notes,
        ]);
    }
}

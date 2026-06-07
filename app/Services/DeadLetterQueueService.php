<?php

namespace App\Services;

use App\Kafka\DataObject\GenericMessage;
use App\Models\KafkaDlq;
use Exception;
use Illuminate\Support\Facades\Log;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Facades\Kafka;

class DeadLetterQueueService
{
    /**
     * Store failed message in database and publish to DLQ topic
     *
     * @param ConsumerMessage|GenericMessage $message The original Kafka message
     * @param Exception $exception The exception that caused the failure
     * @param string|null $handlerClass The handler class that failed
     * @param int $retryAttempts Number of retry attempts made
     * @param int $maxRetryAttempts Maximum retry attempts configured
     * @param array|null $retryHistory History of retry attempts
     * @param array|null $extractedData Extracted/parsed data from message (for easier querying)
     * @return KafkaDlq The created DLQ record
     */
    public function handleFailedMessage(
        ConsumerMessage|GenericMessage $message,
        Exception $exception,
        ?string $handlerClass = null,
        int $retryAttempts = 0,
        int $maxRetryAttempts = 3,
        ?array $retryHistory = null,
        ?array $extractedData = null
    ): KafkaDlq {
        // Get the underlying ConsumerMessage if it's a GenericMessage
        $consumerMessage = $message instanceof GenericMessage 
            ? $message->getMessage() 
            : $message;

        // Get message body
        $messageBody = $consumerMessage->getBody();
        $messageBodyString = is_string($messageBody) 
            ? $messageBody 
            : json_encode($messageBody);

        // Get topic name
        $originalTopic = $consumerMessage->getTopicName() ?? 'unknown';
        
        // Get DLQ topic name
        $dlqTopicName = $this->getDlqTopicName($originalTopic);
        
        // Extract table name and event type if available
        $tableName = null;
        $eventType = null;
        
        if ($message instanceof GenericMessage) {
            $data = $message->getData();
            $tableName = $data['__source_table'] ?? $data['source']['table'] ?? null;
            $eventType = $message->getEvent();
        } elseif (is_array($messageBody)) {
            $tableName = $messageBody['__source_table'] ?? $messageBody['source']['table'] ?? null;
            $eventType = $messageBody['event'] ?? null;
        }

        // Store in database first
        $dlqRecord = KafkaDlq::create([
            'original_topic' => $originalTopic,
            'original_partition' => $consumerMessage->getPartition(),
            'original_offset' => $consumerMessage->getOffset(),
            'consumer_group_id' => config('kafka.consumer_group_id'),
            'message_body' => $messageBodyString,
            'message_headers' => $consumerMessage->getHeaders(),
            'error_class' => get_class($exception),
            'error_message' => $exception->getMessage(),
            'error_trace' => $exception->getTraceAsString(),
            'handler_class' => $handlerClass,
            'retry_attempts' => $retryAttempts,
            'max_retry_attempts' => $maxRetryAttempts,
            'retry_history' => $retryHistory,
            'status' => 'pending',
            'table_name' => $tableName,
            'event_type' => $eventType,
            'extracted_data' => $extractedData,
        ]);

        Log::info('DeadLetterQueueService: Stored failed message in database', [
            'dlq_id' => $dlqRecord->id,
            'original_topic' => $originalTopic,
            'original_offset' => $consumerMessage->getOffset(),
            'handler_class' => $handlerClass,
            'retry_attempts' => $retryAttempts,
        ]);

        // Publish to DLQ topic (if enabled)
        $dlqConfig = config('kafka.application_dlq', []);
        if ($dlqConfig['publish_to_topic'] ?? true) {
            try {
                $this->publishToDlqTopic($dlqRecord, $consumerMessage, $dlqTopicName);
                
                Log::info('DeadLetterQueueService: Published to DLQ topic', [
                    'dlq_id' => $dlqRecord->id,
                    'dlq_topic' => $dlqTopicName,
                ]);
            } catch (Exception $e) {
                // Log error but don't fail - we've already stored in DB
                Log::error('DeadLetterQueueService: Failed to publish to DLQ topic', [
                    'dlq_id' => $dlqRecord->id,
                    'dlq_topic' => $dlqTopicName,
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            Log::debug('DeadLetterQueueService: Publishing to DLQ topic is disabled', [
                'dlq_id' => $dlqRecord->id,
            ]);
        }

        return $dlqRecord;
    }

    /**
     * Publish message to DLQ topic
     *
     * @param KafkaDlq $dlqRecord The DLQ database record
     * @param ConsumerMessage $originalMessage The original Kafka message
     * @param string $dlqTopicName The DLQ topic name
     * @return void
     */
    protected function publishToDlqTopic(
        KafkaDlq $dlqRecord,
        ConsumerMessage $originalMessage,
        string $dlqTopicName
    ): void {

        // Build DLQ message payload
        $dlqPayload = [
            'original_message' => $this->decodeMessageBody($originalMessage->getBody()),
            'dlq_metadata' => [
                'dlq_id' => $dlqRecord->id,
                'original_topic' => $dlqRecord->original_topic,
                'original_partition' => $dlqRecord->original_partition,
                'original_offset' => $dlqRecord->original_offset,
                'consumer_group_id' => $dlqRecord->consumer_group_id,
                'failed_at' => $dlqRecord->created_at->toIso8601String(),
            ],
            'error' => [
                'class' => $dlqRecord->error_class,
                'message' => $dlqRecord->error_message,
                'trace' => $dlqRecord->error_trace,
            ],
            'retry_info' => [
                'attempts' => $dlqRecord->retry_attempts,
                'max_attempts' => $dlqRecord->max_retry_attempts,
                'history' => $dlqRecord->retry_history,
            ],
            'handler_info' => [
                'handler_class' => $dlqRecord->handler_class,
                'table_name' => $dlqRecord->table_name,
                'event_type' => $dlqRecord->event_type,
            ],
        ];

        // Build headers
        $headers = [
            'X-DLQ-Id' => (string) $dlqRecord->id,
            'X-Original-Topic' => $dlqRecord->original_topic,
            'X-Original-Offset' => (string) ($dlqRecord->original_offset ?? ''),
            'X-Failed-At' => $dlqRecord->created_at->toIso8601String(),
            'X-Handler-Class' => $dlqRecord->handler_class ?? '',
        ];

        // Add original headers if available
        if ($originalMessage->getHeaders()) {
            foreach ($originalMessage->getHeaders() as $key => $value) {
                if (!isset($headers[$key])) {
                    $headers['X-Original-' . $key] = is_array($value) ? json_encode($value) : (string) $value;
                }
            }
        }

        // Publish to Kafka
        $producer = Kafka::publish()
            ->onTopic($dlqTopicName);

        // Add SASL configuration if needed
        $kafkaConfig = config('kafka');
        $securityProtocol = $kafkaConfig['securityProtocol'] ?? 'PLAINTEXT';
        $saslConfig = $kafkaConfig['sasl'] ?? [];

        if (in_array($securityProtocol, ['SASL_PLAINTEXT', 'SASL_SSL']) &&
            !empty($saslConfig['username']) && !empty($saslConfig['password'])) {
            $mechanism = $saslConfig['mechanisms'] ?? 'PLAIN';
            if ($mechanism === 'PLAINTEXT') {
                $mechanism = 'PLAIN';
            }

            $producer->withSasl(
                password: $saslConfig['password'],
                username: $saslConfig['username'],
                mechanisms: $mechanism,
                securityProtocol: $securityProtocol
            );
        }

        $producer->withBody($dlqPayload)
            ->withHeaders($headers)
            ->send();

        // Update DLQ record with topic info (we don't have partition/offset from producer)
        $dlqRecord->update([
            'dlq_topic' => $dlqTopicName,
            'published_to_dlq_at' => now(),
        ]);
    }

    /**
     * Get DLQ topic name for a given original topic
     *
     * @param string $originalTopic
     * @return string
     */
    protected function getDlqTopicName(string $originalTopic): string
    {
        $dlqConfig = config('kafka.application_dlq', []);
        $topicPattern = $dlqConfig['topic_name_pattern'] ?? '{topic}.dlq';
        
        return str_replace('{topic}', $originalTopic, $topicPattern);
    }

    /**
     * Decode message body to array
     *
     * @param mixed $body
     * @return array
     */
    protected function decodeMessageBody($body): array
    {
        if (is_array($body)) {
            return $body;
        }

        if (is_string($body)) {
            $decoded = json_decode($body, true);
            return is_array($decoded) ? $decoded : ['raw' => $body];
        }

        return ['raw' => (string) $body];
    }
}

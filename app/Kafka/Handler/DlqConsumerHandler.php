<?php

namespace App\Kafka\Handler;

use App\Models\KafkaDlq;
use App\Services\DlqReplayService;
use Exception;
use Illuminate\Support\Facades\Log;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Contracts\MessageConsumer;

/**
 * Handler for messages consumed from the DLQ Kafka topic.
 * One retry using same handler + payload; always manual commit (success or failure).
 */
class DlqConsumerHandler
{
    public function __construct(
        private DlqReplayService $replayService
    ) {
    }

    public function __invoke(ConsumerMessage $message, MessageConsumer $messageConsumer): void
    {
        $body = $this->decodeBody($message->getBody());
        $dlqId = $this->extractDlqId($body, $message->getHeaders());
        if (!$dlqId) {
            Log::error('DlqConsumerHandler: Could not determine dlq_id from message', [
                'topic' => $message->getTopicName(),
                'offset' => $message->getOffset(),
            ]);
            $messageConsumer->commit($message);
            return;
        }

        $record = KafkaDlq::find($dlqId);
        if (!$record) {
            Log::warning('DlqConsumerHandler: DLQ record not found, committing to skip', ['dlq_id' => $dlqId]);
            $messageConsumer->commit($message);
            return;
        }

        try {
            $this->replayService->replay($record);

            $record->markAsReprocessed('Reprocessed by DLQ consumer (1st retry)');
            $this->appendRetryHistory($record, 'dlq_consumer', true, null);

            Log::info('DlqConsumerHandler: Replay succeeded, committing', ['dlq_id' => $dlqId]);
        } catch (Exception $e) {
            $record->increment('retry_attempts');
            $this->appendRetryHistory($record, 'dlq_consumer', false, $e);
            Log::warning('DlqConsumerHandler: Replay failed, leaving pending for cron', [
                'dlq_id' => $dlqId,
                'error' => $e->getMessage(),
            ]);
        }

        $messageConsumer->commit($message);
    }

    private function decodeBody(mixed $body): array
    {
        if (is_array($body)) {
            return $body;
        }
        if (is_string($body)) {
            $decoded = json_decode($body, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    private function extractDlqId(array $body, ?array $headers): ?int
    {
        $id = $body['dlq_metadata']['dlq_id'] ?? null;
        if ($id !== null) {
            return (int) $id;
        }
        if (!empty($headers['X-DLQ-Id'])) {
            $h = $headers['X-DLQ-Id'];
            return is_array($h) ? (int) ($h[0] ?? 0) : (int) $h;
        }
        return null;
    }

    private function appendRetryHistory(KafkaDlq $record, string $source, bool $success, ?Exception $e): void
    {
        $history = $record->retry_history ?? [];
        $history[] = [
            'source' => $source,
            'success' => $success,
            'timestamp' => now()->toIso8601String(),
            'error_class' => $e ? get_class($e) : null,
            'error_message' => $e?->getMessage(),
        ];
        $record->update(['retry_history' => $history]);
    }
}

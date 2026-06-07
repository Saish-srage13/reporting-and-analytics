<?php

namespace App\Services;

use App\Kafka\DataObject\GenericMessage;
use App\Kafka\DataObject\ReplayConsumerMessage;
use App\Models\KafkaDlq;
use Exception;
use Illuminate\Support\Facades\Log;

/**
 * Replays a DLQ record by invoking the same handler with the stored payload.
 * Used by DLQ Kafka consumer and dlq:process cron.
 */
class DlqReplayService
{
    /**
     * Execute the handler for the given DLQ record (same handler + payload as original).
     *
     * @throws Exception When the handler throws
     */
    public function replay(KafkaDlq $record): void
    {
        $handlerClass = $record->handler_class;
        if (!$handlerClass || !class_exists($handlerClass)) {
            throw new Exception("Invalid or missing handler_class for DLQ id {$record->id}: {$handlerClass}");
        }

        $body = $record->getDecodedMessageBody();
        if (empty($body)) {
            $body = json_decode($record->message_body, true) ?: ['raw' => $record->message_body];
        }

        $replayMessage = new ReplayConsumerMessage(
            body: $body,
            topicName: $record->original_topic,
            partition: $record->original_partition,
            offset: $record->original_offset,
            headers: $record->message_headers,
        );

        $genericMessage = new GenericMessage($replayMessage);
        $handler = resolve($handlerClass);
        $handler->handle($genericMessage);

        Log::info('DlqReplayService: Replay succeeded', [
            'dlq_id' => $record->id,
            'handler_class' => $handlerClass,
        ]);
    }
}

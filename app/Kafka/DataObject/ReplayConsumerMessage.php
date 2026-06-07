<?php

namespace App\Kafka\DataObject;

use Junges\Kafka\Contracts\ConsumerMessage;

/**
 * Fake ConsumerMessage for replaying DLQ payloads without consuming from Kafka.
 * Used by DLQ consumer and dlq:process cron to invoke the same handler with stored payload.
 */
class ReplayConsumerMessage implements ConsumerMessage
{
    public function __construct(
        private mixed $body,
        private ?string $topicName = null,
        private ?int $partition = null,
        private ?int $offset = null,
        private ?array $headers = null,
        private mixed $key = null,
        private ?int $timestamp = null,
        private ?string $messageIdentifier = null,
    ) {
    }

    public function getBody(): mixed
    {
        return $this->body;
    }

    public function getTopicName(): ?string
    {
        return $this->topicName;
    }

    public function getPartition(): ?int
    {
        return $this->partition;
    }

    public function getOffset(): ?int
    {
        return $this->offset;
    }

    public function getHeaders(): ?array
    {
        return $this->headers;
    }

    public function getKey(): mixed
    {
        return $this->key;
    }

    public function getTimestamp(): ?int
    {
        return $this->timestamp;
    }

    public function getMessageIdentifier(): string
    {
        return $this->messageIdentifier ?? '';
    }
}

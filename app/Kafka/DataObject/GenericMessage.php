<?php

namespace App\Kafka\DataObject;

use Junges\Kafka\Contracts\ConsumerMessage;

class GenericMessage
{
    public function __construct(
        private ConsumerMessage $message
    ) {
    }

    public function getEvent(): ?string
    {
        $body = $this->getDecodedBody();
        
        return $body['event'] ?? null;
    }

    /**
     * Get the data payload from the message.
     * Returns the 'data' field if present, otherwise returns all fields except 'event'.
     * For Debezium messages with 'payload' structure, returns the payload content.
     *
     * @return array
     */
    public function getData(): array
    {
        $body = $this->getDecodedBody();
        
        // Debezium messages have structure: {schema: {...}, payload: {...}}
        // Return the payload if it exists
        if (isset($body['payload']) && is_array($body['payload'])) {
            return $body['payload'];
        }
        
        // If there's a 'data' field, return it
        if (isset($body['data']) && is_array($body['data'])) {
            return $body['data'];
        }
        
        // Otherwise, return all fields except 'event'
        $data = $body;
        unset($data['event']);
        
        return $data;
    }

    /**
     * Get the decoded message body as an array.
     *
     * @return array
     */
    private function getDecodedBody(): array
    {
        $body = $this->message->getBody();
        
        if (is_string($body)) {
            $decoded = json_decode($body, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
            return [];
        } elseif (is_array($body)) {
            return $body;
        }
        
        return [];
    }

    public function getMessage(): ConsumerMessage
    {
        return $this->message;
    }

    public function getBody()
    {
        return $this->message->getBody();
    }

    public function getTopicName(): ?string
    {
        return $this->message->getTopicName();
    }

    public function getPartition(): ?int
    {
        return $this->message->getPartition();
    }

    public function getOffset(): ?int
    {
        return $this->message->getOffset();
    }

    public function getHeaders(): ?array
    {
        return $this->message->getHeaders();
    }
}


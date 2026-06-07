<?php

namespace App\Handlers;

use Illuminate\Support\Facades\Log;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Contracts\MessageConsumer;

class KafkaTestMessageHandler
{
    /**
     * Handle the Kafka message.
     *
     * @param ConsumerMessage $message
     * @param MessageConsumer $messageConsumer
     * @return void
     */
    public function __invoke(ConsumerMessage $message, MessageConsumer $messageConsumer): void
    {
        $data = [
            'topic' => $message->getTopicName(),
            'partition' => $message->getPartition(),
            'offset' => $message->getOffset(),
            'headers' => $message->getHeaders(),
        ];

        $body = $message->getBody();
        
        if (is_string($body)) {
            $decoded = json_decode($body, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $data['body'] = $decoded;
            } else {
                $data['body'] = $body;
            }
        } else {
            $data['body'] = $body;
        }

        Log::info('Kafka message received', $data);
    }
}


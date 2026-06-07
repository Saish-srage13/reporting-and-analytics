<?php

namespace App\Console\Commands;

use App\Kafka\Handler\DlqConsumerHandler;
use Illuminate\Console\Command;
use Junges\Kafka\Facades\Kafka;

class DlqConsumer extends Command
{
    protected $signature = 'kafka:consume-dlq 
                            {--topic= : DLQ topic (default: from config kafka.default_events_topic + .dlq)}';

    protected $description = 'Consume DLQ Kafka topic: one retry per message with same handler+payload, then manual commit';

    public function handle(): int
    {
        $topic = $this->option('topic') ?: $this->getDefaultDlqTopic();

        $this->info('Starting DLQ Consumer');
        $this->info("Topic: {$topic}");
        $this->newLine();
        $this->warn('Press Ctrl+C to stop');
        $this->newLine();

        try {
            $kafkaConfig = config('kafka');
            $securityProtocol = $kafkaConfig['securityProtocol'] ?? 'PLAINTEXT';
            $saslConfig = $kafkaConfig['sasl'] ?? [];
            $brokers = $kafkaConfig['brokers'] ?? 'localhost:9092';
            $consumerGroupId = ($kafkaConfig['consumer_group_id'] ?? 'group') . '-dlq';

            $handler = app(DlqConsumerHandler::class);

            $consumerBuilder = Kafka::consumer([$topic])
                ->withHandler($handler)
                ->withConsumerGroupId($consumerGroupId)
                ->withManualCommit()
                ->withOption('auto.offset.reset', config('kafka.offset_reset', 'latest'))
                ->withOption('bootstrap.servers', $brokers);

            if (in_array($securityProtocol, ['SASL_PLAINTEXT', 'SASL_SSL'])
                && !empty($saslConfig['username']) && !empty($saslConfig['password'])) {
                $mechanism = $saslConfig['mechanisms'] ?? 'PLAIN';
                if ($mechanism === 'PLAINTEXT') {
                    $mechanism = 'PLAIN';
                }
                $consumerBuilder->withSasl(
                    password: $saslConfig['password'],
                    username: $saslConfig['username'],
                    mechanisms: $mechanism,
                    securityProtocol: $securityProtocol
                );
                if ($securityProtocol === 'SASL_SSL') {
                    $consumerBuilder->withOptions([
                        'ssl.endpoint.identification.algorithm' => 'https',
                    ]);
                }
            }

            $consumer = $consumerBuilder->build();
            $this->info("Listening on '{$topic}' (manual commit)...");
            $this->newLine();

            $consumer->consume();

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Error: ' . $e->getMessage());
            $this->error($e->getTraceAsString());
            return Command::FAILURE;
        }
    }

    private function getDefaultDlqTopic(): string
    {
        $eventsTopic = config('kafka.default_events_topic', 'events');
        $pattern = config('kafka.application_dlq.topic_name_pattern', '{topic}.dlq');
        return str_replace('{topic}', $eventsTopic, $pattern);
    }
}

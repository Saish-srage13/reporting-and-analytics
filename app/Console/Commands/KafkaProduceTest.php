<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Junges\Kafka\Facades\Kafka;

class KafkaProduceTest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kafka:produce-test
                            {--topic=test-topic : The Kafka topic to produce messages to}
                            {--message= : Custom message content (optional)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'POC: Produce test messages to Kafka topic';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $topic = $this->option('topic');
        $customMessage = $this->option('message');

        $this->info("Starting Kafka Producer POC");
        $this->info("Topic: {$topic}");
        $this->newLine();

        try {
            $message = $customMessage
                ? $customMessage
                : "Test message - " . now()->toDateTimeString();

            $payload = [
                'message' => $message,
                'timestamp' => now()->toIso8601String(),
                'metadata' => [
                    'source' => 'laravel-kafka-poc',
                    'version' => '1.0',
                ],
            ];

            $this->line("Producing message...");

            Kafka::publish()
                ->onTopic($topic)
                ->withBodyKey('data', $payload)
                ->withHeaders([
                    'X-Message-Id' => uniqid('msg_', true),
                    'X-Source' => 'reporting-service',
                ])
                ->send();

            $this->newLine();
            $this->info("Successfully produced message to topic '{$topic}'");
            $this->info("You can now run: php artisan kafka:consume-test --topic={$topic}");

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Error producing messages: " . $e->getMessage());
            $this->error("Stack trace: " . $e->getTraceAsString());
            return Command::FAILURE;
        }
    }
}

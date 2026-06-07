<?php

namespace App\Console\Commands;

use App\Handlers\KafkaTestMessageHandler;
use Illuminate\Console\Command;
use Junges\Kafka\Facades\Kafka;

class KafkaConsumeTest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kafka:consume-test 
                            {--topic=test-topic : The Kafka topic to consume messages from}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'POC: Consume messages from Kafka topic';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $topic = $this->option('topic');

        $this->info("Starting Kafka Consumer POC");
        $this->info("Topic: {$topic}");
        $this->newLine();
        $this->warn("Press Ctrl+C to stop consuming");
        $this->newLine();

        try {
            $consumer = Kafka::consumer()
                ->subscribe($topic)
                ->withHandler(new KafkaTestMessageHandler())
                ->withConsumerGroupId(config('kafka.consumer_group_id'))
                ->withAutoCommit()
                ->withOption('auto.offset.reset', config('kafka.offset_reset', 'latest'))
                ->build();

            $this->info("Listening for messages on topic '{$topic}'...");
            $this->newLine();

            $consumer->consume();

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Error consuming messages: " . $e->getMessage());
            $this->error("Stack trace: " . $e->getTraceAsString());
            return Command::FAILURE;
        }
    }
}
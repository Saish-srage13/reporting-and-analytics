<?php

namespace App\Console\Commands;

use App\Kafka\Handler\GenericHandler;
use Illuminate\Console\Command;
use Junges\Kafka\Facades\Kafka;

class KafkaConsumeEventsTest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kafka:consume-events-test 
                            {--topic=backoffice.demo_db_saas_3.events : The Kafka topic to consume messages from}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test: Consume event messages from Kafka events topic and route to handlers';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $topic = $this->option('topic');
        $offsetReset = config('kafka.offset_reset', 'latest');
        $consumerGroupId = config('kafka.consumer_group_id') . '-test';

        $this->info("Starting Events Consumer Test");
        $this->info("Topic: {$topic}");
        $this->info("Consumer Group: {$consumerGroupId}");
        $this->info("Offset Reset: {$offsetReset}");
        $this->newLine();
        
        if ($offsetReset === 'latest') {
            $this->warn("⚠️  Offset reset is set to 'latest' - only NEW messages will be consumed!");
            $this->warn("   To consume existing messages, set KAFKA_OFFSET_RESET=earliest in .env");
            $this->newLine();
        }
        
        $this->warn("Press Ctrl+C to stop consuming");
        $this->newLine();
        $this->info("📋 Monitoring logs at: storage/logs/laravel.log");
        $this->newLine();

        try {
            $consumer = Kafka::consumer()
                ->subscribe($topic)
                ->withHandler(new GenericHandler())
                ->withConsumerGroupId($consumerGroupId)
                ->withAutoCommit()
                ->withOption('auto.offset.reset', $offsetReset)
                ->build();

            $this->info("✅ Consumer built successfully");
            $this->info("🔍 Listening for messages on topic '{$topic}'...");
            $this->newLine();
            $this->line("💡 Tip: Check storage/logs/laravel.log for detailed message processing logs");
            $this->newLine();

            $consumer->consume();

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error("❌ Error consuming messages: " . $e->getMessage());
            $this->error("Stack trace: " . $e->getTraceAsString());
            return Command::FAILURE;
        }
    }
}


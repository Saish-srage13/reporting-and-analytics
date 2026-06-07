<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Junges\Kafka\Facades\Kafka;

class EventsProducer extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kafka:produce-events 
                            {--event=customer.activity : The event name to produce}
                            {--topic=events : The Kafka topic to produce messages to}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Produce test event messages to Kafka topic for testing event handlers';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $event = $this->option('event');
        $topic = $this->option('topic');

        $this->info("Starting Events Producer");
        $this->info("Topic: {$topic}");
        $this->info("Event: {$event}");
        $this->newLine();

        try {
            $payload = $this->getEventPayload($event);

            if ($payload === null) {
                $this->error("Unknown event: {$event}");
                $this->line("Available events: customer.activity");
                return Command::FAILURE;
            }

            $messageBody = [
                'event' => $event,
                'data' => $payload,
            ];

            $this->line("Producing message...");

            Kafka::publish()
                ->onTopic($topic)
                ->withBody($messageBody)
                ->withHeaders([
                    'X-Message-Id' => uniqid('msg_', true),
                    'X-Source' => 'reporting-service',
                    'X-Event' => $event,
                ])
                ->send();

            $this->newLine();
            $this->info("Successfully produced message to topic '{$topic}'");
            $this->info("You can now run: php artisan kafka:consume-events --topic={$topic}");

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Error producing messages: " . $e->getMessage());
            $this->error("Stack trace: " . $e->getTraceAsString());
            return Command::FAILURE;
        }
    }

    /**
     * Get the payload for a specific event.
     *
     * @param string $event
     * @return array|null
     */
    private function getEventPayload(string $event): ?array
    {
        return match ($event) {
            'customer.activity' => $this->getCustomerActivityPayload(),
            default => null,
        };
    }

    /**
     * Get the payload for customer.activity event.
     *
     * @return array
     */
    private function getCustomerActivityPayload(): array
    {
        // Empty data as per requirements - the handler will run the query
        return [];
    }
}


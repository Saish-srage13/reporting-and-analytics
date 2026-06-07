<?php

namespace App\Console\Commands;

use App\Kafka\Handler\GenericHandler;
use App\Kafka\Middleware\RetryMiddleware;
use Illuminate\Console\Command;
use Junges\Kafka\Facades\Kafka;

class EventsConsumer extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kafka:consume-events 
                            {--topic= : The Kafka topic to consume messages from (defaults to config value)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Consume event messages from Kafka topic and route to appropriate handlers';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $topic = $this->option('topic') ?: config('kafka.default_events_topic', 'events');

        $this->info("Starting Events Consumer");
        $this->info("Topic: {$topic}");
        $this->newLine();
        $this->warn("Press Ctrl+C to stop consuming");
        $this->newLine();

        try {
            $kafkaConfig = config('kafka');
            $securityProtocol = $kafkaConfig['securityProtocol'] ?? 'PLAINTEXT';
            $saslConfig = $kafkaConfig['sasl'] ?? [];
            $brokers = $kafkaConfig['brokers'] ?? 'localhost:9092';
            
            $this->info("Kafka Brokers: {$brokers}");
            $this->info("Security Protocol: {$securityProtocol}");
            $this->info("SASL Username: " . ($saslConfig['username'] ? 'SET' : 'NOT SET'));
            $this->info("SASL Password: " . ($saslConfig['password'] ? 'SET' : 'NOT SET'));
            $this->newLine();
            
            $handler = new GenericHandler();
            $retryMiddleware = new RetryMiddleware($handler);
            
            $useManualCommit = !($kafkaConfig['auto_commit'] ?? false);
            
            $consumerBuilder = Kafka::consumer([$topic])
                ->withHandler($retryMiddleware)
                ->withConsumerGroupId($kafkaConfig['consumer_group_id'])
                ->withOption('auto.offset.reset', config('kafka.offset_reset', 'latest'))
                ->withOption('bootstrap.servers', $brokers);
            
            if ($useManualCommit) {
                $consumerBuilder->withManualCommit();
                $this->info("Manual offset commit: ENABLED (recommended)");
            } else {
                $consumerBuilder->withAutoCommit();
                $this->info("Auto offset commit: ENABLED (consider switching to manual for better control)");
            }
            
            // Add SASL/SSL configuration if needed (for Confluent Cloud)
            if (in_array($securityProtocol, ['SASL_PLAINTEXT', 'SASL_SSL']) && 
                !empty($saslConfig['username']) && !empty($saslConfig['password'])) {
                
                $this->info("Configuring SASL authentication...");
                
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
                
                // Add SSL options for SASL_SSL
                if ($securityProtocol === 'SASL_SSL') {
                    $consumerBuilder->withOptions([
                        'ssl.endpoint.identification.algorithm' => 'https',
                    ]);
                }
            } else {
                $this->warn("SASL not configured - using PLAINTEXT (will fail with Confluent Cloud)");
            }
            
            $consumer = $consumerBuilder->build();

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


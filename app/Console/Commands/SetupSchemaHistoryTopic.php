<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Junges\Kafka\Facades\Kafka;

class SetupSchemaHistoryTopic extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kafka-connect:setup-schema-history 
                            {--bootstrap-server= : Kafka bootstrap server (default: from config)}
                            {--server-name= : Database server name (default: from config)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create the Debezium schema history topic if it does not exist';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $debeziumConfig = config('kafka.debezium');
        $serverName = $this->option('server-name') ?? $debeziumConfig['database']['server_name'];
        $bootstrapServer = $this->option('bootstrap-server') ?? $debeziumConfig['kafka']['bootstrap_servers'];
        $topicName = "schema-changes.{$serverName}";

        $this->info('Setting up Debezium Schema History Topic');
        $this->newLine();
        $this->info("Topic name: {$topicName}");
        $this->info("Bootstrap server: {$bootstrapServer}");
        $this->newLine();

        try {
            // Use Kafka Admin API to create topic
            $admin = Kafka::createAdminClient($bootstrapServer);

            // Check if topic exists
            $topics = $admin->listTopics();
            if (in_array($topicName, $topics)) {
                $this->info("✓ Topic '{$topicName}' already exists");
                return Command::SUCCESS;
            }

            // Create topic with configuration
            $admin->createTopic($topicName, [
                'num_partitions' => 1,
                'replication_factor' => 1,
                'config' => [
                    'cleanup.policy' => 'compact',
                    'retention.ms' => '-1',
                ],
            ]);

            $this->newLine();
            $this->info("✓ Schema history topic '{$topicName}' created successfully!");
            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error("Failed to create topic: {$e->getMessage()}");
            $this->newLine();
            $this->comment("Note: The topic may be auto-created when Debezium connector starts.");
            return Command::FAILURE;
        }
    }
}

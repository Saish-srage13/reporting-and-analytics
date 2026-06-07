<?php

namespace App\Console\Commands;

use App\Libraries\KafkaConnectClient;
use Illuminate\Console\Command;

class DeleteDebeziumConnector extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kafka-connect:delete 
                            {name : The name of the connector to delete}
                            {--url= : Kafka Connect URL (overrides config)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete a Debezium connector using Kafka Connect REST API';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $connectorName = $this->argument('name');
        $connectUrl = $this->option('url');

        $this->info('Deleting Debezium Connector');
        $this->newLine();

        try {
            // Initialize client
            $client = $connectUrl 
                ? new KafkaConnectClient($connectUrl)
                : new KafkaConnectClient();

            $this->info("Kafka Connect URL: {$client->getBaseUrl()}");
            $this->info("Connector name: {$connectorName}");
            $this->newLine();

            // Confirm deletion
            if (!$this->confirm("Are you sure you want to delete connector '{$connectorName}'?", false)) {
                $this->warn('Deletion cancelled.');
                return Command::SUCCESS;
            }

            $this->newLine();

            // Delete connector
            $this->info('Deleting connector...');
            $client->deleteConnector($connectorName);

            $this->newLine();
            $this->info("✓ Connector '{$connectorName}' deleted successfully!");
            $this->newLine();

            return Command::SUCCESS;

        } catch (\InvalidArgumentException $e) {
            $this->error("Invalid input: {$e->getMessage()}");
            return Command::FAILURE;

        } catch (\RuntimeException $e) {
            $this->error("Failed to delete connector: {$e->getMessage()}");
            return Command::FAILURE;

        } catch (\Exception $e) {
            $this->error("Unexpected error: {$e->getMessage()}");
            $this->error($e->getTraceAsString());
            return Command::FAILURE;
        }
    }
}


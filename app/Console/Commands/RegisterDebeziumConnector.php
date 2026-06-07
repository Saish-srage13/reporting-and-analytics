<?php

namespace App\Console\Commands;

use App\Libraries\ConfluentCloudTopicsClient;
use App\Libraries\KafkaConnectClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class RegisterDebeziumConnector extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kafka-connect:register 
                            {--config=debezium-connector-config.json : Path to the connector configuration JSON file}
                            {--name= : Connector name (overrides config file)}
                            {--url= : Kafka Connect URL (overrides config)}
                            {--force : Skip confirmation prompt when updating existing connector}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Register a Debezium connector using Kafka Connect REST API';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $configPath = $this->option('config');
        $connectUrl = $this->option('url');
        $connectorNameOverride = $this->option('name');

        $this->info('Registering Debezium Connector');
        $this->newLine();

        // Validate config file exists
        if (!File::exists($configPath)) {
            $this->error("Configuration file not found: {$configPath}");
            return Command::FAILURE;
        }

        try {
            // Initialize client
            $client = $connectUrl 
                ? new KafkaConnectClient($connectUrl)
                : new KafkaConnectClient();

            $this->info("Kafka Connect URL: {$client->getBaseUrl()}");
            $this->info("Config file: {$configPath}");
            $this->newLine();

            // Load and process config file with environment variables
            $this->info('Loading configuration...');
            $config = $this->loadAndProcessConfig($configPath, $connectorNameOverride);

            $connectorName = $config['name'];
            
            // Check if connector exists
            $connectorExists = $client->connectorExists($connectorName);
            
            if ($connectorExists) {
                $this->warn("Connector '{$connectorName}' already exists.");
                if (!$this->option('force')) {
                    if (!$this->confirm('Do you want to update it with the new configuration?', true)) {
                        $this->info('Operation cancelled.');
                        return Command::SUCCESS;
                    }
                } else {
                    $this->info('Force flag set, proceeding with update...');
                }
                $this->info('Updating connector configuration...');
            } else {
                $this->info('Registering new connector...');
            }

            // Register or update connector
            $response = $client->createOrUpdateConnector($config);

            $this->newLine();
            $action = $connectorExists ? 'updated' : 'registered';
            $this->info("✓ Connector {$action} successfully!");
            $this->newLine();

            // Display response
            $this->line('Connector Details:');
            $this->table(
                ['Field', 'Value'],
                [
                    ['Name', $response['name'] ?? 'N/A'],
                    ['Config', json_encode($response['config'] ?? [], JSON_PRETTY_PRINT)],
                ]
            );

            // Show connector name for status check
            $connectorName = $response['name'] ?? 'unknown';
            $this->newLine();
            $this->comment("Check connector status with:");
            $this->line("  curl {$client->getBaseUrl()}connectors/{$connectorName}/status");

            // Create application DLQ topic if configured (Confluent Cloud API or manual note)
            $this->createApplicationDlqTopicIfNeeded();

            return Command::SUCCESS;

        } catch (\InvalidArgumentException $e) {
            $this->error("Invalid configuration: {$e->getMessage()}");
            return Command::FAILURE;

        } catch (\RuntimeException $e) {
            $this->error("Failed to register connector: {$e->getMessage()}");
            return Command::FAILURE;

        } catch (\Exception $e) {
            $this->error("Unexpected error: {$e->getMessage()}");
            $this->error($e->getTraceAsString());
            return Command::FAILURE;
        }
    }

    /**
     * Load configuration file and replace placeholders with environment values
     *
     * @param string $configPath
     * @param string|null $connectorNameOverride
     * @return array
     */
    protected function loadAndProcessConfig(string $configPath, ?string $connectorNameOverride = null): array
    {
        $configContent = File::get($configPath);
        $config = json_decode($configContent, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException(
                "Invalid JSON in configuration file: " . json_last_error_msg()
            );
        }

        // Get Debezium configuration from config file
        $debeziumConfig = config('kafka.debezium');
        $kafkaConfig = $debeziumConfig['kafka'];
        $topicConfig = $debeziumConfig['topic'] ?? [];
        $dlqConfig = $debeziumConfig['dlq'] ?? [];
        $errorHandling = $debeziumConfig['error_handling'] ?? [];

        // Determine security protocol (default to PLAINTEXT if not set)
        $securityProtocol = $kafkaConfig['security_protocol'] ?? 'PLAINTEXT';
        $isSaslEnabled = in_array($securityProtocol, ['SASL_PLAINTEXT', 'SASL_SSL']);
        
        // Build SASL JAAS config if credentials are provided and SASL is enabled
        $saslJaasConfig = null;
        if ($isSaslEnabled && !empty($kafkaConfig['sasl_username']) && !empty($kafkaConfig['sasl_password'])) {
            $saslMechanism = $kafkaConfig['sasl_mechanism'] ?? 'PLAIN';
            // Map mechanism to proper class name
            $loginModule = 'plain.PlainLoginModule';
            if (strtoupper($saslMechanism) === 'SCRAM-SHA-256') {
                $loginModule = 'scram.ScramLoginModule';
            } elseif (strtoupper($saslMechanism) === 'SCRAM-SHA-512') {
                $loginModule = 'scram.ScramLoginModule';
            }
            
            $saslJaasConfig = sprintf(
                'org.apache.kafka.common.security.%s required username="%s" password="%s";',
                $loginModule,
                $kafkaConfig['sasl_username'],
                $kafkaConfig['sasl_password']
            );
        }
        
        $saslMechanism = $isSaslEnabled ? ($kafkaConfig['sasl_mechanism'] ?? 'PLAIN') : '';
        $sslEndpointIdentification = ($securityProtocol === 'SASL_SSL' || $securityProtocol === 'SSL') 
            ? ($kafkaConfig['ssl_endpoint_identification_algorithm'] ?? 'https') 
            : '';

        // Build DLQ topic name (with fallback logic)
        $dlqTopicName = $dlqConfig['topic_name'] ?? null;
        if (empty($dlqTopicName)) {
            // Default pattern: {server_name}.errors
            // If database include list is set, use: {server_name}.{database_name}.errors
            $serverName = $debeziumConfig['database']['server_name'] ?? 'backoffice';
            $databaseIncludeList = $debeziumConfig['database']['include_list'] ?? '';
            
            if (!empty($databaseIncludeList)) {
                // If multiple databases, use first one or create a generic name
                $databases = explode(',', $databaseIncludeList);
                $firstDb = trim($databases[0]);
                $dlqTopicName = "{$serverName}.{$firstDb}.errors";
            } else {
                $dlqTopicName = "{$serverName}.errors";
            }
        }

        // Build replacement map
        $replacements = [
            '{{DEBEZIUM_CONNECTOR_NAME}}' => $connectorNameOverride ?? $debeziumConfig['connector_name'],
            '{{DEBEZIUM_CONNECTOR_CLASS}}' => $debeziumConfig['connector_class'] ?? 'MySqlCdcSourceV2',
            '{{DEBEZIUM_ROUTE_TRANSFORM_CLASS}}' => $debeziumConfig['route_transform_class'] ?? 'io.confluent.connect.cloud.transforms.TopicRegexRouter',
            '{{DEBEZIUM_DB_HOST}}' => $debeziumConfig['database']['hostname'],
            '{{DEBEZIUM_DB_PORT}}' => $debeziumConfig['database']['port'],
            '{{DEBEZIUM_DB_USER}}' => $debeziumConfig['database']['user'],
            '{{DEBEZIUM_DB_PASSWORD}}' => $debeziumConfig['database']['password'],
            '{{DEBEZIUM_DB_SERVER_ID}}' => $debeziumConfig['database']['server_id'],
            '{{DEBEZIUM_DB_SERVER_NAME}}' => $debeziumConfig['database']['server_name'],
            '{{DEBEZIUM_DB_INCLUDE_LIST}}' => $debeziumConfig['database']['include_list'],
            '{{DEBEZIUM_TABLE_INCLUDE_LIST}}' => $debeziumConfig['table_include_list'],
            '{{DEBEZIUM_SNAPSHOT_LOCKING_MODE}}' => $debeziumConfig['snapshot_locking_mode'] ?? 'none',
            '{{DEBEZIUM_KAFKA_BOOTSTRAP_SERVERS}}' => $kafkaConfig['bootstrap_servers'],
            '{{DEBEZIUM_KAFKA_SECURITY_PROTOCOL}}' => $securityProtocol,
            '{{DEBEZIUM_KAFKA_SASL_MECHANISM}}' => $saslMechanism,
            '{{DEBEZIUM_KAFKA_SASL_JAAS_CONFIG}}' => $saslJaasConfig ?? '',
            '{{DEBEZIUM_KAFKA_SSL_ENDPOINT_IDENTIFICATION_ALGORITHM}}' => $sslEndpointIdentification,
            '{{DEBEZIUM_TOPIC_CREATION_ENABLE}}' => $topicConfig['creation_enable'] ?? 'true',
            '{{DEBEZIUM_TOPIC_REPLICATION_FACTOR}}' => $topicConfig['replication_factor'] ?? '1',
            '{{DEBEZIUM_TOPIC_PARTITIONS}}' => $topicConfig['partitions'] ?? '1',
            '{{DEBEZIUM_KAFKA_AUTH_MODE}}' => $kafkaConfig['auth_mode'] ?? 'KAFKA_API_KEY',
            '{{DEBEZIUM_KAFKA_API_KEY}}' => $kafkaConfig['api_key'] ?? '',
            '{{DEBEZIUM_KAFKA_API_SECRET}}' => $kafkaConfig['api_secret'] ?? '',
            '{{DEBEZIUM_ERROR_TOLERANCE}}' => $dlqConfig['error_tolerance'] ?? 'all',
            '{{DEBEZIUM_ERROR_LOG_ENABLE}}' => $dlqConfig['error_log_enable'] ?? 'true',
            '{{DEBEZIUM_ERROR_LOG_INCLUDE_MESSAGES}}' => $dlqConfig['error_log_include_messages'] ?? 'true',
            '{{DEBEZIUM_DLQ_TOPIC_NAME}}' => $dlqTopicName,
            '{{DEBEZIUM_DLQ_REPLICATION_FACTOR}}' => $dlqConfig['replication_factor'] ?? $topicConfig['replication_factor'] ?? '1',
            '{{DEBEZIUM_DLQ_PARTITIONS}}' => $dlqConfig['partitions'] ?? $topicConfig['partitions'] ?? '1',
            '{{DEBEZIUM_DLQ_CONTEXT_HEADERS_ENABLE}}' => $dlqConfig['context_headers_enable'] ?? 'true',
            '{{DEBEZIUM_EVENT_PROCESSING_FAILURE_HANDLING_MODE}}' => $errorHandling['event_processing_failure_handling_mode'] ?? 'warn',
            '{{DEBEZIUM_INCONSISTENT_SCHEMA_HANDLING_MODE}}' => $errorHandling['inconsistent_schema_handling_mode'] ?? 'warn',
            '{{DEBEZIUM_SKIP_UNPARSEABLE_DDL}}' => ($errorHandling['skip_unparseable_ddl'] ?? true) ? 'true' : 'false',
        ];

        // Replace placeholders in the array structure (before JSON encoding)
        $processedConfig = $this->replacePlaceholdersInArray($config, $replacements);

        // Remove authentication settings if not configured (for local development with PLAINTEXT)
        if (!$isSaslEnabled && $securityProtocol === 'PLAINTEXT') {
            // Remove SASL/SSL settings if using PLAINTEXT
            $authSettingsToRemove = [
                'schema.history.internal.kafka.producer.security.protocol',
                'schema.history.internal.kafka.consumer.security.protocol',
                'schema.history.internal.kafka.producer.sasl.mechanism',
                'schema.history.internal.kafka.consumer.sasl.mechanism',
                'schema.history.internal.kafka.producer.sasl.jaas.config',
                'schema.history.internal.kafka.consumer.sasl.jaas.config',
                'schema.history.internal.kafka.producer.ssl.endpoint.identification.algorithm',
                'schema.history.internal.kafka.consumer.ssl.endpoint.identification.algorithm',
            ];

            foreach ($authSettingsToRemove as $key) {
                unset($processedConfig['config'][$key]);
            }
        } elseif ($isSaslEnabled && empty($saslJaasConfig)) {
            // If SASL is enabled but no credentials, remove empty JAAS config
            unset($processedConfig['config']['schema.history.internal.kafka.producer.sasl.jaas.config']);
            unset($processedConfig['config']['schema.history.internal.kafka.consumer.sasl.jaas.config']);
        }

        // Validate required fields
        if (empty($processedConfig['name'])) {
            throw new \InvalidArgumentException('Connector name is required');
        }

        if (empty($processedConfig['config']['database.include.list'])) {
            throw new \InvalidArgumentException('database.include.list is required');
        }

        if (empty($processedConfig['config']['table.include.list'])) {
            throw new \InvalidArgumentException('table.include.list is required');
        }

        return $processedConfig;
    }

    /**
     * Recursively replace placeholders in array structure
     *
     * @param array|string $data
     * @param array $replacements
     * @return array|string
     */
    protected function replacePlaceholdersInArray($data, array $replacements)
    {
        if (is_string($data)) {
            // Replace all placeholders in the string
            foreach ($replacements as $placeholder => $value) {
                $data = str_replace($placeholder, $value, $data);
            }
            return $data;
        }

        if (is_array($data)) {
            $result = [];
            foreach ($data as $key => $value) {
                // Recursively process nested arrays and strings
                $processedKey = is_string($key) ? $this->replacePlaceholdersInArray($key, $replacements) : $key;
                $processedValue = $this->replacePlaceholdersInArray($value, $replacements);
                $result[$processedKey] = $processedValue;
            }
            return $result;
        }

        // Return other types as-is (numbers, booleans, null)
        return $data;
    }

    /**
     * Create application-level DLQ topic if Confluent Cloud API is configured; otherwise output manual instructions.
     */
    protected function createApplicationDlqTopicIfNeeded(): void
    {
        $appDlq = config('kafka.application_dlq', []);
        if (empty($appDlq['enabled']) || empty($appDlq['publish_to_topic'])) {
            return;
        }

        $eventsTopic = config('kafka.default_events_topic', 'backoffice.demo_db_saas_3.events');
        $pattern = $appDlq['topic_name_pattern'] ?? '{topic}.dlq';
        $dlqTopicName = str_replace('{topic}', $eventsTopic, $pattern);

        $confluent = config('kafka.confluent_cloud', []);
        $clusterId = $confluent['cluster_id'] ?? null;
        $apiKey = $confluent['api_key'] ?? null;
        $apiSecret = $confluent['api_secret'] ?? null;

        // Try to extract cluster ID from Connect URL if not set
        if (empty($clusterId)) {
            $connectUrl = config('kafka.connect_url', '');
            // Pattern: .../clusters/lkc-xxxxx/... or .../clusters/{cluster_id}/...
            if (preg_match('/\/clusters\/(lkc-[a-z0-9]+)/i', $connectUrl, $matches)) {
                $clusterId = $matches[1];
                $this->line("  <info>Auto-detected cluster ID from Connect URL: {$clusterId}</info>");
            }
        }

        // Debug: show what's configured
        if ($this->option('verbose') || $this->getOutput()->isVerbose()) {
            $this->line("  DLQ Topic: <comment>{$dlqTopicName}</comment>");
            $this->line("  Cluster ID: " . ($clusterId ? "<info>{$clusterId}</info>" : "<error>NOT SET</error>"));
            $this->line("  API Key: " . ($apiKey ? "<info>SET</info>" : "<error>NOT SET</error>"));
            $this->line("  API Secret: " . ($apiSecret ? "<info>SET</info>" : "<error>NOT SET</error>"));
        }

        if (!empty($clusterId) && !empty($apiKey) && !empty($apiSecret)) {
            try {
                $topicsClient = new ConfluentCloudTopicsClient();
                $topicsClient->createTopicIfNotExists($dlqTopicName, 1);
                $this->newLine();
                $this->info("✓ Application DLQ topic created or already exists: <comment>{$dlqTopicName}</comment>");
            } catch (\Throwable $e) {
                $this->newLine();
                $this->warn("Could not create application DLQ topic via API: {$e->getMessage()}");
                $this->line("Create it manually: <comment>ccloud kafka topic create {$dlqTopicName}</comment>");
            }
        } else {
            $this->newLine();
            $this->comment('Application DLQ topic (create manually if needed):');
            $this->line("  <comment>confluent kafka topic create {$dlqTopicName}</comment>");
            $missing = [];
            if (empty($clusterId)) $missing[] = 'CONFLUENT_CLUSTER_ID (or KAFKA_CLUSTER_ID)';
            if (empty($apiKey)) $missing[] = 'CONFLUENT_API_KEY (or KAFKA_USERNAME)';
            if (empty($apiSecret)) $missing[] = 'CONFLUENT_API_SECRET (or KAFKA_PASSWORD)';
            if (!empty($missing)) {
                $this->line('  Missing env vars: <error>' . implode(', ', $missing) . '</error>');
            }
        }
    }
}


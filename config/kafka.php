<?php declare(strict_types=1);

return [
    /*
     | Your kafka brokers url.
     */
    'brokers' => env('KAFKA_BROKERS', 'localhost:9092'),

    /*
     | Default security protocol
     */
    'securityProtocol' =>  env('KAFKA_SECURITY_PROTOCOL', 'PLAINTEXT'),

    /*
     | Default sasl configuration 
     */
    'sasl' => [
        'mechanisms' => env('KAFKA_MECHANISMS', 'PLAIN'),
        'username' => env('KAFKA_USERNAME', null),
        'password' => env('KAFKA_PASSWORD', null)
    ],

    /*
     | Kafka consumers belonging to the same consumer group share a group id.
     | The consumers in a group then divides the topic partitions as fairly amongst themselves as possible by
     | establishing that each partition is only consumed by a single consumer from the group.
     | This config defines the consumer group id you want to use for your project.
     */
    'consumer_group_id' => env('KAFKA_CONSUMER_GROUP_ID', 'group'),

    'consumer_timeout_ms' => env("KAFKA_CONSUMER_DEFAULT_TIMEOUT", 2000),

    /*
     | After the consumer receives its assignment from the coordinator,
     | it must determine the initial position for each assigned partition.
     | When the group is first created, before any messages have been consumed, the position is set according to a configurable
     | offset reset policy (auto.offset.reset). Typically, consumption starts either at the earliest offset or the latest offset.
     | You can choose between "latest", "earliest" or "none".
     */
    'offset_reset' => env('KAFKA_OFFSET_RESET', 'latest'),

    /*
     | Default events topic name for consuming messages
     | This is the topic where Debezium routes all table change events
     | Format: {server_name}.{database_name}.events
     */
    'default_events_topic' => env('KAFKA_DEFAULT_EVENTS_TOPIC', 'backoffice.demo_db_saas_3.events'),

    /*
     | Offset commit strategy:
     | - true: Auto-commit (offsets committed periodically by Kafka)
     | - false: Manual commit (offsets committed only after successful processing or DLQ)
     | 
     | Manual commit is recommended for better control and to prevent message loss.
     | With manual commit, offsets are only committed after:
     |   1. Successful message processing, OR
     |   2. Message sent to DLQ (after max retries)
     */
    'auto_commit' => env('KAFKA_AUTO_COMMIT', false),

    'sleep_on_error' => env('KAFKA_ERROR_SLEEP', 5),

    'partition' => env('KAFKA_PARTITION', 0),

    /*
     | Kafka supports 4 compression codecs: none , gzip , lz4 and snappy
     */
    'compression' => env('KAFKA_COMPRESSION_TYPE', 'snappy'),

    /*
     | Choose if debug is enabled or not.
     */
    'debug' => env('KAFKA_DEBUG', false),


    /*
     | The sleep time in milliseconds that will be used when retrying flush
     */
    'flush_retry_sleep_in_ms' => 100,

    /*
     * The number of retries that will be used when flushing the producer
     */
    'flush_retries' => 10,

    /**
     * The flush timeout in milliseconds
     */
    'flush_timeout_in_ms' => 1000,

    /*
     | The cache driver that will be used
     */
    'cache_driver' => env('KAFKA_CACHE_DRIVER', env('CACHE_DRIVER', env('CACHE_STORE', 'database'))),

    /*
     | Kafka message id key name
     */
    'message_id_key' => env('MESSAGE_ID_KEY', 'laravel-kafka::message-id'),

    /*
     | Kafka Connect REST API URL
     | This is the base URL for the Kafka Connect REST API used to manage connectors
     */
    'connect_url' => env('KAFKA_CONNECT_URL', 'http://localhost:8083'),

    /*
     | Kafka Connect REST API Authentication
     | Confluent Cloud: API keys are scoped per resource. You must use a separate API key
     | for the Connect REST API (created for the Connect cluster in API Access), not the
     | same key used for Kafka produce/consume. Set KAFKA_CONNECT_API_KEY/SECRET here.
     | Local/self-hosted: same key as Kafka or leave empty if Connect has no auth.
     */
    'connect_auth' => [
        'api_key' => env('KAFKA_CONNECT_API_KEY', env('CONFLUENT_API_KEY', env('KAFKA_USERNAME', null))),
        'api_secret' => env('KAFKA_CONNECT_API_SECRET', env('CONFLUENT_API_SECRET', env('KAFKA_PASSWORD', null))),
    ],

    /*
     | Kafka UI URL
     | This is the base URL for Kafka UI used to manage topics via HTTP API
     */
    'kafka_ui_url' => env('KAFKA_UI_URL', 'http://localhost:8080'),

    /*
     | Debezium Connector Configuration
     | These values are used to configure the Debezium MySQL connector
     */
    'debezium' => [
        'connector_name' => env('DEBEZIUM_CONNECTOR_NAME', 'mysql-backoffice-connector'),
        'connector_class' => env('DEBEZIUM_CONNECTOR_CLASS', 'MySqlCdcSourceV2'),
        'route_transform_class' => env('DEBEZIUM_ROUTE_TRANSFORM_CLASS', 'io.confluent.connect.cloud.transforms.TopicRegexRouter'),
        'database' => [
            'hostname' => env('DEBEZIUM_DB_HOST', 'mysql_backoffice'),
            'port' => env('DEBEZIUM_DB_PORT', '3306'),
            'user' => env('DEBEZIUM_DB_USER', 'root'),
            'password' => env('DEBEZIUM_DB_PASSWORD', 'root'),
            'server_id' => env('DEBEZIUM_DB_SERVER_ID', '184054'),
            'server_name' => env('DEBEZIUM_DB_SERVER_NAME', 'backoffice'),
            'include_list' => env('DEBEZIUM_DB_INCLUDE_LIST', ''),
        ],
        'table_include_list' => env('DEBEZIUM_TABLE_INCLUDE_LIST', ''),
        // Snapshot: use "none" for reader/replica (no LOCK TABLES). Use "extended" for primary if you need consistent snapshot with locks.
        'snapshot_locking_mode' => env('DEBEZIUM_SNAPSHOT_LOCKING_MODE', 'none'),
        'kafka' => [
            'bootstrap_servers' => env('DEBEZIUM_KAFKA_BOOTSTRAP_SERVERS', 'kafka:9092'),
            // Confluent Cloud authentication settings
            'security_protocol' => env('DEBEZIUM_KAFKA_SECURITY_PROTOCOL', env('KAFKA_SECURITY_PROTOCOL', 'PLAINTEXT')),
            'sasl_mechanism' => env('DEBEZIUM_KAFKA_SASL_MECHANISM', env('KAFKA_MECHANISMS', 'PLAINTEXT')),
            'sasl_username' => env('DEBEZIUM_KAFKA_SASL_USERNAME', env('KAFKA_USERNAME', null)),
            'sasl_password' => env('DEBEZIUM_KAFKA_SASL_PASSWORD', env('KAFKA_PASSWORD', null)),
            // SSL settings for Confluent Cloud
            'ssl_endpoint_identification_algorithm' => env('DEBEZIUM_KAFKA_SSL_ENDPOINT_IDENTIFICATION_ALGORITHM', 'https'),
            'ssl_ca_location' => env('DEBEZIUM_KAFKA_SSL_CA_LOCATION', null),
            // Kafka API key/secret for Confluent Cloud connectors (different from Connect API credentials)
            'auth_mode' => env('DEBEZIUM_KAFKA_AUTH_MODE', 'KAFKA_API_KEY'),
            'api_key' => env('DEBEZIUM_KAFKA_API_KEY', env('KAFKA_USERNAME', null)),
            'api_secret' => env('DEBEZIUM_KAFKA_API_SECRET', env('KAFKA_PASSWORD', null)),
        ],
        // Topic creation settings (configurable for Confluent Cloud)
        'topic' => [
            'creation_enable' => env('DEBEZIUM_TOPIC_CREATION_ENABLE', 'true'),
            'replication_factor' => env('DEBEZIUM_TOPIC_REPLICATION_FACTOR', '1'),
            'partitions' => env('DEBEZIUM_TOPIC_PARTITIONS', '1'),
        ],
        // MySqlCdcSourceV2 error-handling (Confluent Cloud). DLQ config not supported for source connectors.
        'error_handling' => [
            'event_processing_failure_handling_mode' => env('DEBEZIUM_EVENT_PROCESSING_FAILURE_HANDLING_MODE', 'warn'),
            'inconsistent_schema_handling_mode' => env('DEBEZIUM_INCONSISTENT_SCHEMA_HANDLING_MODE', 'warn'),
            'skip_unparseable_ddl' => env('DEBEZIUM_SKIP_UNPARSEABLE_DDL', true),
        ],
        // Dead Letter Queue (DLQ) configuration for connector-level errors
        'dlq' => [
            // DLQ topic name pattern. If not set, defaults to: {server_name}.errors
            // You can use placeholders: {server_name}, {database_name}
            'topic_name' => env('DEBEZIUM_DLQ_TOPIC_NAME', null),
            // Replication factor for DLQ topic (should match your Kafka cluster setup)
            'replication_factor' => env('DEBEZIUM_DLQ_REPLICATION_FACTOR', env('DEBEZIUM_TOPIC_REPLICATION_FACTOR', '1')),
            // Number of partitions for DLQ topic
            'partitions' => env('DEBEZIUM_DLQ_PARTITIONS', env('DEBEZIUM_TOPIC_PARTITIONS', '1')),
            // Enable context headers in DLQ messages (includes error details)
            'context_headers_enable' => env('DEBEZIUM_DLQ_CONTEXT_HEADERS_ENABLE', 'true'),
            // Error tolerance: "none" (fail on any error) or "all" (tolerate all errors, send to DLQ)
            'error_tolerance' => env('DEBEZIUM_ERROR_TOLERANCE', 'all'),
            // Enable error logging
            'error_log_enable' => env('DEBEZIUM_ERROR_LOG_ENABLE', 'true'),
            // Include full message in error logs
            'error_log_include_messages' => env('DEBEZIUM_ERROR_LOG_INCLUDE_MESSAGES', 'true'),
        ],
    ],

    /*
     | Application-Level Dead Letter Queue (DLQ) Configuration
     | For handling failed message processing (handler errors)
     */
    'application_dlq' => [
        // Enable DLQ functionality
        'enabled' => env('KAFKA_APPLICATION_DLQ_ENABLED', true),
        
        // Publish to DLQ topic (in addition to storing in database)
        'publish_to_topic' => env('KAFKA_APPLICATION_DLQ_PUBLISH_TO_TOPIC', true),
        
        // DLQ topic name pattern. Use {topic} placeholder for original topic name
        // Example: '{topic}.dlq' will create 'events.dlq' for 'events' topic
        'topic_name_pattern' => env('KAFKA_APPLICATION_DLQ_TOPIC_PATTERN', '{topic}.dlq'),
        
        // Retry configuration
        'retry' => [
            // Maximum number of retry attempts (including initial attempt)
            'max_attempts' => env('KAFKA_RETRY_MAX_ATTEMPTS', 3),
            
            // Initial delay in milliseconds before first retry
            'initial_delay_ms' => env('KAFKA_RETRY_INITIAL_DELAY_MS', 1000),
            
            // Maximum delay cap in milliseconds
            'max_delay_ms' => env('KAFKA_RETRY_MAX_DELAY_MS', 30000),
            
            // Exponential backoff multiplier
            'multiplier' => env('KAFKA_RETRY_MULTIPLIER', 2.0),
            
            // Add jitter (randomness) to prevent thundering herd
            'jitter' => env('KAFKA_RETRY_JITTER', true),
        ],
    ],

    /*
     | Loyalty Report Batch Processing Configuration
     | Batch interval in seconds. Set to 0 for real-time processing (no batching)
     */
    'loyalty_report_batch_interval_seconds' => env('LOYALTY_REPORT_BATCH_INTERVAL_SECONDS', 60),

    /*
     | Customer Activity Batch Processing Configuration
     | Batch interval in seconds. Set to 0 for real-time processing (no batching)
     */
    'customer_activity_batch_interval_seconds' => env('CUSTOMER_ACTIVITY_BATCH_INTERVAL_SECONDS', 60),

    /*
     | Budtender KPI Snapshot Batch Processing Configuration
     | Batch interval in seconds. Set to 0 for real-time processing (no batching)
     */
    'budtender_kpi_snapshot_batch_interval_seconds' => env('BUDTENDER_KPI_SNAPSHOT_BATCH_INTERVAL_SECONDS', 60),

    /*
     | Budtender Order KPI Batch Processing Configuration
     | Batch interval in seconds. Set to 0 for real-time processing (no batching)
     */
    'budtender_order_kpi_batch_interval_seconds' => env('BUDTENDER_ORDER_KPI_BATCH_INTERVAL_SECONDS', 60),

    /*
     | Transactions Report Batch Processing Configuration
     | Batch interval in seconds. Set to 0 for real-time processing (no batching)
     */
    'transactions_report_batch_interval_seconds' => env('TRANSACTIONS_REPORT_BATCH_INTERVAL_SECONDS', 60),

    /*
     | Products Sold Report Batch Processing Configuration
     | Batch interval in seconds. Set to 0 for real-time processing (no batching)
     */
    'products_sold_report_batch_interval_seconds' => env('PRODUCTS_SOLD_REPORT_BATCH_INTERVAL_SECONDS', 60),

    /*
     | Drawers Report Batch Processing Configuration
     | Batch interval in seconds. Set to 0 for real-time processing (no batching)
     */
    'drawers_report_batch_interval_seconds' => env('DRAWERS_REPORT_BATCH_INTERVAL_SECONDS', 0),

    /*
     | Stock Movement Batch Processing Configuration
     | Batch interval in seconds. Set to 0 for real-time processing (no batching)
     */
    'stock_movement_batch_interval_seconds' => env('STOCK_MOVEMENT_BATCH_INTERVAL_SECONDS', 60),

    /*
     | Confluent Cloud API (optional) – for creating application DLQ topic on register
     | Set CONFLUENT_CLUSTER_ID + cluster API key/secret + REST endpoint to auto-create DLQ topic
     | REST endpoint format: https://pkc-xxxxx.region.provider.confluent.cloud
     | Can be auto-detected from KAFKA_BROKERS if it contains the REST endpoint hostname
     */
    'confluent_cloud' => [
        'cluster_id' => env('CONFLUENT_CLUSTER_ID', env('KAFKA_CLUSTER_ID', null)),
        'api_key' => env('CONFLUENT_API_KEY', env('KAFKA_USERNAME', null)),
        'api_secret' => env('CONFLUENT_API_SECRET', env('KAFKA_PASSWORD', null)),
        'rest_endpoint' => env('CONFLUENT_REST_ENDPOINT', null), // e.g., https://pkc-xxxxx.us-west-2.aws.confluent.cloud
    ],
];

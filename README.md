# Reporting Service

A Laravel-based microservice that processes real-time events from Kafka to generate reports. The service consumes Change Data Capture (CDC) events from MySQL databases via Debezium and aggregates data into reporting tables.

## Overview

The Reporting Service is designed to handle high-volume event streams from Kafka, process them in batches, and generate aggregated reports from various data sources. It integrates with Debezium connectors to capture database changes and transform them into actionable reporting data for any business domain.

## Key Features

- **Kafka Event Processing**: Consumes events from Kafka topics using the Laravel Kafka package
- **Debezium CDC Integration**: Processes Change Data Capture events from MySQL databases
- **Flexible Report Generation**: Supports various types of reports with customizable handlers
- **Configurable Batch Processing**: Supports both real-time and batch processing modes with configurable intervals per report type
- **High Performance**: Optimized for handling large volumes of events with efficient batch operations
- **Extensible Architecture**: Easy to add new report types by implementing custom handlers
- **Automatic Retry Mechanism**: Failed messages are automatically retried with exponential backoff
- **Dead Letter Queue (DLQ)**: Failed messages after max retries are stored in database and published to DLQ topic
- **Manual Offset Commits**: Precise control over when offsets are committed (only after successful processing or DLQ)
- **Resilient Error Handling**: Comprehensive error handling with retry logic, DLQ, and detailed logging

## Technology Stack

- **Framework**: Laravel 11
- **PHP**: 8.4
- **Message Queue**: Apache Kafka (via [`mateusjunges/laravel-kafka`](https://github.com/mateusjunges/laravel-kafka))
- **CDC**: Debezium MySQL Connector
- **Database**: MySQL
- **Cache**: File-based caching (configurable)

## Project Structure

```
app/
├── Console/Commands/          # Artisan commands for Kafka operations
├── Kafka/
│   ├── DataObject/            # Data transfer objects for Kafka messages
│   ├── Handler/               # Event handlers for processing Kafka messages
│   └── Middleware/            # Retry middleware for error handling
├── Models/                    # Eloquent models (including KafkaDlq)
├── Queries/                   # Query builders for complex database queries
└── Services/                  # Services (DeadLetterQueueService)
```

## Installation & Setup

For detailed installation and deployment instructions, please refer to the [Server Installation Guide](SERVER-INSTALLATION-GUIDE.md).

### Quick Start

1. **Clone the repository**
   ```bash
   git clone <repository-url>
   cd reporting-service
   ```

2. **Install dependencies**
   ```bash
   composer install
   ```

3. **Configure environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Configure database and Kafka settings** in `.env`

5. **Run migrations**
   ```bash
   php artisan migrate
   ```

6. **Set up Debezium connector** (see [README-DEBEZIUM.md](README-DEBEZIUM.md))

7. **Start Kafka consumer**
   ```bash
   php artisan kafka:consume
   ```

## Configuration

### Kafka Configuration

Configure Kafka connection settings in `config/kafka.php` and `.env`:

```env
KAFKA_BROKERS=localhost:9092
KAFKA_CONSUMER_GROUP_ID=reporting-service-group
```

### Batch Processing

Batch processing intervals can be configured in `config/kafka.php` for each report type:

- Each report handler can have its own batch interval configuration
- Example: `customer_activity_batch_interval_seconds`, `loyalty_report_batch_interval_seconds`
- Set to `0` for real-time processing (no batching)
- Default: 60 seconds if not specified

### Retry & Error Handling

The service includes automatic retry logic with exponential backoff:

```env
# Retry Configuration
KAFKA_RETRY_MAX_ATTEMPTS=3
KAFKA_RETRY_INITIAL_DELAY_MS=1000
KAFKA_RETRY_MAX_DELAY_MS=30000
KAFKA_RETRY_MULTIPLIER=2.0
KAFKA_RETRY_JITTER=true
```

**Retry Behavior**:
- Failed messages are automatically retried with exponential backoff
- Retry delays: 1s, 2s, 4s... (capped at max delay)
- After max retries, messages are sent to Dead Letter Queue

### Dead Letter Queue (DLQ)

Failed messages are handled through a comprehensive DLQ system:

**Features**:
- **Database Storage**: All failed messages are stored in `kafka_dlq` table
- **Topic Publishing**: Failed messages are also published to DLQ topic (`{topic}.dlq`)
- **Rich Metadata**: DLQ records include error details, retry history, and original message data

**Configuration**:
```env
# Application-Level DLQ
KAFKA_APPLICATION_DLQ_ENABLED=true
KAFKA_APPLICATION_DLQ_PUBLISH_TO_TOPIC=true
KAFKA_APPLICATION_DLQ_TOPIC_PATTERN={topic}.dlq

# Debezium Connector-Level DLQ (for connector errors)
DEBEZIUM_DLQ_TOPIC_NAME=
DEBEZIUM_ERROR_TOLERANCE=all
```

### Manual Offset Commits

The service uses manual offset commits for precise control:

```env
KAFKA_AUTO_COMMIT=false  # Manual commit enabled (recommended)
```

## Commands

- `php artisan kafka:consume-events` - Start consuming Kafka events with retry and DLQ support
- `php artisan kafka:produce` - Produce test messages to Kafka
- `php artisan kafka-connect:register` - Register or update Debezium connector (with `--force` to skip confirmation)


## Documentation

- [Server Installation Guide](SERVER-INSTALLATION-GUIDE.md) - Complete server setup and deployment guide
- [Debezium Setup Guide](README-DEBEZIUM.md) - Debezium connector configuration and setup

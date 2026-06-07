# Debezium MySQL Connector Setup

This guide will help you configure and register a Debezium connector to monitor your MySQL 5.7 database tables and stream changes to Kafka.

## Prerequisites

1. Docker Compose services are running (especially `mysql_backoffice`, `kafka`, `zookeeper`, and `connect`)
2. You know the database name and table names you want to monitor
3. MySQL binlog is enabled (already configured in docker-compose.yml)

## Step 1: Configure the Connector

Edit `debezium-connector-config.json` and update the following:

1. **Database Name**: Replace `YOUR_DATABASE_NAME` with your actual database name
2. **Tables to Monitor**: Update the `table.include.list` with your specific tables
   - Format: `database_name.table1,database_name.table2`
   - Example: `backoffice_db.customer_queue_history,backoffice_db.oc_customer`

## Step 2: Register the Connector

### Option A: Using the provided script

```bash
chmod +x register-debezium-connector.sh
./register-debezium-connector.sh
```

### Option B: Using curl directly

```bash
curl -i -X POST \
    -H "Accept:application/json" \
    -H "Content-Type:application/json" \
    http://localhost:8083/connectors/ \
    -d @debezium-connector-config.json
```

**Note**: Replace `8083` with your actual Kafka Connect port if different (check your `.env` file for `DOCKER_KAFKA_CONNECT_PORT`)

## Step 3: Verify the Connector

### Check connector status:
```bash
curl http://localhost:8083/connectors/mysql-backoffice-connector/status
```

### List all connectors:
```bash
curl http://localhost:8083/connectors
```

### View connector configuration:
```bash
curl http://localhost:8083/connectors/mysql-backoffice-connector/config
```

## Step 4: Monitor Kafka Topics

Once the connector is running, Debezium will create Kafka topics for each table:

- Topic naming: `{database.server.name}.{database.name}.{table.name}`
- Example: `backoffice.backoffice_db.customer_queue_history`

### View topics using Kafka UI

Access Kafka UI at `http://localhost:8080` (or your configured port) to:
- See all topics
- View messages in real-time
- Monitor consumer groups

### View topics using command line

```bash
# List topics
docker exec -it <kafka-container-name> kafka-topics --bootstrap-server localhost:9092 --list

# Consume messages from a topic
docker exec -it <kafka-container-name> kafka-console-consumer \
    --bootstrap-server localhost:9092 \
    --topic backoffice.backoffice_db.customer_queue_history \
    --from-beginning
```

## Step 5: Test the Connector

1. Make a change to one of the monitored tables in your MySQL database
2. Check the corresponding Kafka topic to see the change event
3. The event will be in JSON format with the change details

## Troubleshooting

### Connector fails to start

1. Check connector status:
   ```bash
   curl http://localhost:8083/connectors/mysql-backoffice-connector/status
   ```

2. Check connector logs:
   ```bash
   docker logs <connect-container-name>
   ```

3. Verify MySQL connection:
   - Ensure MySQL is accessible from the connect container
   - Check database credentials
   - Verify binlog is enabled

### No events appearing

1. Verify tables exist in the specified database
2. Check that binlog is enabled: `SHOW VARIABLES LIKE 'log_bin';`
3. Ensure you're making actual data changes (INSERT, UPDATE, DELETE)
4. Check Kafka topic exists: `docker exec -it <kafka-container> kafka-topics --list`

### Delete and recreate connector

```bash
# Delete connector
curl -X DELETE http://localhost:8083/connectors/mysql-backoffice-connector

# Re-register with updated config
./register-debezium-connector.sh
```

## Configuration Options

Key configuration options in `debezium-connector-config.json`:

- `database.server.name`: Prefix for Kafka topic names
- `table.include.list`: Comma-separated list of tables to monitor (format: `db.table`)
- `database.include.list`: Database(s) to monitor
- `include.schema.changes`: Whether to publish schema change events
- `transforms.unwrap`: Extracts the actual record from Debezium's change event envelope

For more options, see: https://debezium.io/documentation/reference/connectors/mysql.html


#!/bin/bash

# Script to register the Debezium MySQL connector
# Make sure your docker-compose services are running before executing this

# Default values
CONNECTOR_CONFIG_FILE="${1:-debezium-connector-config.json}"
KAFKA_CONNECT_URL="${KAFKA_CONNECT_URL:-http://localhost:8083}"
KAFKA_CONNECT_API_KEY="${KAFKA_CONNECT_API_KEY:-}"
KAFKA_CONNECT_API_SECRET="${KAFKA_CONNECT_API_SECRET:-}"

echo "Registering Debezium connector from: $CONNECTOR_CONFIG_FILE"
echo "Kafka Connect URL: $KAFKA_CONNECT_URL"
if [ -n "$KAFKA_CONNECT_API_KEY" ]; then
    echo "Using API key authentication"
fi
echo ""

# Check if connector config file exists
if [ ! -f "$CONNECTOR_CONFIG_FILE" ]; then
    echo "Error: Connector config file not found: $CONNECTOR_CONFIG_FILE"
    exit 1
fi

# Build curl command with optional authentication
CURL_CMD="curl -i -X POST"
CURL_CMD="$CURL_CMD -H \"Accept:application/json\""
CURL_CMD="$CURL_CMD -H \"Content-Type:application/json\""

# Add Basic Auth header if API key and secret are provided (for Confluent Cloud)
if [ -n "$KAFKA_CONNECT_API_KEY" ] && [ -n "$KAFKA_CONNECT_API_SECRET" ]; then
    AUTH_HEADER=$(echo -n "$KAFKA_CONNECT_API_KEY:$KAFKA_CONNECT_API_SECRET" | base64)
    CURL_CMD="$CURL_CMD -H \"Authorization: Basic $AUTH_HEADER\""
fi

CURL_CMD="$CURL_CMD \"$KAFKA_CONNECT_URL/connectors/\""
CURL_CMD="$CURL_CMD -d @\"$CONNECTOR_CONFIG_FILE\""

# Register the connector
echo "Registering connector..."
RESPONSE=$(eval $CURL_CMD)

echo ""
echo "Response:"
echo "$RESPONSE"

# Check connector status
CONNECTOR_NAME=$(grep -o '"name"[[:space:]]*:[[:space:]]*"[^"]*"' "$CONNECTOR_CONFIG_FILE" | cut -d'"' -f4)
if [ -n "$CONNECTOR_NAME" ]; then
    echo ""
    echo "Checking connector status..."
    sleep 2
    
    # Build status check curl command with optional authentication
    STATUS_CMD="curl -s"
    if [ -n "$KAFKA_CONNECT_API_KEY" ] && [ -n "$KAFKA_CONNECT_API_SECRET" ]; then
        AUTH_HEADER=$(echo -n "$KAFKA_CONNECT_API_KEY:$KAFKA_CONNECT_API_SECRET" | base64)
        STATUS_CMD="$STATUS_CMD -H \"Authorization: Basic $AUTH_HEADER\""
    fi
    STATUS_CMD="$STATUS_CMD \"$KAFKA_CONNECT_URL/connectors/$CONNECTOR_NAME/status\""
    
    eval $STATUS_CMD | python3 -m json.tool 2>/dev/null || eval $STATUS_CMD
fi


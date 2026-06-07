<?php

namespace App\Libraries;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;

class KafkaConnectClient
{
    protected Client $client;
    protected string $baseUrl;
    protected array $defaultHeaders;

    /**
     * Create a new KafkaConnectClient instance
     * 
     * @param string|null $baseUrl Kafka Connect REST API base URL
     * @param array $options Additional Guzzle client options
     */
    public function __construct(?string $baseUrl = null, array $options = [])
    {
        $this->baseUrl = $baseUrl ?? config('kafka.connect_url', 'http://localhost:8083');
        
        // Ensure base_uri ends with / for proper path resolution in Guzzle
        $this->baseUrl = rtrim($this->baseUrl, '/') . '/';
        
        // Get authentication credentials from config
        $connectAuth = config('kafka.connect_auth', []);
        $apiKey = trim($connectAuth['api_key'] ?? '');
        $apiSecret = trim($connectAuth['api_secret'] ?? '');
        
        $defaultHeaders = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
        
        // Add Basic Auth header if credentials are provided (for Confluent Cloud)
        if (!empty($apiKey) && !empty($apiSecret)) {
            $defaultHeaders['Authorization'] = 'Basic ' . base64_encode($apiKey . ':' . $apiSecret);
        }
        
        $defaultOptions = [
            'base_uri' => $this->baseUrl,
            'timeout' => 30.0,
            'headers' => $defaultHeaders,
        ];

        $this->client = new Client(array_merge($defaultOptions, $options));
        $this->defaultHeaders = $defaultHeaders;
    }

    /**
     * Check if a connector exists
     * 
     * GET /connectors/{name}
     * 
     * @param string $connectorName The name of the connector to check
     * 
     * @return bool True if connector exists, false otherwise
     */
    public function connectorExists(string $connectorName): bool
    {
        try {
            $response = $this->client->get("connectors/{$connectorName}");
            return $response->getStatusCode() === 200;
        } catch (RequestException $e) {
            if ($e->getResponse()?->getStatusCode() === 404) {
                return false;
            }
            // Re-throw other errors
            throw new \RuntimeException(
                "Failed to check connector existence: {$e->getMessage()}",
                0,
                $e
            );
        } catch (GuzzleException $e) {
            throw new \RuntimeException(
                "Failed to check connector existence: {$e->getMessage()}",
                0,
                $e
            );
        }
    }

    /**
     * Update an existing connector's configuration
     * 
     * PUT /connectors/{name}/config
     * 
     * @param string $connectorName The name of the connector to update
     * @param array $config Connector configuration (just the config array, not including 'name')
     * 
     * @return array Response data containing connector information
     * 
     * @throws \InvalidArgumentException If configuration is invalid
     * @throws \RuntimeException If the request fails
     */
    public function updateConnectorConfig(string $connectorName, array $config): array
    {
        if (empty(trim($connectorName))) {
            throw new \InvalidArgumentException('Connector name cannot be empty');
        }

        try {
            $response = $this->client->put("connectors/{$connectorName}/config", [
                'json' => $config,
            ]);

            $statusCode = $response->getStatusCode();
            $responseBody = json_decode($response->getBody()->getContents(), true);

            if ($statusCode >= 200 && $statusCode < 300) {
                Log::info('Kafka Connect connector updated successfully', [
                    'connector_name' => $connectorName,
                    'status_code' => $statusCode,
                ]);

                return $responseBody;
            }

            throw new \RuntimeException(
                "Failed to update connector. Status: {$statusCode}, Response: " . json_encode($responseBody)
            );

        } catch (RequestException $e) {
            $statusCode = $e->getResponse()?->getStatusCode() ?? 0;
            $errorBody = $e->getResponse()?->getBody()?->getContents() ?? $e->getMessage();

            Log::error('Failed to update Kafka Connect connector', [
                'connector_name' => $connectorName,
                'status_code' => $statusCode,
                'error' => $errorBody,
            ]);

            $errorData = json_decode($errorBody, true);
            $errorMessage = $errorData['message'] ?? $errorData['error_code'] ?? $e->getMessage();

            throw new \RuntimeException(
                "Failed to update connector '{$connectorName}': {$errorMessage}",
                $statusCode ?: 0,
                $e
            );
        } catch (GuzzleException $e) {
            Log::error('Guzzle exception while updating Kafka Connect connector', [
                'connector_name' => $connectorName,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                "Failed to update connector '{$connectorName}': {$e->getMessage()}",
                0,
                $e
            );
        }
    }

    /**
     * Register or update a connector configuration
     * 
     * This method will create a new connector if it doesn't exist, or update it if it does.
     * 
     * @param array $config Connector configuration
     *                      Must include 'name' and 'config' keys
     *                      Example:
     *                      [
     *                          'name' => 'my-connector',
     *                          'config' => [
     *                              'connector.class' => 'io.debezium.connector.mysql.MySqlConnector',
     *                              'tasks.max' => '1',
     *                              // ... other config options
     *                          ]
     *                      ]
     * 
     * @return array Response data containing connector information
     * 
     * @throws \InvalidArgumentException If configuration is invalid
     * @throws \RuntimeException If the request fails
     */
    public function createOrUpdateConnector(array $config): array
    {
        // Validate required fields
        if (!isset($config['name'])) {
            throw new \InvalidArgumentException('Connector configuration must include a "name" field');
        }

        if (!isset($config['config']) || !is_array($config['config'])) {
            throw new \InvalidArgumentException('Connector configuration must include a "config" field with connector settings');
        }

        $connectorName = $config['name'];
        $connectorConfig = $config['config'];

        // Check if connector exists
        if ($this->connectorExists($connectorName)) {
            // Update existing connector
            Log::info('Connector exists, updating configuration', ['connector_name' => $connectorName]);
            return $this->updateConnectorConfig($connectorName, $connectorConfig);
        } else {
            // Create new connector
            Log::info('Connector does not exist, creating new connector', ['connector_name' => $connectorName]);
            return $this->createConnector($config);
        }
    }

    /**
     * Create a new connector configuration
     * 
     * POST /connectors/
     * 
     * Creates a new connector. Will fail if connector already exists.
     * 
     * @param array $config Connector configuration
     *                      Must include 'name' and 'config' keys
     *                      Example:
     *                      [
     *                          'name' => 'my-connector',
     *                          'config' => [
     *                              'connector.class' => 'io.debezium.connector.mysql.MySqlConnector',
     *                              'tasks.max' => '1',
     *                              // ... other config options
     *                          ]
     *                      ]
     * 
     * @return array Response data containing connector information
     * 
     * @throws \InvalidArgumentException If configuration is invalid
     * @throws \RuntimeException If the request fails
     */
    public function createConnector(array $config): array
    {
        // Validate required fields
        if (!isset($config['name'])) {
            throw new \InvalidArgumentException('Connector configuration must include a "name" field');
        }

        if (!isset($config['config']) || !is_array($config['config'])) {
            throw new \InvalidArgumentException('Connector configuration must include a "config" field with connector settings');
        }

        try {
            // Use relative path (no leading slash) so Guzzle appends it to base_uri
            $response = $this->client->post('connectors', [
                'json' => $config,
            ]);

            $statusCode = $response->getStatusCode();
            $responseBody = json_decode($response->getBody()->getContents(), true);

            if ($statusCode >= 200 && $statusCode < 300) {
                Log::info('Kafka Connect connector created successfully', [
                    'connector_name' => $config['name'],
                    'status_code' => $statusCode,
                ]);

                return $responseBody;
            }

            throw new \RuntimeException(
                "Failed to create connector. Status: {$statusCode}, Response: " . json_encode($responseBody)
            );

        } catch (RequestException $e) {
            $statusCode = $e->getResponse()?->getStatusCode() ?? 0;
            $errorBody = $e->getResponse()?->getBody()?->getContents() ?? $e->getMessage();

            Log::error('Failed to create Kafka Connect connector', [
                'connector_name' => $config['name'] ?? 'unknown',
                'status_code' => $statusCode,
                'error' => $errorBody,
            ]);

            // Try to parse error response
            $errorData = json_decode($errorBody, true);
            $errorMessage = $errorData['message'] ?? $errorData['error_code'] ?? $e->getMessage();

            throw new \RuntimeException(
                "Failed to create connector '{$config['name']}': {$errorMessage}",
                $statusCode ?: 0,
                $e
            );
        } catch (GuzzleException $e) {
            Log::error('Guzzle exception while creating Kafka Connect connector', [
                'connector_name' => $config['name'] ?? 'unknown',
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                "Failed to create connector '{$config['name']}': {$e->getMessage()}",
                0,
                $e
            );
        }
    }

    /**
     * Register a connector from a JSON configuration file
     * 
     * @param string $configFilePath Path to the JSON configuration file
     * 
     * @return array Response data containing connector information
     * 
     * @throws \InvalidArgumentException If file doesn't exist or is invalid
     * @throws \RuntimeException If the request fails
     */
    public function createConnectorFromFile(string $configFilePath): array
    {
        if (!file_exists($configFilePath)) {
            throw new \InvalidArgumentException("Configuration file not found: {$configFilePath}");
        }

        $configContent = file_get_contents($configFilePath);
        $config = json_decode($configContent, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException(
                "Invalid JSON in configuration file: " . json_last_error_msg()
            );
        }

        return $this->createConnector($config);
    }

    /**
     * Delete a connector
     * 
     * DELETE /connectors/{name}
     * 
     * Deletes a connector and stops all of its tasks.
     * 
     * @param string $connectorName The name of the connector to delete
     * 
     * @return void
     * 
     * @throws \InvalidArgumentException If connector name is empty
     * @throws \RuntimeException If the request fails
     */
    public function deleteConnector(string $connectorName): void
    {
        if (empty(trim($connectorName))) {
            throw new \InvalidArgumentException('Connector name cannot be empty');
        }

        try {
            // Use relative path (no leading slash) so Guzzle appends it to base_uri
            $response = $this->client->delete("connectors/{$connectorName}");

            $statusCode = $response->getStatusCode();

            if ($statusCode >= 200 && $statusCode < 300) {
                Log::info('Kafka Connect connector deleted successfully', [
                    'connector_name' => $connectorName,
                    'status_code' => $statusCode,
                ]);

                return;
            }

            throw new \RuntimeException(
                "Failed to delete connector. Status: {$statusCode}"
            );

        } catch (RequestException $e) {
            $statusCode = $e->getResponse()?->getStatusCode() ?? 0;
            $errorBody = $e->getResponse()?->getBody()?->getContents() ?? $e->getMessage();

            Log::error('Failed to delete Kafka Connect connector', [
                'connector_name' => $connectorName,
                'status_code' => $statusCode,
                'error' => $errorBody,
            ]);

            // Try to parse error response
            $errorData = json_decode($errorBody, true);
            $errorMessage = $errorData['message'] ?? $errorData['error_code'] ?? $e->getMessage();

            // Handle 404 as a specific case (connector not found)
            if ($statusCode === 404) {
                throw new \RuntimeException(
                    "Connector '{$connectorName}' not found",
                    404,
                    $e
                );
            }

            throw new \RuntimeException(
                "Failed to delete connector '{$connectorName}': {$errorMessage}",
                $statusCode ?: 0,
                $e
            );
        } catch (GuzzleException $e) {
            Log::error('Guzzle exception while deleting Kafka Connect connector', [
                'connector_name' => $connectorName,
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                "Failed to delete connector '{$connectorName}': {$e->getMessage()}",
                0,
                $e
            );
        }
    }

    /**
     * Get the base URL for the Kafka Connect REST API
     * 
     * @return string
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Get the underlying Guzzle HTTP client
     * 
     * @return Client
     */
    public function getClient(): Client
    {
        return $this->client;
    }
}


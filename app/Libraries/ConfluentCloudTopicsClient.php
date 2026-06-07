<?php

namespace App\Libraries;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;

class ConfluentCloudTopicsClient
{
    protected Client $client;
    protected string $baseUrl;
    protected string $clusterId;

    public function __construct(?string $clusterId = null, ?string $apiKey = null, ?string $apiSecret = null, ?string $restEndpoint = null)
    {
        $config = config('kafka.confluent_cloud', []);
        $this->clusterId = $clusterId ?? $config['cluster_id'] ?? '';
        $apiKey = $apiKey ?? $config['api_key'] ?? '';
        $apiSecret = $apiSecret ?? $config['api_secret'] ?? '';
        
        // Kafka REST endpoint (e.g., https://pkc-xxxxx.region.provider.confluent.cloud)
        // If not provided, try to derive from KAFKA_BROKERS or use default
        if (empty($restEndpoint)) {
            $restEndpoint = $config['rest_endpoint'] ?? null;
            if (empty($restEndpoint)) {
                // Try to extract from KAFKA_BROKERS (e.g., pkc-xxxxx.region.provider.confluent.cloud:9092)
                $brokers = config('kafka.brokers', '');
                if (preg_match('/(pkc-[^.]+\.\S+)/', $brokers, $matches)) {
                    $restEndpoint = 'https://' . $matches[1];
                } else {
                    throw new \RuntimeException('Kafka REST endpoint not configured. Set CONFLUENT_REST_ENDPOINT or ensure KAFKA_BROKERS contains the REST endpoint hostname (pkc-xxxxx.region.provider.confluent.cloud).');
                }
            }
        }
        $this->baseUrl = rtrim($restEndpoint, '/') . '/';

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
        if (!empty($apiKey) && !empty($apiSecret)) {
            $headers['Authorization'] = 'Basic ' . base64_encode($apiKey . ':' . $apiSecret);
        }

        $this->client = new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => 30.0,
            'headers' => $headers,
        ]);
    }

    /**
     * Create a topic if it does not exist. Idempotent (409 = already exists is treated as success).
     *
     * @param string $topicName
     * @param int $partitionsCount
     * @return bool true if created or already exists
     * @throws \RuntimeException on other API errors
     */
    public function createTopicIfNotExists(string $topicName, int $partitionsCount = 1): bool
    {
        if (empty($this->clusterId)) {
            throw new \RuntimeException('Confluent Cloud cluster ID is not configured (CONFLUENT_CLUSTER_ID or KAFKA_CLUSTER_ID).');
        }

        $url = "kafka/v3/clusters/{$this->clusterId}/topics";
        // Flat JSON body format (not JSON:API format)
        $body = [
            'topic_name' => $topicName,
            'partitions_count' => $partitionsCount,
            // replication_factor is managed by Confluent Cloud, but include it for compatibility
            'replication_factor' => 3, // Confluent Cloud default
        ];

        try {
            $fullUrl = $this->baseUrl . $url;
            Log::debug('Confluent Cloud API request', [
                'method' => 'POST',
                'url' => $fullUrl,
                'cluster_id' => $this->clusterId,
                'topic' => $topicName,
                'body' => $body,
            ]);

            $response = $this->client->post($url, [
                'json' => $body, // Guzzle will set Content-Type: application/json automatically
            ]);
            
            $statusCode = $response->getStatusCode();
            if ($statusCode >= 200 && $statusCode < 300) {
                Log::info('Confluent Cloud topic created', ['topic' => $topicName, 'status' => $statusCode]);
                return true;
            }
            throw new \RuntimeException("Unexpected status: {$statusCode}");
        } catch (RequestException $e) {
            $status = $e->getResponse()?->getStatusCode();
            $bodyContent = $e->getResponse()?->getBody()?->getContents() ?? '';
            if ($status === 409 || (str_contains($bodyContent, 'already exists') || str_contains($bodyContent, 'TOPIC_ALREADY_EXISTS'))) {
                Log::info('Confluent Cloud topic already exists', ['topic' => $topicName]);
                return true;
            }
            Log::error('Confluent Cloud topic create failed', ['topic' => $topicName, 'status' => $status, 'body' => $bodyContent]);
            throw new \RuntimeException("Failed to create topic '{$topicName}': {$bodyContent}", $status ?? 0, $e);
        } catch (GuzzleException $e) {
            Log::error('Confluent Cloud topic create error', ['topic' => $topicName, 'error' => $e->getMessage()]);
            throw new \RuntimeException("Failed to create topic '{$topicName}': {$e->getMessage()}", 0, $e);
        }
    }
}

<?php

namespace App\Kafka\Handler;

use App\Kafka\DataObject\CustomerQueueHistoryDataObject;
use App\Kafka\DataObject\GenericMessage;
use App\Models\CustomerActivity;
use App\Queries\CustomerActivityQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CustomerActivityHandler
{
    /**
     * Cache key for storing batched IDs
     */
    private const CACHE_KEY = 'customer_activity_batch_ids';

    /**
     * Cache key for tracking batch start time
     */
    private const CACHE_TIMESTAMP_KEY = 'customer_activity_batch_timestamp';

    /**
     * Batch processing interval in seconds (configurable via config)
     */
    private const BATCH_INTERVAL_SECONDS_DEFAULT = 60; // 1 minute default

    /**
     * Maximum batch size before forcing processing
     */
    private const MAX_BATCH_SIZE = 100;

    /**
     * Get the batch interval in seconds from config
     */
    private function getBatchIntervalSeconds(): int
    {
        return (int) config('kafka.customer_activity_batch_interval_seconds', self::BATCH_INTERVAL_SECONDS_DEFAULT);
    }

    /**
     * Get cache instance for batch operations
     */
    private function getBatchCache()
    {
        // Use file cache instead of Redis for now
        return Cache::store('file');
    }

    /**
     * Ensure database connection is active, reconnect if needed
     */
    private function ensureConnection(): void
    {
        try {
            $connection = DB::connection('backoffice_db');
            // Try to ping the connection
            $connection->getPdo();
        } catch (\Exception $e) {
            // Connection is stale or failed, reconnect
            Log::warning('CustomerActivityHandler: Connection lost, reconnecting', [
                'error' => $e->getMessage(),
            ]);
            DB::purge('backoffice_db');
            // Reconnect by getting a fresh connection
            DB::connection('backoffice_db')->getPdo();
        }
    }

    public function handle(GenericMessage $message): void
    {
        try {
            $dataObject = new CustomerQueueHistoryDataObject($message);
            $customerQueueHistoryId = $dataObject->getCustomerQueueHistoryId();
            $operation = $dataObject->getOperation();

            if ($operation !== 'c') {
                Log::debug('CustomerActivityHandler: Skipping non-insert operation', [
                    'operation' => $operation,
                    'id' => $customerQueueHistoryId,
                    'offset' => $message->getOffset(),
                ]);
                return;
            }

            if (!$customerQueueHistoryId) {
                Log::warning('CustomerActivityHandler: Missing id', [
                    'data_keys' => array_keys($dataObject->getData()),
                    'operation' => $operation,
                ]);
                return;
            }

            Log::debug('CustomerActivityHandler: Received message', [
                'id' => $customerQueueHistoryId,
                'operation' => $operation,
                'offset' => $message->getOffset(),
            ]);

            $batchInterval = $this->getBatchIntervalSeconds();

            // If interval is 0, process immediately (real-time, no batching)
            if ($batchInterval === 0) {
                Log::debug('CustomerActivityHandler: Real-time mode - processing immediately', [
                    'id' => $customerQueueHistoryId,
                ]);
                $this->processBatchForIds([$customerQueueHistoryId]);
                return;
            }

            // Batch mode: Add ID to batch collection
            $this->addToBatch($customerQueueHistoryId);

            // Check if we should process the batch
            if ($this->shouldProcessBatch()) {
                $this->processBatch();
            }
        } catch (\Exception $e) {
            Log::error('CustomerActivityHandler: Error processing message', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * Add an ID to the batch collection.
     */
    private function addToBatch(int $id): void
    {
        $cache = $this->getBatchCache();
        $ids = $cache->get(self::CACHE_KEY, []);
        $ids[] = $id;
        $ids = array_unique($ids);

        $batchInterval = $this->getBatchIntervalSeconds();

        if (!$cache->has(self::CACHE_TIMESTAMP_KEY)) {
            // Set cache to expire after batch interval + buffer
            $cache->put(self::CACHE_TIMESTAMP_KEY, now()->timestamp, now()->addSeconds($batchInterval + 60));
        }

        // Set cache to expire after batch interval + buffer to prevent data loss
        $cache->put(
            self::CACHE_KEY,
            $ids,
            now()->addSeconds($batchInterval + 60)
        );

        Log::debug('CustomerActivityHandler: Added to batch', [
            'id' => $id,
            'batch_size' => count($ids),
            'all_ids' => $ids,
        ]);
    }

    /**
     * Check if we should process the batch.
     */
    private function shouldProcessBatch(): bool
    {
        $cache = $this->getBatchCache();
        $ids = $cache->get(self::CACHE_KEY, []);
        $batchTimestamp = $cache->get(self::CACHE_TIMESTAMP_KEY);

        if (empty($ids)) {
            return false;
        }

        if (count($ids) >= self::MAX_BATCH_SIZE) {
            Log::info('CustomerActivityHandler: Batch size limit reached', [
                'batch_size' => count($ids),
                'max_size' => self::MAX_BATCH_SIZE,
            ]);
            return true;
        }

        // Check if batch interval has elapsed
        if ($batchTimestamp) {
            $batchInterval = $this->getBatchIntervalSeconds();
            $elapsedSeconds = now()->timestamp - $batchTimestamp;
            if ($elapsedSeconds >= $batchInterval) {
                Log::info('CustomerActivityHandler: Batch interval elapsed', [
                    'batch_size' => count($ids),
                    'elapsed_seconds' => $elapsedSeconds,
                    'interval_seconds' => $batchInterval,
                ]);
                return true;
            }
        }

        return false;
    }

    /**
     * Process the batched IDs.
     */
    private function processBatch(): void
    {
        $cache = $this->getBatchCache();
        $ids = $cache->get(self::CACHE_KEY, []);

        if (empty($ids)) {
            return;
        }

        $ids = array_unique(array_filter(array_map('intval', $ids)));

        if (empty($ids)) {
            $cache->forget(self::CACHE_KEY);
            $cache->forget(self::CACHE_TIMESTAMP_KEY);
            return;
        }

        // Process the batch
        $this->processBatchForIds($ids);

        // Clear cache after processing
        $cache->forget(self::CACHE_KEY);
        $cache->forget(self::CACHE_TIMESTAMP_KEY);
    }

    /**
     * Process batch for given IDs (used by both batch and real-time modes)
     */
    private function processBatchForIds(array $ids): void
    {
        Log::info('CustomerActivityHandler: Processing batch', [
            'batch_size' => count($ids),
            'ids' => $ids,
        ]);

        try {
            $sqlQuery = (new CustomerActivityQueryBuilder())
                ->setFilterIds($ids)
                ->build();

            // Reconnect if connection is stale
            $this->ensureConnection();

            $results = DB::connection('backoffice_db')->select($sqlQuery);

            $data = collect($results)
                ->map(fn ($row) => (array) $row);

            $stats = $data
                ->chunk(500)
                ->map(fn (Collection $chunk) => $this->insertChunk($chunk))
                ->reduce(function ($carry, $chunkStats) {
                    return [
                        'inserted' => $carry['inserted'] + $chunkStats['inserted'],
                        'skipped' => $carry['skipped'] + $chunkStats['skipped'],
                    ];
                }, ['inserted' => 0, 'skipped' => 0]);

            Log::info('CustomerActivityHandler: Batch processed successfully', [
                'batch_size' => count($ids),
                'total_records' => $data->count(),
                'inserted' => $stats['inserted'],
                'skipped_duplicates' => $stats['skipped'],
            ]);
        } catch (\Exception $e) {
            Log::error('CustomerActivityHandler: Error processing batch', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'batch_size' => count($ids),
            ]);
            throw $e;
        }
    }

    private function insertChunk(Collection $chunk): array
    {
        if ($chunk->isEmpty()) {
            return ['inserted' => 0, 'skipped' => 0];
        }

        $ids = $chunk->pluck('id')->filter();
        
        if ($ids->isEmpty()) {
            return ['inserted' => 0, 'skipped' => $chunk->count()];
        }

        $existingIds = collect(
            CustomerActivity::whereIn('id', $ids)->pluck('id')
        )->flip()->toArray();

        $uniqueChunk = $chunk->reject(function ($record) use ($existingIds) {
            return isset($existingIds[$record['id'] ?? null]);
        });

        $now = now()->toDateTimeString();
        $uniqueChunk = $uniqueChunk->map(function ($record) use ($now) {
            $record['created_at'] = $now;
            $record['updated_at'] = $now;
            return $record;
        });

        if ($uniqueChunk->isNotEmpty()) {
            try {
                // Use insertOrIgnore to handle race conditions gracefully
                // This prevents duplicate key errors when multiple processes insert simultaneously
                $inserted = DB::table('customer_activity')->insertOrIgnore($uniqueChunk->toArray());
            } catch (\BadMethodCallException $e) {
                // Fallback: If insertOrIgnore is not available (older Laravel), use INSERT IGNORE via raw SQL
                Log::debug('CustomerActivityHandler: insertOrIgnore not available, using raw SQL INSERT IGNORE');
                $records = $uniqueChunk->toArray();
                if (!empty($records)) {
                    $columns = array_keys($records[0]);
                    $placeholders = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
                    $values = [];
                    $bindings = [];
                    
                    foreach ($records as $record) {
                        $values[] = $placeholders;
                        foreach ($columns as $column) {
                            $bindings[] = $record[$column] ?? null;
                        }
                    }
                    
                    $sql = 'INSERT IGNORE INTO customer_activity (' . implode(',', $columns) . ') VALUES ' . implode(',', $values);
                    DB::statement($sql, $bindings);
                    $inserted = count($records); // Approximate count
                } else {
                    $inserted = 0;
                }
            } catch (\Illuminate\Database\QueryException $e) {
                // Catch any other database errors and handle duplicate keys gracefully
                if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'Duplicate entry')) {
                    Log::warning('CustomerActivityHandler: Duplicate key error caught, attempting individual inserts', [
                        'error' => $e->getMessage(),
                        'chunk_size' => $uniqueChunk->count(),
                    ]);
                    // Try inserting one by one to identify which ones are duplicates
                    $inserted = 0;
                    foreach ($uniqueChunk as $record) {
                        try {
                            CustomerActivity::insert([$record]);
                            $inserted++;
                        } catch (\Illuminate\Database\QueryException $insertException) {
                            if ($insertException->getCode() == 23000 || str_contains($insertException->getMessage(), 'Duplicate entry')) {
                                // Skip this duplicate record
                                continue;
                            }
                            throw $insertException; // Re-throw if it's a different error
                        }
                    }
                } else {
                    throw $e; // Re-throw if it's not a duplicate key error
                }
            }
        } else {
            $inserted = 0;
        }

        return [
            'inserted' => $inserted,
            'skipped' => $chunk->count() - $inserted,
        ];
    }
}
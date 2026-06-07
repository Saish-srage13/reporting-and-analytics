<?php

namespace App\Kafka\Handler;

use App\Kafka\DataObject\GenericMessage;
use App\Kafka\DataObject\LoyaltyReportDataObject;
use App\Models\LoyaltyReport;
use App\Queries\LoyaltyReportQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LoyaltyReportHandler
{
    /**
     * Cache key for storing batched customer IDs
     */
    private const CACHE_KEY = 'loyalty_report_batch_customer_ids';

    /**
     * Cache key for tracking batch start time
     */
    private const CACHE_TIMESTAMP_KEY = 'loyalty_report_batch_timestamp';

    /**
     * Batch processing interval in seconds (configurable via env)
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
        return (int) config('kafka.loyalty_report_batch_interval_seconds', self::BATCH_INTERVAL_SECONDS_DEFAULT);
    }

    /**
     * Get cache instance for batch operations
     *
     * @return \Illuminate\Contracts\Cache\Repository
     */
    private function getBatchCache()
    {
        // Use file cache instead of Redis for now
        return Cache::store('file');
    }

    public function handle(GenericMessage $message): void
    {
        try {
            $dataObject = new LoyaltyReportDataObject($message);
            $customerId = $dataObject->getCustomerId();
            $walletLogId = $dataObject->getWalletLogId();
            $operation = $dataObject->getOperation();

            // Only process INSERT operations (c=create)
            // Updates and deletes are ignored for this handler
            if ($operation !== 'c') {
                Log::debug('LoyaltyReportHandler: Skipping non-insert operation', [
                    'operation' => $operation,
                    'customer_id' => $customerId,
                    'offset' => $message->getOffset(),
                ]);
                return;
            }

            if (!$customerId) {
                Log::warning('LoyaltyReportHandler: Missing customer_id', [
                    'data_keys' => array_keys($dataObject->getData()),
                    'operation' => $operation,
                ]);
                return;
            }

            Log::debug('LoyaltyReportHandler: Received message', [
                'customer_id' => $customerId,
                'wallet_log_id' => $walletLogId,
                'operation' => $operation,
                'offset' => $message->getOffset(),
            ]);

            $batchInterval = $this->getBatchIntervalSeconds();

            // If interval is 0, process immediately (real-time, no batching)
            if ($batchInterval === 0) {
                Log::debug('LoyaltyReportHandler: Real-time mode - processing immediately', [
                    'customer_id' => $customerId,
                    'wallet_log_id' => $walletLogId,
                ]);
                $this->processForCustomerAndWalletLog($customerId, $walletLogId);
                return;
            }

            // Batch mode: Add customer_id to batch collection (wallet_log_id not used in batch)
            $this->addToBatch($customerId);

            // Check if we should process the batch
            $shouldProcess = $this->shouldProcessBatch();
            Log::debug('LoyaltyReportHandler: Batch check', [
                'should_process' => $shouldProcess,
                'current_batch_size' => count($this->getBatchCache()->get(self::CACHE_KEY, [])),
                'batch_interval_seconds' => $batchInterval,
            ]);
            
            if ($shouldProcess) {
                $this->processBatch();
            }
        } catch (\Exception $e) {
            Log::error('LoyaltyReportHandler: Error processing message', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * Add a customer ID to the batch collection.
     */
    private function addToBatch(int $customerId): void
    {
        $cache = $this->getBatchCache();
        $customerIds = $cache->get(self::CACHE_KEY, []);
        $customerIds[] = $customerId;
        $customerIds = array_unique($customerIds);

        $batchInterval = $this->getBatchIntervalSeconds();
        
        if (!$cache->has(self::CACHE_TIMESTAMP_KEY)) {
            // Set cache to expire after batch interval + buffer
            $cache->put(self::CACHE_TIMESTAMP_KEY, now()->timestamp, now()->addSeconds($batchInterval + 60));
        }

        // Set cache to expire after batch interval + buffer to prevent data loss
        $cache->put(
            self::CACHE_KEY,
            $customerIds,
            now()->addSeconds($batchInterval + 60)
        );

        Log::debug('LoyaltyReportHandler: Added to batch', [
            'customer_id' => $customerId,
            'batch_size' => count($customerIds),
            'all_customer_ids' => $customerIds,
        ]);
    }

    /**
     * Check if we should process the batch.
     */
    private function shouldProcessBatch(): bool
    {
        $cache = $this->getBatchCache();
        $customerIds = $cache->get(self::CACHE_KEY, []);
        $batchTimestamp = $cache->get(self::CACHE_TIMESTAMP_KEY);

        if (empty($customerIds)) {
            return false;
        }

        if (count($customerIds) >= self::MAX_BATCH_SIZE) {
            Log::info('LoyaltyReportHandler: Batch size limit reached', [
                'batch_size' => count($customerIds),
                'max_size' => self::MAX_BATCH_SIZE,
            ]);
            return true;
        }

        // Check if batch interval has elapsed
        if ($batchTimestamp) {
            $batchInterval = $this->getBatchIntervalSeconds();
            $elapsedSeconds = now()->timestamp - $batchTimestamp;
            if ($elapsedSeconds >= $batchInterval) {
                Log::info('LoyaltyReportHandler: Batch interval elapsed', [
                    'batch_size' => count($customerIds),
                    'elapsed_seconds' => $elapsedSeconds,
                    'interval_seconds' => $batchInterval,
                ]);
                return true;
            }
        }

        return false;
    }

    /**
     * Process the batched customer IDs.
     * Can be called externally (e.g., from scheduled command)
     */
    public function processBatch(): void
    {
        $cache = $this->getBatchCache();
        $customerIds = $cache->get(self::CACHE_KEY, []);

        if (empty($customerIds)) {
            return;
        }

        $customerIds = array_unique(array_filter(array_map('intval', $customerIds)));

        if (empty($customerIds)) {
            $cache->forget(self::CACHE_KEY);
            $cache->forget(self::CACHE_TIMESTAMP_KEY);
            return;
        }

        // Process the batch
        $this->processBatchForCustomerIds($customerIds);

        // Clear cache after processing
        $cache->forget(self::CACHE_KEY);
        $cache->forget(self::CACHE_TIMESTAMP_KEY);
    }

    /**
     * Process for a single customer and optional wallet_log_id (real-time mode).
     * Uses customer_id and id from customer_wallet_logs event.
     */
    private function processForCustomerAndWalletLog(int $customerId, ?int $walletLogId): void
    {
        try {
            $queryData = (new LoyaltyReportQueryBuilder())
                ->setCustomerId($customerId)
                ->setWalletLogId($walletLogId)
                ->build();

            $results = DB::connection('backoffice_db')->select(
                $queryData['query'],
                $queryData['bindings']
            );

            $data = collect($results)->map(fn ($row) => (array) $row);

            if ($data->isEmpty()) {
                Log::debug('LoyaltyReportHandler: No rows for customer/wallet_log', [
                    'customer_id' => $customerId,
                    'wallet_log_id' => $walletLogId,
                ]);
                return;
            }

            $stats = $data
                ->chunk(500)
                ->map(fn (Collection $chunk) => $this->insertChunk($chunk))
                ->reduce(function ($carry, $chunkStats) {
                    return [
                        'inserted' => $carry['inserted'] + $chunkStats['inserted'],
                        'skipped' => $carry['skipped'] + $chunkStats['skipped'],
                    ];
                }, ['inserted' => 0, 'skipped' => 0]);

            Log::info('LoyaltyReportHandler: Processed customer/wallet_log', [
                'customer_id' => $customerId,
                'wallet_log_id' => $walletLogId,
                'total_records' => $data->count(),
                'inserted' => $stats['inserted'],
                'skipped_duplicates' => $stats['skipped'],
            ]);
        } catch (\Exception $e) {
            Log::error('LoyaltyReportHandler: Error processing customer/wallet_log', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'customer_id' => $customerId,
                'wallet_log_id' => $walletLogId,
            ]);
            throw $e;
        }
    }

    /**
     * Process batch for given customer IDs (each customer queried separately; wallet_log_id = null for full customer report).
     */
    private function processBatchForCustomerIds(array $customerIds): void
    {
        Log::info('LoyaltyReportHandler: Processing batch', [
            'batch_size' => count($customerIds),
            'customer_ids' => $customerIds,
        ]);

        try {
            $builder = new LoyaltyReportQueryBuilder();
            $allData = collect();

            foreach ($customerIds as $customerId) {
                $queryData = $builder->setCustomerId($customerId)->setWalletLogId(null)->build();
                $results = DB::connection('backoffice_db')->select(
                    $queryData['query'],
                    $queryData['bindings']
                );
                foreach ($results as $row) {
                    $allData->push((array) $row);
                }
            }

            $data = $allData;

            $stats = $data
                ->chunk(500)
                ->map(fn (Collection $chunk) => $this->insertChunk($chunk))
                ->reduce(function ($carry, $chunkStats) {
                    return [
                        'inserted' => $carry['inserted'] + $chunkStats['inserted'],
                        'skipped' => $carry['skipped'] + $chunkStats['skipped'],
                    ];
                }, ['inserted' => 0, 'skipped' => 0]);

            Log::info('LoyaltyReportHandler: Batch processed successfully', [
                'batch_size' => count($customerIds),
                'total_records' => $data->count(),
                'inserted' => $stats['inserted'],
                'skipped_duplicates' => $stats['skipped'],
            ]);
        } catch (\Exception $e) {
            Log::error('LoyaltyReportHandler: Error processing batch', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'batch_size' => count($customerIds),
            ]);
            throw $e;
        }
    }

    /**
     * Insert a chunk of records into the database.
     */
    private function insertChunk(Collection $chunk): array
    {
        if ($chunk->isEmpty()) {
            return ['inserted' => 0, 'skipped' => 0];
        }

        $walletTransactionIds = $chunk->pluck('wallet_transaction_id')->filter();
        
        if ($walletTransactionIds->isEmpty()) {
            return ['inserted' => 0, 'skipped' => $chunk->count()];
        }

        $existingIds = collect(
            LoyaltyReport::whereIn('wallet_transaction_id', $walletTransactionIds)->pluck('wallet_transaction_id')
        )->flip()->toArray();

        $uniqueChunk = $chunk->reject(function ($record) use ($existingIds) {
            return isset($existingIds[$record['wallet_transaction_id'] ?? null]);
        });

        if ($uniqueChunk->isNotEmpty()) {
            try {
                // Use insertOrIgnore to handle race conditions gracefully
                // This prevents duplicate key errors when multiple processes insert simultaneously
                $inserted = DB::table('customer_loyalty_report')->insertOrIgnore($uniqueChunk->toArray());
            } catch (\BadMethodCallException $e) {
                // Fallback: If insertOrIgnore is not available (older Laravel), use INSERT IGNORE via raw SQL
                Log::debug('LoyaltyReportHandler: insertOrIgnore not available, using raw SQL INSERT IGNORE');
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
                    
                    $sql = 'INSERT IGNORE INTO customer_loyalty_report (' . implode(',', $columns) . ') VALUES ' . implode(',', $values);
                    DB::statement($sql, $bindings);
                    $inserted = count($records); // Approximate count
                } else {
                    $inserted = 0;
                }
            } catch (\Illuminate\Database\QueryException $e) {
                // Catch any other database errors and handle duplicate keys gracefully
                if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'Duplicate entry')) {
                    Log::warning('LoyaltyReportHandler: Duplicate key error caught, attempting individual inserts', [
                        'error' => $e->getMessage(),
                        'chunk_size' => $uniqueChunk->count(),
                    ]);
                    // Try inserting one by one to identify which ones are duplicates
                    $inserted = 0;
                    foreach ($uniqueChunk as $record) {
                        try {
                            LoyaltyReport::insert([$record]);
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


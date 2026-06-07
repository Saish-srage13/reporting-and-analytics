<?php

namespace App\Kafka\Handler;

use App\Kafka\DataObject\BudtenderKpiSnapshotDataObject;
use App\Kafka\DataObject\GenericMessage;
use App\Models\BudtenderKpiSnapshot;
use App\Queries\BudtenderKpiSnapshotQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BudtenderKpiSnapshotHandler
{
    /**
     * Cache key for storing batched IDs
     */
    private const CACHE_KEY = 'budtender_kpi_snapshot_batch_ids';

    /**
     * Cache key for tracking batch start time
     */
    private const CACHE_TIMESTAMP_KEY = 'budtender_kpi_snapshot_batch_timestamp';

    /**
     * Batch processing interval in seconds (configurable via config)
     */
    private const BATCH_INTERVAL_SECONDS_DEFAULT = 60; // 1 minute default

    /**
     * Maximum batch size before forcing processing
     */
    private const MAX_BATCH_SIZE = 100;

    /**
     * Unique key column for budtender_kpi_snapshots - uses id for upsert (explicit id, no auto-increment).
     */
    private const UNIQUE_KEY_FIELDS = ['id'];

    /**
     * Get the batch interval in seconds from config
     */
    private function getBatchIntervalSeconds(): int
    {
        return (int) config('kafka.budtender_kpi_snapshot_batch_interval_seconds', self::BATCH_INTERVAL_SECONDS_DEFAULT);
    }

    /**
     * Get cache instance for batch operations
     */
    private function getBatchCache()
    {
        // Use file cache instead of Redis for now
        return Cache::store('file');
    }

    public function handle(GenericMessage $message): void
    {
        try {
            $dataObject = new BudtenderKpiSnapshotDataObject($message);
            $budtenderKpiSnapshotId = $dataObject->getBudtenderKpiSnapshotId();
            $operation = $dataObject->getOperation();

            if (!in_array($operation, ['c', 'u'], true)) {
                Log::debug('BudtenderKpiSnapshotHandler: Skipping unsupported operation', [
                    'operation' => $operation,
                    'id' => $budtenderKpiSnapshotId,
                    'offset' => $message->getOffset(),
                ]);
                return;
            }

            if (!$budtenderKpiSnapshotId) {
                Log::warning('BudtenderKpiSnapshotHandler: Missing id', [
                    'data_keys' => array_keys($dataObject->getData()),
                    'operation' => $operation,
                ]);
                return;
            }

            Log::debug('BudtenderKpiSnapshotHandler: Received message', [
                'id' => $budtenderKpiSnapshotId,
                'operation' => $operation,
                'offset' => $message->getOffset(),
            ]);

            $batchInterval = $this->getBatchIntervalSeconds();

            // If interval is 0, process immediately (real-time, no batching)
            if ($batchInterval === 0) {
                Log::debug('BudtenderKpiSnapshotHandler: Real-time mode - processing immediately', [
                    'id' => $budtenderKpiSnapshotId,
                ]);
                $this->processBatchForIds([$budtenderKpiSnapshotId]);
                return;
            }

            // Batch mode: Add ID to batch collection
            $this->addToBatch($budtenderKpiSnapshotId);

            // Check if we should process the batch
            if ($this->shouldProcessBatch()) {
                $this->processBatch();
            }
        } catch (\Exception $e) {
            Log::error('BudtenderKpiSnapshotHandler: Error processing message', [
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

        Log::debug('BudtenderKpiSnapshotHandler: Added to batch', [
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
            Log::info('BudtenderKpiSnapshotHandler: Batch size limit reached', [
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
                Log::info('BudtenderKpiSnapshotHandler: Batch interval elapsed', [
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
        Log::info('BudtenderKpiSnapshotHandler: Processing batch', [
            'batch_size' => count($ids),
            'ids' => $ids,
        ]);

        try {
            $sqlQuery = (new BudtenderKpiSnapshotQueryBuilder())
                ->setFilterIds($ids)
                ->build();

            // When query is empty (not yet implemented), skip processing
            if ($sqlQuery === '') {
                Log::info('BudtenderKpiSnapshotHandler: Query not implemented yet - skipping batch', [
                    'batch_size' => count($ids),
                ]);
                return;
            }

            $results = DB::connection('backoffice_db')->select($sqlQuery);

            $data = collect($results)
                ->map(fn ($row) => (array) $row);

            $stats = $data
                ->chunk(500)
                ->map(fn (Collection $chunk) => $this->upsertChunk($chunk))
                ->reduce(function ($carry, $chunkStats) {
                    return [
                        'inserted' => $carry['inserted'] + $chunkStats['inserted'],
                        'updated' => $carry['updated'] + $chunkStats['updated'],
                    ];
                }, ['inserted' => 0, 'updated' => 0]);

            Log::info('BudtenderKpiSnapshotHandler: Batch processed successfully', [
                'batch_size' => count($ids),
                'total_records' => $data->count(),
                'inserted' => $stats['inserted'],
                'updated' => $stats['updated'],
            ]);
        } catch (\Exception $e) {
            Log::error('BudtenderKpiSnapshotHandler: Error processing batch', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'batch_size' => count($ids),
            ]);
            throw $e;
        }
    }

    /**
     * Upsert chunk: insert new records, update existing (by id).
     * Uses explicit id - no auto-increment; if id exists then update, else insert with id.
     *
     * @return array{inserted: int, updated: int}
     */
    private function upsertChunk(Collection $chunk): array
    {
        if ($chunk->isEmpty()) {
            return ['inserted' => 0, 'updated' => 0];
        }

        $hasId = $chunk->every(fn ($record) => isset($record['id']));

        if (!$hasId) {
            return ['inserted' => 0, 'updated' => 0];
        }

        $existingIds = collect(
            BudtenderKpiSnapshot::whereIn('id', $chunk->pluck('id')->unique()->filter()->values()->toArray())->pluck('id')
        )->flip()->toArray();

        // Prepare records: include id for upsert (explicit id, no auto-increment)
        $records = $chunk->map(fn ($record) => (array) $record)->values()->toArray();

        if (empty($records)) {
            return ['inserted' => 0, 'updated' => 0];
        }

        // Columns to update on conflict: all except id
        $columnsToUpdate = array_values(array_diff(array_keys($records[0]), self::UNIQUE_KEY_FIELDS));

        try {
            BudtenderKpiSnapshot::upsert($records, self::UNIQUE_KEY_FIELDS, $columnsToUpdate);

            $inserted = $chunk->filter(fn ($r) => !isset($existingIds[$r['id']]))->count();
            $updated = $chunk->count() - $inserted;

            return ['inserted' => $inserted, 'updated' => $updated];
        } catch (\BadMethodCallException $e) {
            Log::debug('BudtenderKpiSnapshotHandler: upsert not available, using fallback', [
                'error' => $e->getMessage(),
            ]);

            return $this->upsertChunkFallback($chunk, $existingIds);
        } catch (\Illuminate\Database\QueryException $e) {
            Log::warning('BudtenderKpiSnapshotHandler: Upsert failed, falling back to per-record upsert', [
                'error' => $e->getMessage(),
            ]);

            return $this->upsertChunkFallback($chunk, $existingIds);
        }
    }

    /**
     * Fallback upsert when Laravel upsert() is unavailable or fails.
     *
     * @param array<int|string, int> $existingIds id => 1 (flip map of existing ids)
     * @return array{inserted: int, updated: int}
     */
    private function upsertChunkFallback(Collection $chunk, array $existingIds): array
    {
        $inserted = 0;
        $updated = 0;

        foreach ($chunk as $record) {
            if (!isset($record['id'])) {
                continue;
            }

            $data = (array) $record;

            if (isset($existingIds[$record['id']])) {
                BudtenderKpiSnapshot::where('id', $record['id'])->update(
                    collect($data)->except('id')->toArray()
                );
                $updated++;
            } else {
                try {
                    BudtenderKpiSnapshot::insert([$data]);
                    $inserted++;
                } catch (\Illuminate\Database\QueryException $e) {
                    if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'Duplicate entry')) {
                        BudtenderKpiSnapshot::where('id', $record['id'])->update(
                            collect($data)->except('id')->toArray()
                        );
                        $updated++;
                    } else {
                        throw $e;
                    }
                }
            }
        }

        return ['inserted' => $inserted, 'updated' => $updated];
    }
}

<?php

namespace App\Kafka\Handler;

use App\Kafka\DataObject\GenericMessage;
use App\Kafka\DataObject\RegisterActivityLogDataObject;
use App\Queries\DrawersReportQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DrawersReportHandler
{
    private const CACHE_KEY = 'drawers_report_batch_activity_ids';

    private const CACHE_TIMESTAMP_KEY = 'drawers_report_batch_timestamp';

    private const BATCH_INTERVAL_SECONDS_DEFAULT = 0;

    private const MAX_BATCH_SIZE = 100;

    private function getBatchIntervalSeconds(): int
    {
        return (int) config('kafka.drawers_report_batch_interval_seconds', self::BATCH_INTERVAL_SECONDS_DEFAULT);
    }

    private function getBatchCache()
    {
        return Cache::store('file');
    }

    private function ensureConnection(): void
    {
        try {
            $connection = DB::connection('backoffice_db');
            $connection->getPdo();
        } catch (\Exception $e) {
            Log::warning('DrawersReportHandler: Connection lost, reconnecting', [
                'error' => $e->getMessage(),
            ]);
            DB::purge('backoffice_db');
            DB::connection('backoffice_db')->getPdo();
        }
    }

    public function handle(GenericMessage $message): void
    {
        try {
            $dataObject = new RegisterActivityLogDataObject($message);
            $activityId = $dataObject->getActivityId();
            $operation = $dataObject->getOperation();

            if ($operation !== 'c') {
                Log::debug('DrawersReportHandler: Skipping non-insert operation', [
                    'operation' => $operation,
                    'activity_id' => $activityId,
                    'offset' => $message->getOffset(),
                ]);
                return;
            }

            if (!$activityId) {
                Log::warning('DrawersReportHandler: Missing activity id', [
                    'data_keys' => array_keys($dataObject->getData()),
                    'operation' => $operation,
                ]);
                return;
            }

            Log::debug('DrawersReportHandler: Received message', [
                'activity_id' => $activityId,
                'operation' => $operation,
                'offset' => $message->getOffset(),
            ]);

            $batchInterval = $this->getBatchIntervalSeconds();

            if ($batchInterval === 0) {
                Log::debug('DrawersReportHandler: Real-time mode - processing immediately', [
                    'activity_id' => $activityId,
                ]);
                $this->processBatchForActivityIds([$activityId]);
                return;
            }

            $this->addToBatch($activityId);

            if ($this->shouldProcessBatch()) {
                $this->processBatch();
            }
        } catch (\Exception $e) {
            Log::error('DrawersReportHandler: Error processing message', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    private function addToBatch(int $activityId): void
    {
        $cache = $this->getBatchCache();
        $ids = $cache->get(self::CACHE_KEY, []);
        $ids[] = $activityId;
        $ids = array_unique($ids);

        $batchInterval = $this->getBatchIntervalSeconds();

        if (!$cache->has(self::CACHE_TIMESTAMP_KEY)) {
            $cache->put(self::CACHE_TIMESTAMP_KEY, now()->timestamp, now()->addSeconds($batchInterval + 60));
        }

        $cache->put(self::CACHE_KEY, $ids, now()->addSeconds($batchInterval + 60));

        Log::debug('DrawersReportHandler: Added to batch', [
            'activity_id' => $activityId,
            'batch_size' => count($ids),
        ]);
    }

    private function shouldProcessBatch(): bool
    {
        $cache = $this->getBatchCache();
        $ids = $cache->get(self::CACHE_KEY, []);
        $batchTimestamp = $cache->get(self::CACHE_TIMESTAMP_KEY);

        if (empty($ids)) {
            return false;
        }

        if (count($ids) >= self::MAX_BATCH_SIZE) {
            Log::info('DrawersReportHandler: Batch size limit reached', [
                'batch_size' => count($ids),
                'max_size' => self::MAX_BATCH_SIZE,
            ]);
            return true;
        }

        if ($batchTimestamp) {
            $batchInterval = $this->getBatchIntervalSeconds();
            $elapsedSeconds = now()->timestamp - $batchTimestamp;
            if ($elapsedSeconds >= $batchInterval) {
                Log::info('DrawersReportHandler: Batch interval elapsed', [
                    'batch_size' => count($ids),
                    'elapsed_seconds' => $elapsedSeconds,
                    'interval_seconds' => $batchInterval,
                ]);
                return true;
            }
        }

        return false;
    }

    public function processBatch(): void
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

        $this->processBatchForActivityIds($ids);

        $cache->forget(self::CACHE_KEY);
        $cache->forget(self::CACHE_TIMESTAMP_KEY);
    }

    private function processBatchForActivityIds(array $activityIds): void
    {
        Log::info('DrawersReportHandler: Processing batch', [
            'batch_size' => count($activityIds),
            'activity_ids' => $activityIds,
        ]);

        try {
            $this->ensureConnection();

            $allResults = [];
            $builder = new DrawersReportQueryBuilder();

            foreach ($activityIds as $activityId) {
                $rows = $builder->setActivityId($activityId)->execute('backoffice_db');
                foreach ($rows as $row) {
                    $allResults[] = (array) $row;
                }
            }

            $data = collect($allResults);

            $stats = $data
                ->chunk(500)
                ->map(fn (Collection $chunk) => $this->insertChunk($chunk))
                ->reduce(function ($carry, $chunkStats) {
                    return [
                        'inserted' => $carry['inserted'] + $chunkStats['inserted'],
                        'skipped' => $carry['skipped'] + $chunkStats['skipped'],
                    ];
                }, ['inserted' => 0, 'skipped' => 0]);

            Log::info('DrawersReportHandler: Batch processed successfully', [
                'batch_size' => count($activityIds),
                'total_records' => $data->count(),
                'inserted' => $stats['inserted'],
                'skipped_duplicates' => $stats['skipped'],
            ]);
        } catch (\Exception $e) {
            Log::error('DrawersReportHandler: Error processing batch', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'batch_size' => count($activityIds),
            ]);
            throw $e;
        }
    }

    private function insertChunk(Collection $chunk): array
    {
        if ($chunk->isEmpty()) {
            return ['inserted' => 0, 'skipped' => 0];
        }

        $activityLogIds = $chunk->pluck('activity_log_id')->filter()->unique()->values();
        $existing = DB::table('drawers_report')
            ->whereIn('activity_log_id', $activityLogIds)
            ->get()
            ->keyBy('activity_log_id')
            ->toArray();

        $uniqueChunk = $chunk->reject(function ($record) use ($existing) {
            return isset($existing[$record['activity_log_id'] ?? null]);
        });

        $now = now()->utc()->toDateTimeString();
        $uniqueChunk = $uniqueChunk->map(function ($record) use ($now) {
            $record['created_at_utc'] = $now;
            return $record;
        });

        if ($uniqueChunk->isNotEmpty()) {
            try {
                $inserted = DB::table('drawers_report')->insertOrIgnore($uniqueChunk->toArray());
            } catch (\BadMethodCallException $e) {
                Log::debug('DrawersReportHandler: insertOrIgnore not available, using raw SQL INSERT IGNORE');
                $records = $uniqueChunk->toArray();
                if (!empty($records)) {
                    $columns = array_keys($records[0]);
                    $placeholders = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
                    $values = [];
                    $bindings = [];
                    foreach ($records as $record) {
                        $values[] = $placeholders;
                        foreach ($columns as $col) {
                            $bindings[] = $record[$col] ?? null;
                        }
                    }
                    $sql = 'INSERT IGNORE INTO drawers_report (' . implode(',', $columns) . ') VALUES ' . implode(',', $values);
                    DB::statement($sql, $bindings);
                    $inserted = count($records);
                } else {
                    $inserted = 0;
                }
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'Duplicate entry')) {
                    Log::warning('DrawersReportHandler: Duplicate key error caught, attempting individual inserts', [
                        'error' => $e->getMessage(),
                        'chunk_size' => $uniqueChunk->count(),
                    ]);
                    $inserted = 0;
                    foreach ($uniqueChunk as $record) {
                        try {
                            DB::table('drawers_report')->insert($record);
                            $inserted++;
                        } catch (\Illuminate\Database\QueryException $insertException) {
                            if ($insertException->getCode() == 23000 || str_contains($insertException->getMessage(), 'Duplicate entry')) {
                                continue;
                            }
                            throw $insertException;
                        }
                    }
                } else {
                    throw $e;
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

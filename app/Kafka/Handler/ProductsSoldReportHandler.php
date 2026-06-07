<?php

namespace App\Kafka\Handler;

use App\Kafka\DataObject\GenericMessage;
use App\Kafka\DataObject\OrderReceiptPayloadDataObject;
use App\Models\ProductSoldReport;
use App\Queries\ProductsSoldReportQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProductsSoldReportHandler
{
    private const CACHE_KEY = 'products_sold_report_batch_receipt_ids';

    private const CACHE_TIMESTAMP_KEY = 'products_sold_report_batch_timestamp';

    private const BATCH_INTERVAL_SECONDS_DEFAULT = 60;

    private const MAX_BATCH_SIZE = 100;

    private function getBatchIntervalSeconds(): int
    {
        return (int) config('kafka.products_sold_report_batch_interval_seconds', self::BATCH_INTERVAL_SECONDS_DEFAULT);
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
            Log::warning('ProductsSoldReportHandler: Connection lost, reconnecting', [
                'error' => $e->getMessage(),
            ]);
            DB::purge('backoffice_db');
            DB::connection('backoffice_db')->getPdo();
        }
    }

    public function handle(GenericMessage $message): void
    {
        try {
            $dataObject = new OrderReceiptPayloadDataObject($message);
            $receiptId = $dataObject->getReceiptId();
            $operation = $dataObject->getOperation();

            if ($operation !== 'c') {
                Log::debug('ProductsSoldReportHandler: Skipping non-insert operation', [
                    'operation' => $operation,
                    'receipt_id' => $receiptId,
                    'offset' => $message->getOffset(),
                ]);
                return;
            }

            if (!$receiptId) {
                Log::warning('ProductsSoldReportHandler: Missing receipt id', [
                    'data_keys' => array_keys($dataObject->getData()),
                    'operation' => $operation,
                ]);
                return;
            }

            Log::debug('ProductsSoldReportHandler: Received message', [
                'receipt_id' => $receiptId,
                'operation' => $operation,
                'offset' => $message->getOffset(),
            ]);

            $batchInterval = $this->getBatchIntervalSeconds();

            if ($batchInterval === 0) {
                Log::debug('ProductsSoldReportHandler: Real-time mode - processing immediately', [
                    'receipt_id' => $receiptId,
                ]);
                $this->processBatchForReceiptIds([$receiptId]);
                return;
            }

            $this->addToBatch($receiptId);

            if ($this->shouldProcessBatch()) {
                $this->processBatch();
            }
        } catch (\Exception $e) {
            Log::error('ProductsSoldReportHandler: Error processing message', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    private function addToBatch(int $receiptId): void
    {
        $cache = $this->getBatchCache();
        $ids = $cache->get(self::CACHE_KEY, []);
        $ids[] = $receiptId;
        $ids = array_unique($ids);

        $batchInterval = $this->getBatchIntervalSeconds();

        if (!$cache->has(self::CACHE_TIMESTAMP_KEY)) {
            $cache->put(self::CACHE_TIMESTAMP_KEY, now()->timestamp, now()->addSeconds($batchInterval + 60));
        }

        $cache->put(self::CACHE_KEY, $ids, now()->addSeconds($batchInterval + 60));

        Log::debug('ProductsSoldReportHandler: Added to batch', [
            'receipt_id' => $receiptId,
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
            Log::info('ProductsSoldReportHandler: Batch size limit reached', [
                'batch_size' => count($ids),
                'max_size' => self::MAX_BATCH_SIZE,
            ]);
            return true;
        }

        if ($batchTimestamp) {
            $batchInterval = $this->getBatchIntervalSeconds();
            $elapsedSeconds = now()->timestamp - $batchTimestamp;
            if ($elapsedSeconds >= $batchInterval) {
                Log::info('ProductsSoldReportHandler: Batch interval elapsed', [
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

        $this->processBatchForReceiptIds($ids);

        $cache->forget(self::CACHE_KEY);
        $cache->forget(self::CACHE_TIMESTAMP_KEY);
    }

    private function processBatchForReceiptIds(array $receiptIds): void
    {
        Log::info('ProductsSoldReportHandler: Processing batch', [
            'batch_size' => count($receiptIds),
            'receipt_ids' => $receiptIds,
        ]);

        try {
            $this->ensureConnection();

            $allResults = [];
            $builder = new ProductsSoldReportQueryBuilder();

            foreach ($receiptIds as $receiptId) {
                $builder->setReceiptId($receiptId)->setOrderId(null);
                $rows = $builder->execute('backoffice_db');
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

            Log::info('ProductsSoldReportHandler: Batch processed successfully', [
                'batch_size' => count($receiptIds),
                'total_records' => $data->count(),
                'inserted' => $stats['inserted'],
                'skipped_duplicates' => $stats['skipped'],
            ]);
        } catch (\Exception $e) {
            Log::error('ProductsSoldReportHandler: Error processing batch', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'batch_size' => count($receiptIds),
            ]);
            throw $e;
        }
    }

    /**
     * Build unique key for products_sold_report: (order_id, receipt_id, product_id, package_tag).
     */
    private function recordKey(array $record): string
    {
        return sprintf(
            '%s_%s_%s_%s',
            $record['order_id'] ?? '',
            $record['receipt_id'] ?? '',
            $record['product_id'] ?? '',
            $record['package_tag'] ?? ''
        );
    }

    private function insertChunk(Collection $chunk): array
    {
        if ($chunk->isEmpty()) {
            return ['inserted' => 0, 'skipped' => 0];
        }

        $keys = $chunk->map(fn ($record) => $this->recordKey($record))->filter()->unique();
        if ($keys->isEmpty()) {
            return ['inserted' => 0, 'skipped' => $chunk->count()];
        }

        $receiptIds = $chunk->pluck('receipt_id')->filter()->unique()->values();
        $existing = ProductSoldReport::query()
            ->whereIn('receipt_id', $receiptIds)
            ->get()
            ->keyBy(fn (ProductSoldReport $r) => $this->recordKey($r->getAttributes()))
            ->toArray();

        $uniqueChunk = $chunk->reject(function ($record) use ($existing) {
            return isset($existing[$this->recordKey($record)]);
        });

        $now = now()->toDateTimeString();
        $uniqueChunk = $uniqueChunk->map(function ($record) use ($now) {
            $record['created_at'] = $now;
            return $record;
        });

        if ($uniqueChunk->isNotEmpty()) {
            try {
                $inserted = ProductSoldReport::query()->insertOrIgnore($uniqueChunk->toArray());
            } catch (\BadMethodCallException $e) {
                Log::debug('ProductsSoldReportHandler: insertOrIgnore not available, using raw SQL INSERT IGNORE');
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
                    $sql = 'INSERT IGNORE INTO products_sold_report (' . implode(',', $columns) . ') VALUES ' . implode(',', $values);
                    DB::statement($sql, $bindings);
                    $inserted = count($records);
                } else {
                    $inserted = 0;
                }
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'Duplicate entry')) {
                    Log::warning('ProductsSoldReportHandler: Duplicate key error caught, attempting individual inserts', [
                        'error' => $e->getMessage(),
                        'chunk_size' => $uniqueChunk->count(),
                    ]);
                    $inserted = 0;
                    foreach ($uniqueChunk as $record) {
                        try {
                            ProductSoldReport::query()->insert($record);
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

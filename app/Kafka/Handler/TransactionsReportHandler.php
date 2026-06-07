<?php

namespace App\Kafka\Handler;

use App\Kafka\DataObject\GenericMessage;
use App\Kafka\DataObject\OrderReceiptPayloadDataObject;
use App\Queries\TransactionsReportQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TransactionsReportHandler
{
    private const CACHE_KEY = 'transactions_report_batch_receipt_ids';

    private const CACHE_TIMESTAMP_KEY = 'transactions_report_batch_timestamp';

    private const BATCH_INTERVAL_SECONDS_DEFAULT = 60;

    private const MAX_BATCH_SIZE = 100;

    private function getBatchIntervalSeconds(): int
    {
        return (int) config('kafka.transactions_report_batch_interval_seconds', self::BATCH_INTERVAL_SECONDS_DEFAULT);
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
            Log::warning('TransactionsReportHandler: Connection lost, reconnecting', [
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
                Log::debug('TransactionsReportHandler: Skipping non-insert operation', [
                    'operation' => $operation,
                    'receipt_id' => $receiptId,
                    'offset' => $message->getOffset(),
                ]);
                return;
            }

            if (!$receiptId) {
                Log::warning('TransactionsReportHandler: Missing receipt id', [
                    'data_keys' => array_keys($dataObject->getData()),
                    'operation' => $operation,
                ]);
                return;
            }

            Log::debug('TransactionsReportHandler: Received message', [
                'receipt_id' => $receiptId,
                'operation' => $operation,
                'offset' => $message->getOffset(),
            ]);

            $batchInterval = $this->getBatchIntervalSeconds();

            if ($batchInterval === 0) {
                Log::debug('TransactionsReportHandler: Real-time mode - processing immediately', [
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
            Log::error('TransactionsReportHandler: Error processing message', [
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

        Log::debug('TransactionsReportHandler: Added to batch', [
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
            Log::info('TransactionsReportHandler: Batch size limit reached', [
                'batch_size' => count($ids),
                'max_size' => self::MAX_BATCH_SIZE,
            ]);
            return true;
        }

        if ($batchTimestamp) {
            $batchInterval = $this->getBatchIntervalSeconds();
            $elapsedSeconds = now()->timestamp - $batchTimestamp;
            if ($elapsedSeconds >= $batchInterval) {
                Log::info('TransactionsReportHandler: Batch interval elapsed', [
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
        Log::info('TransactionsReportHandler: Processing batch', [
            'batch_size' => count($receiptIds),
            'receipt_ids' => $receiptIds,
        ]);

        try {
            $this->ensureConnection();

            $allResults = [];
            $builder = new TransactionsReportQueryBuilder();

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

            Log::info('TransactionsReportHandler: Batch processed successfully', [
                'batch_size' => count($receiptIds),
                'total_records' => $data->count(),
                'inserted' => $stats['inserted'],
                'skipped_duplicates' => $stats['skipped'],
            ]);
        } catch (\Exception $e) {
            Log::error('TransactionsReportHandler: Error processing batch', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'batch_size' => count($receiptIds),
            ]);
            throw $e;
        }
    }

    private function insertChunk(Collection $chunk): array
    {
        if ($chunk->isEmpty()) {
            return ['inserted' => 0, 'skipped' => 0];
        }

        $pairs = $chunk->map(fn ($record) => ($record['order_id'] ?? null) . '_' . ($record['receipt_id'] ?? null))->filter();

        if ($pairs->isEmpty()) {
            return ['inserted' => 0, 'skipped' => $chunk->count()];
        }

        $receiptIds = $chunk->pluck('receipt_id')->filter()->unique()->values();
        $existing = DB::table('transactions_report')
            ->whereIn('receipt_id', $receiptIds)
            ->get()
            ->keyBy(fn ($r) => $r->order_id . '_' . $r->receipt_id)
            ->toArray();

        $uniqueChunk = $chunk->reject(function ($record) use ($existing) {
            $key = ($record['order_id'] ?? null) . '_' . ($record['receipt_id'] ?? null);
            return isset($existing[$key]);
        });

        $now = now()->toDateTimeString();
        $uniqueChunk = $uniqueChunk->map(function ($record) use ($now) {
            $record['created_at_utc'] = $now;
            unset($record['created_at']);
            return $record;
        });

        if ($uniqueChunk->isNotEmpty()) {
            try {
                $inserted = DB::table('transactions_report')->insertOrIgnore($uniqueChunk->toArray());
            } catch (\BadMethodCallException $e) {
                Log::debug('TransactionsReportHandler: insertOrIgnore not available, using raw SQL INSERT IGNORE');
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
                    $sql = 'INSERT IGNORE INTO transactions_report (' . implode(',', $columns) . ') VALUES ' . implode(',', $values);
                    DB::statement($sql, $bindings);
                    $inserted = count($records);
                } else {
                    $inserted = 0;
                }
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'Duplicate entry')) {
                    Log::warning('TransactionsReportHandler: Duplicate key error caught, attempting individual inserts', [
                        'error' => $e->getMessage(),
                        'chunk_size' => $uniqueChunk->count(),
                    ]);
                    $inserted = 0;
                    foreach ($uniqueChunk as $record) {
                        try {
                            DB::table('transactions_report')->insert($record);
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

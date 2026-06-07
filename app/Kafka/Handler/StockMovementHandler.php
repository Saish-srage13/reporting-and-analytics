<?php

namespace App\Kafka\Handler;

use App\Kafka\DataObject\GenericMessage;
use App\Kafka\DataObject\StockMovementDataObject;
use App\Models\RoomToRoomReport;
use App\Models\StockMovementReport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StockMovementHandler
{
    private const CACHE_KEY = 'stock_movement_batch_ids';

    private const CACHE_TIMESTAMP_KEY = 'stock_movement_batch_timestamp';

    private const BATCH_INTERVAL_SECONDS_DEFAULT = 60;

    private const MAX_BATCH_SIZE = 100;

    private const STOCK_MOVEMENT_TYPES = [
        'Transferred',
        'Purchased',
        'Defective',
        'Adjusted',
        'Return',
        'Exchange',
        'Sold',
    ];

    private const ROOM_TO_ROOM_TYPES = [
        'Room Transferred',
        'Room Received',
    ];

    private function getBatchIntervalSeconds(): int
    {
        return (int) config('kafka.stock_movement_batch_interval_seconds', self::BATCH_INTERVAL_SECONDS_DEFAULT);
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
            Log::warning('StockMovementHandler: Connection lost, reconnecting', [
                'error' => $e->getMessage(),
            ]);
            DB::purge('backoffice_db');
            DB::connection('backoffice_db')->getPdo();
        }
    }

    public function handle(GenericMessage $message): void
    {
        try {
            $dataObject = new StockMovementDataObject($message);
            $stockMovementId = $dataObject->getStockMovementId();
            $operation = $dataObject->getOperation();

            if ($operation !== 'c') {
                Log::debug('StockMovementHandler: Skipping non-insert operation', [
                    'operation' => $operation,
                    'stock_movement_id' => $stockMovementId,
                    'offset' => $message->getOffset(),
                ]);
                return;
            }

            if (!$stockMovementId) {
                Log::warning('StockMovementHandler: Missing stock movement id', [
                    'data_keys' => array_keys($dataObject->getData()),
                    'operation' => $operation,
                ]);
                return;
            }

            Log::debug('StockMovementHandler: Received message', [
                'stock_movement_id' => $stockMovementId,
                'operation' => $operation,
                'offset' => $message->getOffset(),
            ]);

            $batchInterval = $this->getBatchIntervalSeconds();

            if ($batchInterval === 0) {
                Log::debug('StockMovementHandler: Real-time mode - processing immediately', [
                    'stock_movement_id' => $stockMovementId,
                ]);
                $this->processBatchForIds([$stockMovementId]);
                return;
            }

            $this->addToBatch($stockMovementId);

            if ($this->shouldProcessBatch()) {
                $this->processBatch();
            }
        } catch (\Exception $e) {
            Log::error('StockMovementHandler: Error processing message', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    private function addToBatch(int $id): void
    {
        $cache = $this->getBatchCache();
        $ids = $cache->get(self::CACHE_KEY, []);
        $ids[] = $id;
        $ids = array_unique($ids);

        $batchInterval = $this->getBatchIntervalSeconds();

        if (!$cache->has(self::CACHE_TIMESTAMP_KEY)) {
            $cache->put(self::CACHE_TIMESTAMP_KEY, now()->timestamp, now()->addSeconds($batchInterval + 60));
        }

        $cache->put(self::CACHE_KEY, $ids, now()->addSeconds($batchInterval + 60));

        Log::debug('StockMovementHandler: Added to batch', [
            'stock_movement_id' => $id,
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
            Log::info('StockMovementHandler: Batch size limit reached', [
                'batch_size' => count($ids),
                'max_size' => self::MAX_BATCH_SIZE,
            ]);
            return true;
        }

        if ($batchTimestamp) {
            $batchInterval = $this->getBatchIntervalSeconds();
            $elapsedSeconds = now()->timestamp - $batchTimestamp;
            if ($elapsedSeconds >= $batchInterval) {
                Log::info('StockMovementHandler: Batch interval elapsed', [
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

        $this->processBatchForIds($ids);

        $cache->forget(self::CACHE_KEY);
        $cache->forget(self::CACHE_TIMESTAMP_KEY);
    }

    private function processBatchForIds(array $stockMovementIds): void
    {
        Log::info('StockMovementHandler: Processing batch', [
            'batch_size' => count($stockMovementIds),
            'stock_movement_ids' => $stockMovementIds,
        ]);

        try {
            $this->ensureConnection();

            $placeholders = implode(',', array_fill(0, count($stockMovementIds), '?'));

            $sql = <<<EOSQL
SELECT
    sm.id AS stock_movement_id,
    sm.report_date,
    sm.product_id,
    sm.location_id,
    sm.location AS location_name,
    sm.warehouse_name,
    sm.warehouse_id,
    sm.type_of_movement,
    sm.datetime_of_movement,
    sm.movement_id,
    sm.sale_or_po_id,
    sm.erp_id,
    sm.product_name,
    sm.product_type,
    sm.brand,
    sm.manifest,
    sm.source_tag AS metrc_source_tag,
    sm.package_tag_original AS metrc_child_tag,
    sm.source,
    sm.destination,
    sm.qty_moved,
    sm.uom,
    sm.employee_name,
    sm.reason,
    sm.reason_note,
    sm.vendor_purchase_id,
    sm.starting_qty,
    sm.overall_starting_qty,
    sm.remaining_qty,
    sm.overall_remaining_qty,
    sm.packed_qty,
    sm.bulk_qty,
    sm.in_alldrivers_qty,
    sm.in_fullbag_qty,
    sm.in_schedule_order_qty,
    sm.adjusted_qty,
    sm.defective_qty,
    sm.schedule_order_inventory_id,
    sm.order_inventory_id,
    sm.warehouse_transfer_id,
    sm.order_id,
    sm.source_room_id,
    sr.name AS source_room_name,
    sm.destination_room_id,
    dr.name AS destination_room_name,
    sm.inventory_pack_detail_id,
    sm.updated_at,
    vp.domain_id AS store_id,
    d.display_name AS store_name
FROM stock_movements sm
LEFT JOIN vendor_purchase vp ON vp.id = sm.vendor_purchase_id
LEFT JOIN domains d ON d.id = vp.domain_id
LEFT JOIN bm_rooms sr ON sr.id = sm.source_room_id
LEFT JOIN bm_rooms dr ON dr.id = sm.destination_room_id
WHERE sm.id IN ({$placeholders})
EOSQL;

            $rows = DB::connection('backoffice_db')->select($sql, $stockMovementIds);

            $allResults = array_map(fn ($row) => (array) $row, $rows);
            $data = collect($allResults);

            $stockMovementData = $data->filter(fn ($row) => in_array($row['type_of_movement'], self::STOCK_MOVEMENT_TYPES));
            $roomToRoomData = $data->filter(fn ($row) => in_array($row['type_of_movement'], self::ROOM_TO_ROOM_TYPES));

            $smStats = $stockMovementData
                ->chunk(500)
                ->map(fn (Collection $chunk) => $this->insertChunk($chunk, 'stock_movement_report', StockMovementReport::class))
                ->reduce(fn ($carry, $s) => [
                    'inserted' => $carry['inserted'] + $s['inserted'],
                    'skipped' => $carry['skipped'] + $s['skipped'],
                ], ['inserted' => 0, 'skipped' => 0]);

            $rtrStats = $roomToRoomData
                ->chunk(500)
                ->map(fn (Collection $chunk) => $this->insertChunk($chunk, 'room_to_room_report', RoomToRoomReport::class))
                ->reduce(fn ($carry, $s) => [
                    'inserted' => $carry['inserted'] + $s['inserted'],
                    'skipped' => $carry['skipped'] + $s['skipped'],
                ], ['inserted' => 0, 'skipped' => 0]);

            Log::info('StockMovementHandler: Batch processed successfully', [
                'batch_size' => count($stockMovementIds),
                'total_records' => $data->count(),
                'stock_movement_report' => $smStats,
                'room_to_room_report' => $rtrStats,
            ]);
        } catch (\Exception $e) {
            Log::error('StockMovementHandler: Error processing batch', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'batch_size' => count($stockMovementIds),
            ]);
            throw $e;
        }
    }

    private function insertChunk(Collection $chunk, string $table, string $modelClass): array
    {
        if ($chunk->isEmpty()) {
            return ['inserted' => 0, 'skipped' => 0];
        }


        $stockMovementIds = $chunk->pluck('stock_movement_id')->filter()->unique()->values();
        $existing = $modelClass::query()
            ->whereIn('stock_movement_id', $stockMovementIds)
            ->pluck('stock_movement_id')
            ->flip()
            ->toArray();

        $uniqueChunk = $chunk->reject(fn ($record) => isset($existing[$record['stock_movement_id'] ?? null]));

        $now = now()->toDateTimeString();
        $uniqueChunk = $uniqueChunk->map(function ($record) use ($now) {
            $record['created_at_utc'] = $now;
            return $record;
        });

        if ($uniqueChunk->isNotEmpty()) {
            try {
                $inserted = DB::table($table)->insertOrIgnore($uniqueChunk->toArray());
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'Duplicate entry')) {
                    Log::warning("StockMovementHandler: Duplicate key error on {$table}, attempting individual inserts", [
                        'error' => $e->getMessage(),
                        'chunk_size' => $uniqueChunk->count(),
                    ]);
                    $inserted = 0;
                    foreach ($uniqueChunk as $record) {
                        try {
                            DB::table($table)->insert($record);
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

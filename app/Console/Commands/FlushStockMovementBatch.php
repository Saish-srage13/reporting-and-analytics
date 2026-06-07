<?php

namespace App\Console\Commands;

use App\Kafka\Handler\StockMovementHandler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class FlushStockMovementBatch extends Command
{
    protected $signature = 'stock-movement:flush-batch';

    protected $description = 'Manually flush the stock movement batch to database';

    public function handle(): int
    {
        $this->info('Flushing Stock Movement Batch');
        $this->newLine();

        $ids = Cache::store('file')->get('stock_movement_batch_ids', []);

        if (empty($ids)) {
            $this->warn('No batch to flush. Cache is empty.');
            return Command::SUCCESS;
        }

        $this->info("Found batch with " . count($ids) . " IDs");
        $this->newLine();

        try {
            $handler = new StockMovementHandler();
            $handler->processBatch();

            $this->newLine();
            $this->info('Batch flushed successfully!');

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Error flushing batch: {$e->getMessage()}");
            $this->error($e->getTraceAsString());
            return Command::FAILURE;
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Kafka\Handler\DrawersReportHandler;
use Illuminate\Console\Command;

class FlushDrawersReportBatch extends Command
{
    protected $signature = 'drawers-report:flush-batch';

    protected $description = 'Manually flush the drawers report batch to database';

    public function handle(): int
    {
        $this->info('Flushing Drawers Report Batch');
        $this->newLine();

        $cache = \Illuminate\Support\Facades\Cache::store('file');
        $ids = $cache->get('drawers_report_batch_activity_ids', []);

        if (empty($ids)) {
            $this->warn('No batch to flush. Cache is empty.');
            return Command::SUCCESS;
        }

        $this->info('Found batch with ' . count($ids) . ' activity IDs');
        $this->newLine();

        try {
            $handler = new DrawersReportHandler();
            $this->info('Processing batch...');
            $handler->processBatch();
            $this->newLine();
            $this->info('✓ Batch flushed successfully!');

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Error flushing batch: ' . $e->getMessage());
            $this->error($e->getTraceAsString());
            return Command::FAILURE;
        }
    }
}

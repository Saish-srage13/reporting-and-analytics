<?php

namespace App\Console\Commands;

use App\Kafka\Handler\BudtenderKpiSnapshotHandler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class FlushBudtenderKpiSnapshotBatch extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'budtender-kpi-snapshot:flush-batch';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Manually flush the budtender KPI snapshot batch to database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Flushing Budtender KPI Snapshot Batch');
        $this->newLine();

        $ids = Cache::store('file')->get('budtender_kpi_snapshot_batch_ids', []);

        if (empty($ids)) {
            $this->warn('No batch to flush. Cache is empty.');
            return Command::SUCCESS;
        }

        $this->info('Found batch with ' . count($ids) . ' IDs');
        $this->newLine();

        try {
            // Use reflection to call the private processBatch method
            $handler = new BudtenderKpiSnapshotHandler();
            $reflection = new \ReflectionClass($handler);
            $method = $reflection->getMethod('processBatch');
            $method->setAccessible(true);

            $this->info('Processing batch...');
            $method->invoke($handler);

            $this->newLine();
            $this->info('✓ Batch flushed successfully!');

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Error flushing batch: {$e->getMessage()}");
            $this->error($e->getTraceAsString());
            return Command::FAILURE;
        }
    }
}

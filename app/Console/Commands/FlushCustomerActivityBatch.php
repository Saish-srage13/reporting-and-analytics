<?php

namespace App\Console\Commands;

use App\Kafka\Handler\CustomerActivityHandler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class FlushCustomerActivityBatch extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'customer-activity:flush-batch';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Manually flush the customer activity batch to database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Flushing Customer Activity Batch');
        $this->newLine();

        $ids = Cache::store('redis')->get('customer_activity_batch_ids', []);

        if (empty($ids)) {
            $this->warn('No batch to flush. Cache is empty.');
            return Command::SUCCESS;
        }

        $this->info("Found batch with " . count($ids) . " IDs");
        $this->newLine();

        try {
            // Use reflection to call the private processBatch method
            $handler = new CustomerActivityHandler();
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


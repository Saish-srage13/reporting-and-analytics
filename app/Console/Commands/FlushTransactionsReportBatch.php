<?php

namespace App\Console\Commands;

use App\Kafka\Handler\TransactionsReportHandler;
use Illuminate\Console\Command;

class FlushTransactionsReportBatch extends Command
{
    protected $signature = 'transactions-report:flush-batch';

    protected $description = 'Manually flush the transactions report batch to database';

    public function handle(): int
    {
        $this->info('Flushing Transactions Report Batch');
        $this->newLine();

        $cache = \Illuminate\Support\Facades\Cache::store('file');
        $ids = $cache->get('transactions_report_batch_receipt_ids', []);

        if (empty($ids)) {
            $this->warn('No batch to flush. Cache is empty.');
            return Command::SUCCESS;
        }

        $this->info('Found batch with ' . count($ids) . ' receipt IDs');
        $this->newLine();

        try {
            $handler = new TransactionsReportHandler();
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

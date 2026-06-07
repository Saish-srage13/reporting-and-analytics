<?php

namespace App\Console\Commands;

use App\Models\KafkaDlq;
use App\Services\DlqReplayService;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessDlq extends Command
{
    protected $signature = 'dlq:process 
                            {--limit=100 : Max pending rows to process per run}';

    protected $description = 'Process pending DLQ rows: retry handler up to 3 times (cron), then mark as poison (status=failed)';

    public function __construct(
        private DlqReplayService $replayService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        $rows = KafkaDlq::where('status', 'pending')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($rows->isEmpty()) {
            $this->info('No pending DLQ rows.');
            return Command::SUCCESS;
        }

        $this->info("Processing {$rows->count()} pending DLQ row(s).");

        $processed = 0;
        $reprocessed = 0;
        $poisoned = 0;

        foreach ($rows as $record) {
            $processed++;
            try {
                $this->replayService->replay($record);
                $record->markAsReprocessed('Reprocessed by dlq:process cron');
                $this->appendRetryHistory($record, 'dlq_cron', true, null);
                $reprocessed++;
            } catch (Exception $e) {
                $record->increment('retry_attempts');
                $record->refresh();
                $this->appendRetryHistory($record, 'dlq_cron', false, $e);
                $maxMain = (int) $record->max_retry_attempts;
                $extraAttempts = max(0, $record->retry_attempts - $maxMain);
                if ($extraAttempts >= 3) {
                    $record->update([
                        'status' => 'failed',
                        'reprocess_notes' => 'Marked poison after 3 DLQ cron attempts',
                    ]);
                    $poisoned++;
                    Log::warning('ProcessDlq: Row marked poison', [
                        'dlq_id' => $record->id,
                        'handler_class' => $record->handler_class,
                        'retry_attempts' => $record->retry_attempts,
                    ]);
                }
            }
        }

        $this->info("Done: {$reprocessed} reprocessed, {$poisoned} poisoned.");
        return Command::SUCCESS;
    }

    private function appendRetryHistory(KafkaDlq $record, string $source, bool $success, ?Exception $e): void
    {
        $record->refresh();
        $history = $record->retry_history ?? [];
        $history[] = [
            'source' => $source,
            'success' => $success,
            'timestamp' => now()->toIso8601String(),
            'error_class' => $e ? get_class($e) : null,
            'error_message' => $e?->getMessage(),
        ];
        $record->update(['retry_history' => $history]);
    }
}

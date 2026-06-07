<?php

namespace App\Console\Commands;

use App\Queries\ProductsCatalogReportQueryBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenerateProductsCatalogReport extends Command
{
    protected $signature = 'products-catalog:generate';

    protected $description = 'Generate the full products catalog report using atomic table swap';

    private const TEMP_TABLE = 'products_catalog_temp';

    private const LIVE_TABLE = 'products_catalog';

    private const CHUNK_SIZE = 500;

    private const STIIIZY_DOMAIN_ID = 2;

    public function handle(): int
    {
        $this->info('Starting products catalog report generation...');
        $startTime = microtime(true);

        try {
            $this->ensureConnection();

            $domainIds = $this->getParentDomainIds();

            if ($domainIds->isEmpty()) {
                $this->warn('No parent domains found. Aborting.');
                return Command::SUCCESS;
            }

            $this->info("Found {$domainIds->count()} parent domain(s): " . $domainIds->implode(', '));

            $reportDb = DB::connection('mysql');

            $this->info('Truncated temp table.');

            $totalInserted = 0;

            foreach ($domainIds as $domainId) {
                $domainStart = microtime(true);
                $this->info("Processing domain {$domainId}...");

                $rows = (new ProductsCatalogReportQueryBuilder())
                    ->setDomainId($domainId)
                    ->execute('backoffice_db');
                    
                $totalElapsed = round(microtime(true) - $startTime, 2);

                $count = count($rows);
                $this->info("  Fetched {$count} rows for domain {$domainId}");

                if ($count > 0) {
                    $inserted = $this->insertRows($reportDb, $rows);
                    $totalInserted += $inserted;
                    $this->info("  Inserted {$inserted} rows");
                }

                $elapsed = round(microtime(true) - $domainStart, 2);
                $this->info("  Domain {$domainId} completed in {$elapsed}s");
            }

            $this->info("Total rows written to temp table: {$totalInserted}");

            $this->atomicSwap($reportDb);
            $this->info('Atomic swap completed.');

            $reportDb->table(self::TEMP_TABLE)->truncate();
            $this->info('Truncated temp table (post-swap cleanup).');

            $totalElapsed = round(microtime(true) - $startTime, 2);
            $this->info("Products catalog report generated successfully in {$totalElapsed}s");

            Log::info('ProductsCatalogReport: Generation completed', [
                'total_rows' => $totalInserted,
                'domains' => $domainIds->toArray(),
                'elapsed_seconds' => $totalElapsed,
            ]);

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Error generating products catalog report: ' . $e->getMessage());
            $this->error($e->getTraceAsString());

            Log::error('ProductsCatalogReport: Generation failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }

    private function ensureConnection(): void
    {
        try {
            DB::connection('backoffice_db')->getPdo();
        } catch (\Exception $e) {
            Log::warning('ProductsCatalogReport: Connection lost, reconnecting', [
                'error' => $e->getMessage(),
            ]);
            DB::purge('backoffice_db');
            DB::connection('backoffice_db')->getPdo();
        }
    }

    /**
     * Fetch all root/parent domain IDs (domains where parent_domain_id IS NULL).
     */
    private function getParentDomainIds(): Collection
    {
        return DB::connection('backoffice_db')
            ->table('domains')
            ->where('parent_domain_id', self::STIIIZY_DOMAIN_ID)
            ->orWhere('id', self::STIIIZY_DOMAIN_ID)
            ->whereNull('deleted_at')
            ->pluck('id');
    }

    private function insertRows(\Illuminate\Database\Connection $reportDb, array $rows): int
    {
        $now = now()->utc()->toDateTimeString();
        $inserted = 0;

        $chunks = array_chunk($rows, self::CHUNK_SIZE);

        foreach ($chunks as $chunk) {
            $records = array_map(function ($row) use ($now) {
                $record = (array) $row;
                $record['created_at_utc'] = $now;
                return $record;
            }, $chunk);

            $reportDb->table(self::TEMP_TABLE)->insert($records);
            $inserted += count($records);
        }

        return $inserted;
    }

    /**
     * Atomic rename: live → old, temp → live, old → temp.
     * MySQL RENAME TABLE is atomic and blocks reads for only a brief moment.
     */
    private function atomicSwap(\Illuminate\Database\Connection $reportDb): void
    {
        $old = self::LIVE_TABLE . '_old';

        $reportDb->statement(
            "RENAME TABLE `" . self::LIVE_TABLE . "` TO `{$old}`, "
            . "`" . self::TEMP_TABLE . "` TO `" . self::LIVE_TABLE . "`, "
            . "`{$old}` TO `" . self::TEMP_TABLE . "`"
        );
    }
}

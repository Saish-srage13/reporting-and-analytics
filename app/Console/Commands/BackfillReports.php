<?php

namespace App\Console\Commands;

use App\Models\ProductSoldReport;
use App\Queries\ProductsSoldReportQueryBuilder;
use App\Queries\TransactionsReportQueryBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BackfillReports extends Command
{
    protected $signature = 'reports:backfill
                            {--dry-run : Compare databases and estimate inserts without writing}
                            {--chunk-size=50 : Receipt IDs per progress batch (one query + insert per receipt)}
                            {--for-mentioned-receipts : Backfill only receipt IDs listed in MENTIONED_RECEIPT_IDS}';

    protected $description = 'Backfill missing transactions_report and products_sold_report rows (eligible orders only)';

    /** Must match report query builders. */
    private const MIN_ORDER_DATE = '2024-12-01 00:00:00';

    /** Receipt IDs to repush when using --for-mentioned-receipts. */
    private const MENTIONED_RECEIPT_IDS = [
        57791,57813,57838,58000,58005,58131,58243,58301,58652,58758,59382,59478,59516,59571,59635,59735,60150,60475,60620,60890,60931,60959,61214,61935,62513,62531,62579,62588,62622,63233,63291,63325,63417,63526,63807,64170,64532,64858,65333,65406,65469,65502
    ];

    public function handle(): int
    {
        $reportingConnection = (string) config('database.default');
        $this->info("Reporting DB connection: {$reportingConnection} (database: " . config("database.connections.{$reportingConnection}.database") . ')');
        $this->info('Backoffice DB: backoffice_db (database: ' . config('database.connections.backoffice_db.database') . ')');
        $this->newLine();

        if ($this->option('for-mentioned-receipts')) {
            $receiptIds = array_values(array_unique(array_map('intval', self::MENTIONED_RECEIPT_IDS)));
            sort($receiptIds);

            $this->info('Using MENTIONED_RECEIPT_IDS (--for-mentioned-receipts). Skipping missing-receipt comparison.');
            $this->newLine();

            if ($receiptIds === []) {
                $this->info('No receipt IDs in MENTIONED_RECEIPT_IDS. Nothing to backfill.');

                return Command::SUCCESS;
            }

            $transactionsReceiptIds = $receiptIds;
            $productsSoldReceiptIds = $receiptIds;
        } else {
            $this->info('Finding eligible receipt IDs missing from the reporting database...');
            $this->line('Eligible = receipt + order passing report SQL filters (date, address, customer country_code=1, domain is_pos=1)');
            $this->newLine();

            $missing = $this->findMissingReceiptIds();

            $this->line('All backoffice receipt payloads: ' . $missing['source_count']);
            $this->line('Eligible for report queries: ' . $missing['eligible_count']);
            $this->line('Ineligible (order before min date or no order): ' . $missing['ineligible_count']);
            $this->line('In transactions_report (eligible only): ' . $missing['transactions_count']);
            $this->line('In products_sold_report (eligible only): ' . $missing['products_sold_count']);
            $this->line('Missing from transactions_report only: ' . count($missing['missing_transactions_only']));
            $this->line('Missing from products_sold_report only: ' . count($missing['missing_products_sold_only']));
            $this->line('Missing from both: ' . count($missing['missing_both']));
            $this->newLine();

            $receiptIds = $missing['to_backfill'];

            if ($receiptIds === []) {
                $this->info('No eligible missing receipt IDs. Nothing to backfill.');

                return Command::SUCCESS;
            }

            $transactionsReceiptIds = array_values(array_unique([
                ...$missing['missing_both'],
                ...$missing['missing_transactions_only'],
            ]));
            sort($transactionsReceiptIds);

            $productsSoldReceiptIds = array_values(array_unique([
                ...$missing['missing_both'],
                ...$missing['missing_products_sold_only'],
            ]));
            sort($productsSoldReceiptIds);
        }

        $chunkSize = max(1, (int) $this->option('chunk-size'));

        $this->info('Eligible receipt IDs to backfill (union): ' . count($receiptIds));
        $this->line('  → transactions_report: ' . count($transactionsReceiptIds) . ' receipt(s)');
        $this->line('  → products_sold_report: ' . count($productsSoldReceiptIds) . ' receipt(s)');
        $this->line("  → progress batch size: {$chunkSize} (1 backoffice query + insert per receipt)");
        $this->line('  → backoffice queries (approx): ' . (count($transactionsReceiptIds) + count($productsSoldReceiptIds)) . ' total across both tables');

        if (count($receiptIds) <= 10) {
            $this->line('Receipt IDs: ' . implode(', ', $receiptIds));
        } else {
            $sorted = $receiptIds;
            sort($sorted);
            $this->line("Receipt ID range: {$sorted[0]} – {$sorted[array_key_last($sorted)]}");
        }

        $this->newLine();

        if ($this->option('dry-run')) {
            return $this->runDryRun($transactionsReceiptIds, $productsSoldReceiptIds);
        }

        $totalInserted = 0;
        $totalQueryRows = 0;
        $totalSkipped = 0;
        $totalNoRowReceipts = 0;

        try {
            $this->ensureBackofficeConnection();

            $txStats = $this->backfillTransactionsReport($transactionsReceiptIds, $chunkSize);
            $totalInserted += $txStats['inserted'];
            $totalQueryRows += $txStats['query_rows'];
            $totalSkipped += $txStats['skipped'];
            $totalNoRowReceipts += $txStats['no_row_receipts'];

            $psStats = $this->backfillProductsSoldReport($productsSoldReceiptIds, $chunkSize);
            $totalInserted += $psStats['inserted'];
            $totalQueryRows += $psStats['query_rows'];
            $totalSkipped += $psStats['skipped'];
            $totalNoRowReceipts += $psStats['no_row_receipts'];

            $this->newLine();

            if ($totalInserted === 0 && $totalSkipped > 0) {
                $this->warn('Backfill finished: 0 new rows inserted; existing rows were skipped (already in reporting DB).');

                return Command::SUCCESS;
            }

            if ($totalInserted === 0 && $totalQueryRows > 0) {
                $this->error('Backfill finished but inserted 0 rows while queries returned data. Check DB connection and table schema.');

                return Command::FAILURE;
            }

            if ($totalInserted === 0 && $totalNoRowReceipts > 0 && $totalQueryRows === 0) {
                $this->error("Backfill finished but {$totalNoRowReceipts} eligible receipt(s) returned 0 rows from the report query. Nothing was written.");

                return Command::FAILURE;
            }

            if ($totalInserted === 0) {
                $this->error('Backfill finished but nothing was inserted.');

                return Command::FAILURE;
            }

            $this->info("Backfill finished. Inserted: {$totalInserted}, query rows: {$totalQueryRows}, skipped: {$totalSkipped}.");

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->newLine();
            $this->error('Backfill failed: ' . $e->getMessage());
            $this->comment('See storage/logs/laravel.log for the full error.');

            return Command::FAILURE;
        }
    }

    /**
     * @param list<int> $receiptIds
     * @return array{inserted: int, query_rows: int, no_row_receipts: int, skipped: int}
     */
    private function backfillTransactionsReport(array $receiptIds, int $chunkSize): array
    {
        return $this->backfillReceipts(
            'transactions_report',
            $receiptIds,
            $chunkSize,
            fn (int $receiptId) => (new TransactionsReportQueryBuilder())
                ->setReceiptId($receiptId)
                ->setOrderId(null)
                ->execute('backoffice_db'),
            fn (Collection $rows) => $this->insertTransactionsReportRows($rows)
        );
    }

    /**
     * @param list<int> $receiptIds
     * @return array{inserted: int, query_rows: int, no_row_receipts: int, skipped: int}
     */
    private function backfillProductsSoldReport(array $receiptIds, int $chunkSize): array
    {
        return $this->backfillReceipts(
            'products_sold_report',
            $receiptIds,
            $chunkSize,
            fn (int $receiptId) => (new ProductsSoldReportQueryBuilder())
                ->setReceiptId($receiptId)
                ->setOrderId(null)
                ->execute('backoffice_db'),
            fn (Collection $rows) => $this->insertProductsSoldReportRows($rows)
        );
    }

    /**
     * @param list<int> $receiptIds
     * @param callable(int): array<int, object> $runQuery
     * @param callable(Collection<int, array<string, mixed>>): array{inserted: int, skipped: int} $insertRows
     * @return array{inserted: int, query_rows: int, no_row_receipts: int, skipped: int}
     */
    private function backfillReceipts(
        string $label,
        array $receiptIds,
        int $chunkSize,
        callable $runQuery,
        callable $insertRows
    ): array {
        $empty = ['inserted' => 0, 'query_rows' => 0, 'no_row_receipts' => 0, 'skipped' => 0];

        if ($receiptIds === []) {
            $this->line("{$label}: nothing to backfill.");

            return $empty;
        }

        $chunks = array_chunk($receiptIds, $chunkSize);
        $this->info("{$label}: " . count($receiptIds) . ' receipt(s), ' . count($chunks) . ' batch(es)');

        $totals = $empty;

        $bar = $this->output->createProgressBar(count($receiptIds));
        $bar->setFormat(" %current%/%max% [%bar%] %percent:3s%% — {$label} | %message%");
        $bar->setMessage('inserted: 0, empty queries: 0');
        $bar->start();

        foreach ($chunks as $chunk) {
            foreach ($chunk as $receiptId) {
                $rows = $runQuery($receiptId);

                if ($rows === []) {
                    $totals['no_row_receipts']++;
                    $bar->advance();
                    continue;
                }

                $records = collect($rows)->map(fn ($row) => (array) $row);
                $totals['query_rows'] += $records->count();

                $stats = $insertRows($records);
                $totals['inserted'] += $stats['inserted'];
                $totals['skipped'] += $stats['skipped'];
                $bar->setMessage("inserted: {$totals['inserted']}, empty queries: {$totals['no_row_receipts']}");
                $bar->advance();
            }
        }

        $bar->finish();
        $this->newLine();
        $this->line("{$label} totals — inserted: {$totals['inserted']}, query rows: {$totals['query_rows']}, receipts with 0 query rows: {$totals['no_row_receipts']}, skipped duplicates: {$totals['skipped']}");

        $distinctReceipts = DB::table($label)
            ->whereNotNull('receipt_id')
            ->distinct()
            ->count('receipt_id');
        $this->line("{$label} distinct receipt_id count in DB now: {$distinctReceipts}");
        $this->newLine();

        return $totals;
    }

    /**
     * @param Collection<int, array<string, mixed>> $chunk
     * @return array{inserted: int, skipped: int}
     */
    private function insertTransactionsReportRows(Collection $chunk): array
    {
        if ($chunk->isEmpty()) {
            return ['inserted' => 0, 'skipped' => 0];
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

        $inserted = 0;

        if ($uniqueChunk->isNotEmpty()) {
            $inserted = $this->insertOrIgnoreInto('transactions_report', $uniqueChunk->toArray());
        }

        return [
            'inserted' => $inserted,
            'skipped' => $chunk->count() - $inserted,
        ];
    }

    /**
     * @param Collection<int, array<string, mixed>> $chunk
     * @return array{inserted: int, skipped: int}
     */
    private function insertProductsSoldReportRows(Collection $chunk): array
    {
        if ($chunk->isEmpty()) {
            return ['inserted' => 0, 'skipped' => 0];
        }

        $receiptIds = $chunk->pluck('receipt_id')->filter()->unique()->values();
        $existing = ProductSoldReport::query()
            ->whereIn('receipt_id', $receiptIds)
            ->get()
            ->keyBy(fn (ProductSoldReport $r) => $this->productsSoldRecordKey($r->getAttributes()))
            ->toArray();

        $uniqueChunk = $chunk->reject(fn ($record) => isset($existing[$this->productsSoldRecordKey($record)]));

        $now = now()->toDateTimeString();
        $uniqueChunk = $uniqueChunk->map(function ($record) use ($now) {
            $record['created_at'] = $now;

            return $record;
        });

        $inserted = 0;

        if ($uniqueChunk->isNotEmpty()) {
            $inserted = $this->insertOrIgnoreInto('products_sold_report', $uniqueChunk->toArray());
        }

        return [
            'inserted' => $inserted,
            'skipped' => $chunk->count() - $inserted,
        ];
    }

    /**
     * @param list<array<string, mixed>> $records
     */
    private function insertOrIgnoreInto(string $table, array $records): int
    {
        try {
            $inserted = DB::table($table)->insertOrIgnore($records);

            return is_int($inserted) ? $inserted : 0;
        } catch (\BadMethodCallException $e) {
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

            $sql = 'INSERT IGNORE INTO ' . $table . ' (' . implode(',', $columns) . ') VALUES ' . implode(',', $values);
            DB::statement($sql, $bindings);

            return count($records);
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() != 23000 && !str_contains($e->getMessage(), 'Duplicate entry')) {
                throw $e;
            }

            Log::warning("BackfillReports: duplicate key on {$table}, inserting row by row", [
                'error' => $e->getMessage(),
                'count' => count($records),
            ]);

            $inserted = 0;

            foreach ($records as $record) {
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

            return $inserted;
        }
    }

    /**
     * @param array<string, mixed> $record
     */
    private function productsSoldRecordKey(array $record): string
    {
        return sprintf(
            '%s_%s_%s_%s',
            $record['order_id'] ?? '',
            $record['receipt_id'] ?? '',
            $record['product_id'] ?? '',
            $record['package_tag'] ?? ''
        );
    }

    private function ensureBackofficeConnection(): void
    {
        try {
            DB::connection('backoffice_db')->getPdo();
        } catch (\Exception $e) {
            Log::warning('BackfillReports: backoffice_db connection lost, reconnecting', [
                'error' => $e->getMessage(),
            ]);
            DB::purge('backoffice_db');
            DB::connection('backoffice_db')->getPdo();
        }
    }

    /**
     * @return array{
     *   source_count: int,
     *   eligible_count: int,
     *   ineligible_count: int,
     *   transactions_count: int,
     *   products_sold_count: int,
     *   missing_transactions_only: list<int>,
     *   missing_products_sold_only: list<int>,
     *   missing_both: list<int>,
     *   to_backfill: list<int>
     * }
     */
    private function findMissingReceiptIds(): array
    {
        $sourceReceiptIds = DB::connection('backoffice_db')
            ->table('order_receipt_payloads')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $eligibleReceiptIds = $this->eligibleReceiptIdsFromBackoffice();

        $eligibleSet = array_fill_keys($eligibleReceiptIds, true);

        $inTransactions = $this->distinctReceiptIds('transactions_report');
        $inProductsSold = $this->distinctReceiptIds('products_sold_report');

        $missingTransactionsOnly = [];
        $missingProductsSoldOnly = [];
        $missingBoth = [];

        foreach ($eligibleReceiptIds as $receiptId) {
            $inTx = isset($inTransactions[$receiptId]);
            $inPs = isset($inProductsSold[$receiptId]);

            if (!$inTx && !$inPs) {
                $missingBoth[] = $receiptId;
            } elseif (!$inTx) {
                $missingTransactionsOnly[] = $receiptId;
            } elseif (!$inPs) {
                $missingProductsSoldOnly[] = $receiptId;
            }
        }

        $toBackfill = array_values(array_unique([
            ...$missingBoth,
            ...$missingTransactionsOnly,
            ...$missingProductsSoldOnly,
        ]));
        sort($toBackfill);

        return [
            'source_count' => count($sourceReceiptIds),
            'eligible_count' => count($eligibleReceiptIds),
            'ineligible_count' => count($sourceReceiptIds) - count($eligibleReceiptIds),
            'transactions_count' => count(array_intersect_key($inTransactions, $eligibleSet)),
            'products_sold_count' => count(array_intersect_key($inProductsSold, $eligibleSet)),
            'missing_transactions_only' => $missingTransactionsOnly,
            'missing_products_sold_only' => $missingProductsSoldOnly,
            'missing_both' => $missingBoth,
            'to_backfill' => $toBackfill,
        ];
    }

    /**
     * Same order/receipt gates as TransactionsReportQueryBuilder / ProductsSoldReportQueryBuilder base SQL.
     *
     * @return list<int>
     */
    private function eligibleReceiptIdsFromBackoffice(): array
    {
        return DB::connection('backoffice_db')
            ->table('order_receipt_payloads as orp')
            ->join('oc_order as o', 'o.order_id', '=', 'orp.order_id')
            ->join('oc_address as a', 'a.address_id', '=', 'o.address_id')
            ->join('oc_customer as c', function ($join) {
                $join->on('c.customer_id', '=', 'o.customer_id')
                    ->where('c.country_code', '=', 1);
            })
            ->join('domains as dpos', function ($join) {
                $join->on('dpos.id', '=', 'o.domain_id')
                    ->where('dpos.is_pos', '=', 1);
            })
            ->where('o.date_added', '>=', self::MIN_ORDER_DATE)
            ->pluck('orp.id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int, true>
     */
    private function distinctReceiptIds(string $table): array
    {
        return DB::table($table)
            ->whereNotNull('receipt_id')
            ->distinct()
            ->pluck('receipt_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();
    }

    /**
     * @param list<int> $transactionsReceiptIds
     * @param list<int> $productsSoldReceiptIds
     */
    private function runDryRun(array $transactionsReceiptIds, array $productsSoldReceiptIds): int
    {
        $this->warn('DRY RUN — no data will be written.');
        $this->newLine();

        $transactionRows = $this->countQueryRows(
            $transactionsReceiptIds,
            'Estimating transactions_report rows',
            fn (int $receiptId) => (new TransactionsReportQueryBuilder())
                ->setReceiptId($receiptId)
                ->setOrderId(null)
                ->execute('backoffice_db')
        );

        $productsSoldRows = $this->countQueryRows(
            $productsSoldReceiptIds,
            'Estimating products_sold_report rows',
            fn (int $receiptId) => (new ProductsSoldReportQueryBuilder())
                ->setReceiptId($receiptId)
                ->setOrderId(null)
                ->execute('backoffice_db')
        );

        $this->newLine();
        $this->info('Dry run summary');
        $this->table(
            ['Table', 'Receipt IDs', 'Rows from query (would attempt insert)'],
            [
                ['transactions_report', count($transactionsReceiptIds), $transactionRows],
                ['products_sold_report', count($productsSoldReceiptIds), $productsSoldRows],
            ]
        );
        $this->newLine();
        $this->comment('Backfill skips rows that already exist; actual inserts may be lower.');

        return Command::SUCCESS;
    }

    /**
     * @param list<int> $receiptIds
     * @param callable(int): array $runQuery
     */
    private function countQueryRows(array $receiptIds, string $label, callable $runQuery): int
    {
        if ($receiptIds === []) {
            $this->line("{$label}: 0 receipt(s), 0 row(s)");

            return 0;
        }

        $totalRows = 0;
        $bar = $this->output->createProgressBar(count($receiptIds));
        $bar->setFormat("{$label}: %current%/%max% [%bar%] %percent:3s%%");
        $bar->start();

        foreach ($receiptIds as $receiptId) {
            $totalRows += count($runQuery($receiptId));
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->line("  → {$totalRows} row(s) across " . count($receiptIds) . ' receipt(s)');

        return $totalRows;
    }
}

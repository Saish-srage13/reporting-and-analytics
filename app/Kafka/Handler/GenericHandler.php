<?php

namespace App\Kafka\Handler;

use App\Kafka\DataObject\GenericMessage;
use App\Kafka\Handler\BudtenderKpiSnapshotHandler;
use App\Kafka\Handler\BudtenderOrderKpiHandler;
use App\Kafka\Handler\CustomerActivityHandler;
use App\Kafka\Handler\DrawersReportHandler;
use App\Kafka\Handler\LoyaltyReportHandler;
use App\Kafka\Handler\OcOrderHandler;
use App\Kafka\Handler\ProductsSoldReportHandler;
use App\Kafka\Handler\StockMovementHandler;
use App\Kafka\Handler\TransactionsReportHandler;
use Exception;
use Illuminate\Support\Facades\Log;
use Junges\Kafka\Contracts\ConsumerMessage;

class GenericHandler
{
    /**
     * Mapping of table names to their handler classes.
     * Each table can have a single handler (string) or multiple handlers (array of class strings).
     *
     * @var array<string, string|array<string>>
     */
    private const HANDLER_MAP = [
        'customer_queue_history' => CustomerActivityHandler::class,
        'customer_wallet_logs' => LoyaltyReportHandler::class,
        'oc_order' => OcOrderHandler::class,
        'order_receipt_payloads' => [
            TransactionsReportHandler::class,
            ProductsSoldReportHandler::class,
        ],
        'budtender_kpi_snapshots' => BudtenderKpiSnapshotHandler::class,
        'budtender_order_kpi' => BudtenderOrderKpiHandler::class,
        'register_activity_log' => DrawersReportHandler::class,
        'stock_movements' => StockMovementHandler::class,
    ];

    public function __invoke(ConsumerMessage $message)
    {
        try {
            $message = new GenericMessage($message);
            $event = $message->getEvent();

            // Get table name from event or from source.table in the message data
            $tableName = $this->getTableName($message, $event);

            Log::info('GenericHandler: Processing message', [
                'topic' => $message->getTopicName(),
                'partition' => $message->getPartition(),
                'offset' => $message->getOffset(),
                'event' => $event,
                'table' => $tableName,
            ]);

            if (!$tableName) {
                $data = $message->getData();
                Log::warning('Kafka message received without event or source.table field', [
                    'topic' => $message->getTopicName(),
                    'partition' => $message->getPartition(),
                    'offset' => $message->getOffset(),
                    'event' => $event,
                    'data_keys' => array_keys($data),
                    '__source_table' => $data['__source_table'] ?? null,
                ]);
                return;
            }

            if (!isset(self::HANDLER_MAP[$tableName])) {
                Log::error('No handler registered for table', [
                    'table' => $tableName,
                    'available_tables' => array_keys(self::HANDLER_MAP),
                ]);
                throw new Exception('No action registered for this event/table: ' . $tableName);
            }

            $handlers = $this->normalizeHandlers(self::HANDLER_MAP[$tableName]);

            Log::info('GenericHandler: Routing to handlers', [
                'table' => $tableName,
                'handlers' => $handlers,
            ]);

            $lastException = null;
            foreach ($handlers as $className) {
                try {
                    resolve($className)->handle($message);
                } catch (\Exception $e) {
                    Log::error('GenericHandler: Handler failed (continuing to next handler)', [
                        'handler' => $className,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                        'topic' => $message->getTopicName(),
                        'partition' => $message->getPartition(),
                        'offset' => $message->getOffset(),
                    ]);
                    $lastException = $e;
                }
            }

            if ($lastException !== null) {
                throw $lastException;
            }

            Log::info('GenericHandler: Message processed successfully', [
                'table' => $tableName,
                'offset' => $message->getOffset(),
            ]);
        } catch (\Exception $e) {
            Log::error('GenericHandler: Error processing message', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'topic' => $message->getTopicName() ?? 'unknown',
                'partition' => $message->getPartition() ?? 'unknown',
                'offset' => $message->getOffset() ?? 'unknown',
            ]);
            throw $e;
        }
    }

    /**
     * Extract table name from message.
     * First tries to get from source.table or __source_table field, then falls back to event name.
     *
     * @param GenericMessage $message
     * @param string|null $event
     * @return string|null
     */
    private function getTableName(GenericMessage $message, ?string $event): ?string
    {
        $data = $message->getData();
        
        // getData() now returns the payload for Debezium messages, so __source_table should be directly accessible
        // Try to get from __source_table (Debezium unwrapped format)
        if (isset($data['__source_table'])) {
            return $data['__source_table'];
        }

        // Try to get from source.table (Debezium nested format)
        if (isset($data['source']['table'])) {
            return $data['source']['table'];
        }

        // If no event, we can't determine table name
        if (!$event) {
            return null;
        }

        // Fallback: use event name as table name if it matches known tables directly
        // (This is mainly for non-Debezium messages or edge cases)
        if (isset(self::HANDLER_MAP[$event])) {
            return $event;
        }

        // Return event name as-is (caller will validate against HANDLER_MAP)
        return $event;
    }

    /**
     * Normalize handler map value to array of handler class strings.
     *
     * @param string|array<string> $handlers
     * @return array<string>
     */
    private function normalizeHandlers(string|array $handlers): array
    {
        return is_array($handlers) ? $handlers : [$handlers];
    }
}


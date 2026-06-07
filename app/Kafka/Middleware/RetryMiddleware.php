<?php

namespace App\Kafka\Middleware;

use App\Kafka\DataObject\GenericMessage;
use App\Kafka\Handler\CustomerActivityHandler;
use App\Kafka\Handler\DrawersReportHandler;
use App\Kafka\Handler\GenericHandler;
use App\Kafka\Handler\LoyaltyReportHandler;
use App\Kafka\Handler\OcOrderHandler;
use App\Kafka\Handler\ProductsSoldReportHandler;
use App\Kafka\Handler\StockMovementHandler;
use App\Kafka\Handler\TransactionsReportHandler;
use App\Services\DeadLetterQueueService;
use Exception;
use Illuminate\Support\Facades\Log;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Contracts\MessageConsumer;

class RetryMiddleware
{
    private $handler;
    private DeadLetterQueueService $dlqService;
    private array $retryConfig;
    private bool $enabled;

    public function __construct(callable $handler, ?DeadLetterQueueService $dlqService = null)
    {
        $this->handler = $handler;
        $this->dlqService = $dlqService ?? app(DeadLetterQueueService::class);
        
        $appDlqConfig = config('kafka.application_dlq', []);
        $this->enabled = $appDlqConfig['enabled'] ?? true;
        $this->retryConfig = $appDlqConfig['retry'] ?? [];
    }

    /**
     * Invoke the handler with retry logic and manual offset commit
     *
     * @param ConsumerMessage $message
     * @param MessageConsumer|null $messageConsumer For manual offset commits
     * @return void
     */
    public function __invoke(ConsumerMessage $message, ?MessageConsumer $messageConsumer = null): void
    {
        if (!$this->enabled) {
            // If retry is disabled, just call the handler directly
            try {
                if ($this->handlerAcceptsMessageConsumer()) {
                    ($this->handler)($message, $messageConsumer);
                } else {
                    ($this->handler)($message);
                }
                // Commit on success
                $this->commitOffset($messageConsumer, $message);
            } catch (Exception $e) {
                // On failure, send to DLQ immediately (no retries)
                try {
                    $genericMessage = null;
                    try {
                        $genericMessage = new GenericMessage($message);
                    } catch (Exception $genericException) {
                        // Use raw message if GenericMessage creation fails
                    }
                    
                    $messageForDlq = $genericMessage ?? $message;
                    $extractedData = $genericMessage ? $this->extractDataForDlq($genericMessage) : null;
                    
                    $this->dlqService->handleFailedMessage(
                        message: $messageForDlq,
                        exception: $e,
                        handlerClass: $this->extractHandlerClass($e),
                        retryAttempts: 0,
                        maxRetryAttempts: 0,
                        retryHistory: null,
                        extractedData: $extractedData
                    );
                    
                    // Commit offset after DLQ
                    $this->commitOffset($messageConsumer, $message);
                } catch (Exception $dlqException) {
                    Log::error('RetryMiddleware: Failed to send to DLQ (retry disabled)', [
                        'error' => $dlqException->getMessage(),
                    ]);
                    // Still commit to prevent infinite reprocessing
                    $this->commitOffset($messageConsumer, $message);
                }
            }
            return;
        }

        $maxAttempts = $this->retryConfig['max_attempts'] ?? 3;
        $attempt = 1;
        $retryHistory = [];
        $lastException = null;
        $handlerClass = null;

        while ($attempt <= $maxAttempts) {
            try {
                // Call the wrapped handler (pass MessageConsumer if handler supports it)
                if ($this->handlerAcceptsMessageConsumer()) {
                    ($this->handler)($message, $messageConsumer);
                } else {
                    ($this->handler)($message);
                }

                // Success! Commit offset manually
                $this->commitOffset($messageConsumer, $message);
                
                // Log if it was a retry
                if ($attempt > 1) {
                    Log::info('RetryMiddleware: Message processed successfully after retry', [
                        'topic' => $message->getTopicName(),
                        'partition' => $message->getPartition(),
                        'offset' => $message->getOffset(),
                        'attempt' => $attempt,
                        'total_attempts' => $attempt,
                    ]);
                }

                // Success - return
                return;

            } catch (Exception $e) {
                $lastException = $e;
                
                // Try to extract handler class from exception trace
                if (!$handlerClass) {
                    $handlerClass = $this->extractHandlerClass($e);
                }

                // Record retry attempt
                $retryHistory[] = [
                    'attempt' => $attempt,
                    'timestamp' => now()->toIso8601String(),
                    'error_class' => get_class($e),
                    'error_message' => $e->getMessage(),
                ];

                Log::warning('RetryMiddleware: Handler failed', [
                    'topic' => $message->getTopicName(),
                    'partition' => $message->getPartition(),
                    'offset' => $message->getOffset(),
                    'attempt' => $attempt,
                    'max_attempts' => $maxAttempts,
                    'error' => $e->getMessage(),
                    'handler_class' => $handlerClass,
                ]);

                // If this was the last attempt, send to DLQ
                if ($attempt >= $maxAttempts) {
                    Log::error('RetryMiddleware: Max retry attempts reached, sending to DLQ', [
                        'topic' => $message->getTopicName(),
                        'partition' => $message->getPartition(),
                        'offset' => $message->getOffset(),
                        'total_attempts' => $attempt,
                        'handler_class' => $handlerClass,
                    ]);

                    // Send to DLQ (store in DB + publish to topic)
                    try {
                        // Try to create GenericMessage for better data extraction
                        $genericMessage = null;
                        try {
                            $genericMessage = new GenericMessage($message);
                        } catch (Exception $genericException) {
                            // If GenericMessage creation fails, use raw message
                            Log::debug('RetryMiddleware: Could not create GenericMessage, using raw message');
                        }

                        $messageForDlq = $genericMessage ?? $message;
                        $extractedData = $genericMessage ? $this->extractDataForDlq($genericMessage) : null;

                        $this->dlqService->handleFailedMessage(
                            message: $messageForDlq,
                            exception: $e,
                            handlerClass: $handlerClass,
                            retryAttempts: $attempt,
                            maxRetryAttempts: $maxAttempts,
                            retryHistory: $retryHistory,
                            extractedData: $extractedData
                        );

                        Log::info('RetryMiddleware: Message sent to DLQ successfully', [
                            'topic' => $message->getTopicName(),
                            'offset' => $message->getOffset(),
                        ]);
                    } catch (Exception $dlqException) {
                        // Even if DLQ fails, we should log but still commit offset
                        // This prevents infinite reprocessing
                        Log::error('RetryMiddleware: Failed to send message to DLQ', [
                            'topic' => $message->getTopicName(),
                            'offset' => $message->getOffset(),
                            'dlq_error' => $dlqException->getMessage(),
                            'original_error' => $e->getMessage(),
                        ]);
                    }

                    // Commit offset even after DLQ (message is stored in DLQ for review)
                    // This prevents infinite reprocessing of the same failed message
                    $this->commitOffset($messageConsumer, $message);
                    
                    Log::info('RetryMiddleware: Offset committed after DLQ', [
                        'topic' => $message->getTopicName(),
                        'offset' => $message->getOffset(),
                    ]);

                    // Return without throwing - message is in DLQ
                    return;
                }

                // Calculate delay for next retry
                $delayMs = $this->calculateDelay($attempt);
                
                Log::info('RetryMiddleware: Waiting before retry', [
                    'topic' => $message->getTopicName(),
                    'offset' => $message->getOffset(),
                    'attempt' => $attempt,
                    'next_attempt' => $attempt + 1,
                    'delay_ms' => $delayMs,
                ]);

                // Wait before retrying
                usleep($delayMs * 1000); // Convert ms to microseconds

                $attempt++;
            }
        }
    }

    /**
     * Calculate delay for retry using exponential backoff
     *
     * @param int $attempt Current attempt number (1-based)
     * @return int Delay in milliseconds
     */
    protected function calculateDelay(int $attempt): int
    {
        $initialDelay = $this->retryConfig['initial_delay_ms'] ?? 1000;
        $maxDelay = $this->retryConfig['max_delay_ms'] ?? 30000;
        $multiplier = $this->retryConfig['multiplier'] ?? 2.0;
        $useJitter = $this->retryConfig['jitter'] ?? true;

        // Exponential backoff: initialDelay * (multiplier ^ (attempt - 1))
        // For attempt 1: initialDelay * (multiplier ^ 0) = initialDelay
        // For attempt 2: initialDelay * (multiplier ^ 1) = initialDelay * multiplier
        // For attempt 3: initialDelay * (multiplier ^ 2) = initialDelay * multiplier^2
        $delay = $initialDelay * pow($multiplier, $attempt - 1);

        // Cap at max delay
        $delay = min($delay, $maxDelay);

        // Add jitter (randomness) to prevent thundering herd
        if ($useJitter) {
            // Add ±20% jitter
            $jitterRange = $delay * 0.2;
            $jitter = (rand(0, (int)($jitterRange * 2000)) - (int)($jitterRange * 1000)) / 1000;
            $delay = max(0, $delay + $jitter);
        }

        return (int) $delay;
    }

    /**
     * Extract handler class from exception trace
     *
     * @param Exception $exception
     * @return string|null
     */
    protected function extractHandlerClass(Exception $exception): ?string
    {
        $trace = $exception->getTraceAsString();
        $traceArray = $exception->getTrace();
        
        // Known handler classes
        $knownHandlers = [
            CustomerActivityHandler::class,
            LoyaltyReportHandler::class,
            OcOrderHandler::class,
            TransactionsReportHandler::class,
            ProductsSoldReportHandler::class,
            DrawersReportHandler::class,
            StockMovementHandler::class,
            GenericHandler::class,
        ];

        // First, check the trace array for handler classes
        foreach ($traceArray as $frame) {
            if (isset($frame['class'])) {
                $className = $frame['class'];
                if (in_array($className, $knownHandlers)) {
                    return $className;
                }
            }
        }

        // Fallback: search in trace string
        foreach ($knownHandlers as $handlerClass) {
            $shortName = class_basename($handlerClass);
            if (strpos($trace, $shortName) !== false) {
                return $handlerClass;
            }
        }

        // If we can't find a specific handler, check if it's from GenericHandler
        if (strpos($trace, 'GenericHandler') !== false) {
            return GenericHandler::class;
        }

        return null;
    }

    /**
     * Extract useful data from GenericMessage for DLQ storage
     *
     * @param GenericMessage $message
     * @return array|null
     */
    protected function extractDataForDlq(GenericMessage $message): ?array
    {
        try {
            $data = $message->getData();
            $event = $message->getEvent();

            return [
                'event' => $event,
                'table_name' => $data['__source_table'] ?? $data['source']['table'] ?? null,
                'operation' => $data['op'] ?? null,
                'data_keys' => array_keys($data),
            ];
        } catch (Exception $e) {
            Log::debug('RetryMiddleware: Could not extract data for DLQ', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Check if handler accepts MessageConsumer as second parameter
     *
     * @return bool
     */
    protected function handlerAcceptsMessageConsumer(): bool
    {
        if (is_array($this->handler)) {
            $reflection = new \ReflectionMethod($this->handler[0], $this->handler[1]);
        } elseif (is_object($this->handler) && method_exists($this->handler, '__invoke')) {
            $reflection = new \ReflectionMethod($this->handler, '__invoke');
        } else {
            return false;
        }

        $parameters = $reflection->getParameters();
        return count($parameters) >= 2;
    }

    /**
     * Manually commit offset after successful processing or DLQ
     * Following Laravel Kafka documentation: https://laravelkafka.com/docs/v2.9/advanced-usage/manual-commit
     *
     * @param MessageConsumer|null $messageConsumer
     * @param ConsumerMessage $message
     * @return void
     */
    protected function commitOffset(?MessageConsumer $messageConsumer, ConsumerMessage $message): void
    {
        if (!$messageConsumer) {
            // If no MessageConsumer provided, log warning but continue
            // This might happen if auto-commit is still enabled
            Log::debug('RetryMiddleware: No MessageConsumer provided for manual commit', [
                'topic' => $message->getTopicName(),
                'offset' => $message->getOffset(),
            ]);
            return;
        }

        try {
            // Commit specific message offset (following Laravel Kafka docs)
            // This is more precise than committing all offsets
            $messageConsumer->commit($message);
            
            Log::debug('RetryMiddleware: Offset committed manually', [
                'topic' => $message->getTopicName(),
                'partition' => $message->getPartition(),
                'offset' => $message->getOffset(),
            ]);
        } catch (Exception $e) {
            // Log error but don't throw - we've already processed the message
            Log::error('RetryMiddleware: Failed to commit offset', [
                'topic' => $message->getTopicName(),
                'offset' => $message->getOffset(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}

<?php

namespace App\Kafka\Handler;

use App\Kafka\DataObject\GenericMessage;
use App\Kafka\DataObject\OcOrderDataObject;
use Illuminate\Support\Facades\Log;

class OcOrderHandler
{
    public function handle(GenericMessage $message): void
    {
        try {
            $dataObject = new OcOrderDataObject($message);
            $orderId = $dataObject->getOrderId();
            $operation = $dataObject->getOperation();

            if (!$orderId) {
                Log::warning('OcOrderHandler: Missing order_id', [
                    'data_keys' => array_keys($dataObject->getData()),
                    'operation' => $operation,
                ]);
                return;
            }

            Log::info('OcOrderHandler: Processing message', [
                'order_id' => $orderId,
                'operation' => $operation,
                'table' => $dataObject->getTableName(),
                'offset' => $message->getOffset(),
            ]);

            // TODO: Implement your processing logic here
            // Example: Process the order change
            
        } catch (\Exception $e) {
            Log::error('OcOrderHandler: Error processing message', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }
}


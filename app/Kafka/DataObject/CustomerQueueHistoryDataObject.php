<?php

namespace App\Kafka\DataObject;

class CustomerQueueHistoryDataObject extends BaseDataObject
{
    /**
     * Get the id from the customer_queue_history table.
     *
     * @return int|null
     */
    public function getCustomerQueueHistoryId(): ?int
    {
        $data = $this->message->getData();
        
        return $data['id'] ?? null;
    }
}


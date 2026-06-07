<?php

namespace App\Kafka\DataObject;

class OcOrderDataObject extends BaseDataObject
{
    /**
     * Get the order_id from the message.
     *
     * @return int|null
     */
    public function getOrderId(): ?int
    {
        $data = $this->message->getData();
        
        return $data['order_id'] ?? null;
    }
}


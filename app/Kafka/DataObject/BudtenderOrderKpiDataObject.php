<?php

namespace App\Kafka\DataObject;

class BudtenderOrderKpiDataObject extends BaseDataObject
{
    /**
     * Get the id from the budtender_order_kpi table.
     *
     * @return int|null
     */
    public function getBudtenderOrderKpiId(): ?int
    {
        $data = $this->message->getData();

        return $data['id'] ?? null;
    }

    /**
     * Get the order_id from the budtender_order_kpi table.
     *
     * @return int|null
     */
    public function getOrderId(): ?int
    {
        $data = $this->message->getData();

        return $data['order_id'] ?? null;
    }
}

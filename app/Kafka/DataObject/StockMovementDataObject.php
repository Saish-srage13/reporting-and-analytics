<?php

namespace App\Kafka\DataObject;

/**
 * Data object for stock_movements CDC messages.
 *
 * Table: stock_movements
 * Primary key: id
 */
class StockMovementDataObject extends BaseDataObject
{
    /**
     * Get the stock movement id (id from stock_movements table).
     *
     * @return int|null
     */
    public function getStockMovementId(): ?int
    {
        $data = $this->message->getData();
        $id = $data['id'] ?? $data['after']['id'] ?? null;

        return $id !== null ? (int) $id : null;
    }
}

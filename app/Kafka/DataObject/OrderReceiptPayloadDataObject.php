<?php

namespace App\Kafka\DataObject;

/**
 * Data object for order_receipt_payloads CDC messages.
 *
 * Table: order_receipt_payloads
 * Columns: id (PK), order_id, is_latest, receipt_generated_at, payload, created_at, updated_at
 */
class OrderReceiptPayloadDataObject extends BaseDataObject
{
    /**
     * Get the receipt id (id from order_receipt_payloads table).
     *
     * @return int|null
     */
    public function getReceiptId(): ?int
    {
        $data = $this->message->getData();
        $id = $data['id'] ?? $data['after']['id'] ?? null;

        return $id !== null ? (int) $id : null;
    }

    /**
     * Get the order_id from the order_receipt_payloads table.
     *
     * @return int|null
     */
    public function getOrderId(): ?int
    {
        $data = $this->message->getData();
        $orderId = $data['order_id'] ?? $data['after']['order_id'] ?? null;

        return $orderId !== null ? (int) $orderId : null;
    }
}

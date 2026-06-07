<?php

namespace App\Kafka\DataObject;

class LoyaltyReportDataObject extends BaseDataObject
{
    /**
     * Get the customer_id from the customer_wallet_logs table.
     *
     * @return int|null
     */
    public function getCustomerId(): ?int
    {
        $data = $this->message->getData();

        return $data['customer_id'] ?? null;
    }

    /**
     * Get the wallet log id (customer_wallet_logs.id) from the event.
     *
     * @return int|null
     */
    public function getWalletLogId(): ?int
    {
        $data = $this->message->getData();
        $id = $data['id'] ?? null;

        return $id !== null ? (int) $id : null;
    }
}

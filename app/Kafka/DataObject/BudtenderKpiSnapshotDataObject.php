<?php

namespace App\Kafka\DataObject;

class BudtenderKpiSnapshotDataObject extends BaseDataObject
{
    /**
     * Get the id from the budtender_kpi_snapshots table.
     *
     * @return int|null
     */
    public function getBudtenderKpiSnapshotId(): ?int
    {
        $data = $this->message->getData();

        return $data['id'] ?? null;
    }
}

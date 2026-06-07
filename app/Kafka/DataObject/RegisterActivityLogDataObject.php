<?php

namespace App\Kafka\DataObject;

/**
 * Data object for register_activity_log CDC messages.
 *
 * Table: register_activity_log
 * Primary key: id (activity_id)
 */
class RegisterActivityLogDataObject extends BaseDataObject
{
    /**
     * Get the activity id (id from register_activity_log table).
     *
     * @return int|null
     */
    public function getActivityId(): ?int
    {
        $data = $this->message->getData();
        $id = $data['id'] ?? $data['after']['id'] ?? null;

        return $id !== null ? (int) $id : null;
    }
}

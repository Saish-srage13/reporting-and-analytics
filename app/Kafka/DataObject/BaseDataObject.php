<?php

namespace App\Kafka\DataObject;

/**
 * Base abstract class for Debezium data objects.
 * Provides common functionality for accessing message data.
 */
abstract class BaseDataObject
{
    public function __construct(
        protected GenericMessage $message
    ) {
    }

    /**
     * Get the full data payload.
     *
     * @return array
     */
    public function getData(): array
    {
        return $this->message->getData();
    }

    /**
     * Get the original GenericMessage.
     *
     * @return GenericMessage
     */
    public function getMessage(): GenericMessage
    {
        return $this->message;
    }

    /**
     * Get the operation type (__op field from Debezium: c=create, u=update, d=delete, r=read).
     *
     * @return string|null
     */
    public function getOperation(): ?string
    {
        $data = $this->message->getData();
        
        return $data['__op'] ?? null;
    }

    /**
     * Get the table name from source.
     * Checks both __source_table (unwrapped format) and source.table (nested format).
     *
     * @return string|null
     */
    public function getTableName(): ?string
    {
        $data = $this->message->getData();
        
        return $data['__source_table'] ?? $data['source']['table'] ?? null;
    }
}

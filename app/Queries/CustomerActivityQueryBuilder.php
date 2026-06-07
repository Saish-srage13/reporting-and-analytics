<?php

namespace App\Queries;

class CustomerActivityQueryBuilder
{
    /**
     * Array of customer_queue_history IDs to filter by.
     *
     * @var array<int>
     */
    private array $filterIds = [];

    /**
     * Set the IDs to filter the query by.
     *
     * @param array<int> $ids
     * @return $this
     */
    public function setFilterIds(array $ids): self
    {
        $this->filterIds = array_filter(array_map('intval', $ids));
        return $this;
    }

    public function build()
    {
        $query = "SELECT cqh.id,
            Convert_tz(cqh.created_at, 'UTC', 'America/Los_Angeles')         AS
            date_time,
            Concat(Trim(budtender.firstname), ' ', Trim(budtender.lastname)) AS
            performed_by_name,
            budtender.customer_id                                            AS
            performed_by_badge_number,
            dom.display_name                                                 AS
            store_name,
            CASE
                WHEN cqh.status IN ( 'Completed', 'Canceled' ) THEN 'Remove From Queue'
                WHEN cqh.status = 'Queued' THEN 'Add To Queue'
                WHEN cqh.status = 'On Hold' THEN 'Queue On Hold'
                WHEN cqh.status = 'In Progress' THEN 'Queue In Progress'
                ELSE NULL
            END                                                              AS
            operation,
            oc.customer_id                                                   AS
            customer_id,
            Concat(Trim(oc.firstname), ' ', Trim(oc.lastname))               AS
            customer_name,
            oc.dob                                                           AS
            birth_date,
            oc.telephone                                                     AS phone
            ,
            Concat_ws(' ', address.address_1, address.city, address.state,
            address.postcode)
                AS address,
            address.state                                                    AS state
            ,
            oc.medical_id_number
            AS med_id,
            oc.medical_expiry_date                                           AS
            med_exp,
            true                                                             AS
            has_data_permission,
            CASE
                WHEN oc.marketing_opt_in = 0 THEN 'Opted Out'
                WHEN oc.marketing_opt_in = 1 THEN 'Opted In'
                WHEN oc.marketing_opt_in = 2 THEN 'Permanently Denied'
                ELSE NULL
            END                                                              AS
            consents_to_sms,
            CASE
                WHEN oc.marketing_opt_in = 0 THEN 'Opted Out'
                WHEN oc.marketing_opt_in = 1 THEN 'Opted In'
                WHEN oc.marketing_opt_in = 2 THEN 'Permanently Denied'
                ELSE NULL
            END                                                              AS
            consents_to_email,
            oc.note                                                          AS notes
            ,
            cid.document_number
            AS state_id,
            cid.document_expiry_date                                         AS
            state_id_exp,
            cid_other.document_number                                        AS
            alt_id,
            cid_other.document_expiry_date                                   AS
            alt_id_exp,
            cid_other.identity_type_id                                       AS
            alt_id_type,
            oc.email                                                         AS email
            ,
            CASE
                WHEN oc.customer_usage_type = 1 THEN 'Adult'
                WHEN oc.customer_usage_type = 2 THEN 'Medical'
                WHEN oc.customer_usage_type = 3 THEN 'MMIC'
                ELSE NULL
            END                                                              AS
            customer_groups,
            NULL                                                             AS flags
            ,
            budtender.customer_id
            AS performed_by_id,
            cqh.domain_id                                                    AS
            store_id,
            CASE
                WHEN cqh.status = 'Completed' THEN 'Transaction'
                WHEN cqh.status = 'Canceled'
                    AND cqh.abandon_reason IS NOT NULL THEN cqh.abandon_reason
                ELSE NULL
            END                                                              AS
            reason
            FROM   customer_queue_history cqh
            INNER JOIN (SELECT customer_id,
                                session_id,
                                Max(id)           AS max_id,
                                Max(order_id)     AS max_order_id,
                                Max(budtender_id) AS max_budtender_id
                        FROM   customer_queue_history
                        GROUP  BY customer_id,
                                    session_id) latest
                    ON latest.customer_id = cqh.customer_id
                        AND latest.session_id = cqh.session_id
                        AND latest.max_id = cqh.id
            INNER JOIN oc_customer oc
                    ON oc.customer_id = cqh.customer_id
            LEFT JOIN oc_customer budtender
                    ON budtender.customer_id = latest.max_budtender_id
            INNER JOIN domains dom
                    ON dom.id = cqh.domain_id
                        AND dom.id IN (SELECT id
                                        FROM   domains
                                        WHERE  id = 2
                                                OR parent_domain_id = 2)
            LEFT JOIN oc_address address
                    ON address.customer_id = oc.customer_id
                        AND address.address_id = (SELECT Max(a.address_id)
                                                FROM   oc_address a
                                                WHERE  a.customer_id = oc.customer_id
                                                )
            LEFT JOIN customer_identity_details cid
                    ON cid.customer_id = oc.customer_id
                        AND cid.identity_type_id = 'State ID'
            LEFT JOIN customer_identity_details cid_other
                    ON cid_other.customer_id = oc.customer_id
                        AND cid_other.identity_type_id != 'State ID'
            WHERE  cqh.domain_id IN (SELECT id
                         FROM   domains
                         WHERE  id = 2
                                 OR parent_domain_id = 2)";

        // Add filter for specific IDs if set
        if (!empty($this->filterIds)) {
            $idsString = implode(',', $this->filterIds);
            $query .= " AND cqh.id IN ({$idsString})";
        }

        $query .= "
            GROUP  BY cqh.session_id
            ORDER  BY date_time DESC";

        return $query;
    }
}

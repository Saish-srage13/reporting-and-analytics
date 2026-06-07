<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;

class DrawersReportQueryBuilder
{
    private ?int $activityId = null;

    private ?int $sessionId = null;

    private ?string $timezone = 'America/Los_Angeles';

    /**
     * Exact copy of mysql_raw_query/drawers_report.sql.
     * Only the first three SET lines are overridden in execute() with bound parameters.
     */
    private const RAW_SQL = <<<'EOSQL'
/* =====================================================================
   ENVIRONMENT VARIABLES

   Notes:
   - Only @p_session_id and @p_activity_id are retained.
   - Running balances are computed over the full session stream.
   - @p_activity_id is applied only at the outermost layer so it does not
     change the running totals.
   ===================================================================== */
SET @p_session_id   := 51;     -- e.g. 546
SET @p_activity_id  := NULL;   -- e.g. 11082
SET @p_timezone     := 'America/Los_Angeles';

/* running-total variables */
SET @rt_key := '';
SET @rt_cash_sales := 0.0000;
SET @rt_debit_sales := 0.0000;
SET @rt_payins := 0.0000;
SET @rt_drops := 0.0000;
SET @rt_refunds := 0.0000;
SET @rt_cash_applied := 0.0000;
SET @rt_current_total := 0.0000;
SET @rt_pop_count := 0;
SET @rt_debit_cash_back := 0.0000;
SET @rt_total_debits_balance := 0.0000;
SET @rt_debit_tips_balance := 0.0000;
SET @rt_debit_cash_back_balance := 0.0000;

/* =====================================================================
   MAIN QUERY
   ===================================================================== */
SELECT
    q.activity_log_id,
    q.register_id,
    q.session_id,
    q.date_time,
    q.name,
    q.store_id,
    q.store_name,
    q.rooms,
    q.performed_by_name,
    q.operation,
    q.description,
    q.order_id,
    q.receipt_id,
    q.is_void,
    q.open_time,
    q.opened_by,
    q.close_time,
    q.closed_by,
    q.assignees_names,
    q.assignees_badges,
    q.original_assignee,
    q.latest_assignee,
    q.beginning_balance,
    q.cash_in_drawer,
    q.current_balance,
    q.cash_balance,
    q.debit_balance,
    q.gift_card_balance,
    q.debit_tips,
    q.debit_sales_collected,
    q.debit_recorded_tender,
    q.debit_change_given,
    q.total_debits_balance,
    q.debit_tips_balance,
    q.debit_cash_back_balance,
    q.expected_cash_in_drawer,
    q.expected_cash,
    q.closed_balance,
    q.dropped_balance,
    q.dropped_amount,
    q.dropped_reason,
    q.drawer_popped,
    q.pop_reason,
    q.pop_reason_custom_notes,
    q.cash_sales_collected,
    q.cash_recorded_tender,
    q.change_given,
    q.daily_notes,
    q.daily_revenue
FROM
(
    SELECT
        e.activity_log_id,
        e.register_id,
        e.session_id,
        e.user_id,
        e.action,
        CONVERT_TZ(e.action_timestamp, 'UTC', @p_timezone) AS date_time,
        e.register_name AS name,
        e.store_id,
        e.store_name,
        e.rooms_json AS rooms,
        e.performed_by_name,
        e.operation,
        e.description,
        e.order_id,
        e.receipt_id,
        e.is_void,
        CONVERT_TZ(e.opened_at, 'UTC', @p_timezone) AS open_time,
        e.opened_by_name AS opened_by,
        CONVERT_TZ(e.closed_at, 'UTC', @p_timezone) AS close_time,
        e.closed_by_name AS closed_by,
        e.assignees_names,
        e.assignees_badges,
        e.original_assignee,
        e.latest_assignee,

        COALESCE(e.opening_balance, 0) AS beginning_balance,

        /* ============================================================
           running totals using user variables
           ============================================================ */

        /* raw session accumulators */
        @rt_cash_sales :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_cash_sales + e.event_cash_sales_raw,
               e.event_cash_sales_raw
            ) AS _rt_cash_sales,

        @rt_debit_sales :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_debit_sales + e.event_debit_sales_raw,
               e.event_debit_sales_raw
            ) AS _rt_debit_sales,

        @rt_payins :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_payins + e.event_payin_raw,
               e.event_payin_raw
            ) AS _rt_payins,

        @rt_drops :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_drops + e.event_drop_raw,
               e.event_drop_raw
            ) AS _rt_drops,

        @rt_refunds :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_refunds + e.event_refund_raw,
               e.event_refund_raw
            ) AS _rt_refunds,

        @rt_cash_applied :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_cash_applied + e.event_cash_applied,
               e.event_cash_applied
            ) AS _rt_cash_applied,

        @rt_current_total :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_current_total + e.event_total_contribution,
               e.event_total_contribution
            ) AS _rt_current_total,

        @rt_pop_count :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_pop_count + e.event_pop_increment,
               e.event_pop_increment
            ) AS _rt_pop_count,

        @rt_debit_cash_back :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_debit_cash_back + e.event_debit_cash_back_raw,
               e.event_debit_cash_back_raw
            ) AS _rt_debit_cash_back,

        @rt_total_debits_balance :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_total_debits_balance + e.debit_recorded_tender,
               e.debit_recorded_tender
            ) AS _rt_total_debits_balance,

        @rt_debit_tips_balance :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_debit_tips_balance + e.debit_tips,
               e.debit_tips
            ) AS _rt_debit_tips_balance,

        @rt_debit_cash_back_balance :=
            IF(@rt_key = CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')),
               @rt_debit_cash_back_balance + e.debit_change_given,
               e.debit_change_given
            ) AS _rt_debit_cash_back_balance,

        @rt_key := CONCAT(e.register_id, '#', IFNULL(e.session_id, 'NULL')) AS _rt_key_set,

        /* presentation columns */
        ROUND(
            COALESCE(e.opening_balance, 0)
            + @rt_cash_sales
            + @rt_payins
            - @rt_drops
            - @rt_refunds
            - @rt_debit_cash_back
        , 2) AS cash_in_drawer,

        ROUND(@rt_current_total, 2) AS current_balance,
        ROUND(@rt_cash_applied, 2) AS cash_balance,
        ROUND(@rt_debit_sales, 2) AS debit_balance,
        CAST(0.00 AS DECIMAL(15,2)) AS gift_card_balance,
        e.debit_tips,
        e.debit_sales_collected,
        e.debit_recorded_tender,
        e.debit_change_given,
        ROUND(@rt_total_debits_balance, 2) AS total_debits_balance,
        ROUND(@rt_debit_tips_balance, 2) AS debit_tips_balance,
        ROUND(@rt_debit_cash_back_balance, 2) AS debit_cash_back_balance,

        ROUND(
            COALESCE(e.opening_balance, 0)
            + @rt_cash_sales
            + @rt_payins
            - @rt_drops
            - @rt_refunds
            - @rt_debit_cash_back
        , 2) AS expected_cash_in_drawer,

        ROUND(
            COALESCE(e.opening_balance, 0)
            + @rt_cash_sales
            + @rt_payins
            - @rt_drops
            - @rt_refunds
            - @rt_debit_cash_back
        , 2) AS expected_cash,

        CASE WHEN e.action = 6 THEN e.closing_balance ELSE NULL END AS closed_balance,

        ROUND(@rt_drops, 2) AS dropped_balance,
        CASE WHEN e.action = 7 THEN ROUND(COALESCE(e.amount, 0), 2) ELSE CAST(0.00 AS DECIMAL(15,2)) END AS dropped_amount,
        CASE WHEN e.action = 7 THEN e.description ELSE NULL END AS dropped_reason,

        CASE WHEN e.action = 14 THEN 1 ELSE 0 END AS drawer_popped,
        CASE WHEN e.action = 14 THEN e.latest_pop_reason ELSE NULL END AS pop_reason,
        CASE WHEN e.action = 14 THEN e.latest_pop_reason ELSE NULL END AS pop_reason_custom_notes,

        e.cash_sales_collected,
        e.cash_recorded_tender,
        e.change_given,

        CASE WHEN e.action = 2 THEN e.description ELSE NULL END AS daily_notes,

        ROUND(@rt_current_total, 2) AS daily_revenue

    FROM
    (
        /* ============================================================
           EVENT ENRICHMENT LAYER
           One row per activity_log_id
           ============================================================ */
        SELECT
            ral.id AS activity_log_id,
            ral.register_id,
            ral.session_id,
            ral.user_id,
            ral.order_id,
            ral.action,
            ral.action_timestamp,
            ral.amount,
            ral.description,

            r.register_name,
            r.domain_id AS store_id,
            d.display_name AS store_name,

            rooms.rooms_json,

            CONCAT(
                COALESCE(c.firstname, ''),
                CASE
                    WHEN c.lastname IS NOT NULL AND c.lastname <> '' THEN CONCAT(' ', c.lastname)
                    ELSE ''
                END
            ) AS performed_by_name,

            CASE
                WHEN ral.action = 1  THEN 'Register Created'
                WHEN ral.action = 2  THEN 'Register Updated'
                WHEN ral.action = 3  THEN 'Drawer Deleted'
                WHEN ral.action = 4  THEN 'Drawer Assigned'
                WHEN ral.action = 5  THEN 'Drawer Opened'
                WHEN ral.action = 6  THEN 'Drawer Closed'
                WHEN ral.action = 7  THEN 'Cash Drop'
                WHEN ral.action = 8  THEN 'Sales Transaction(CASH)'
                WHEN ral.action = 9  THEN 'Pay In'
                WHEN ral.action = 10 THEN 'User Switched'
                WHEN ral.action = 11 THEN 'User Unassigned'
                WHEN ral.action = 12 THEN 'Sales Transaction(DEBIT)'
                WHEN ral.action = 13 THEN 'Drawer Assigned - Manager'
                WHEN ral.action = 14 THEN 'POP'
                WHEN ral.action = 15 THEN 'Cash Refund'
                WHEN ral.action = 16 THEN 'Debit Refund'
                WHEN ral.action = 17 THEN 'Refund Wallet'
                ELSE 'UNKNOWN'
            END AS operation,

            orp.id AS receipt_id,
            COALESCE(oo.is_void, 0) AS is_void,

            rs.opening_balance,
            rs.closing_balance,
            rs.opened_at,
            rs.closed_at,

            CONCAT(
                COALESCE(c_open.firstname, ''),
                CASE
                    WHEN c_open.lastname IS NOT NULL AND c_open.lastname <> '' THEN CONCAT(' ', c_open.lastname)
                    ELSE ''
                END
            ) AS opened_by_name,

            CONCAT(
                COALESCE(c_close.firstname, ''),
                CASE
                    WHEN c_close.lastname IS NOT NULL AND c_close.lastname <> '' THEN CONCAT(' ', c_close.lastname)
                    ELSE ''
                END
            ) AS closed_by_name,

            assignees.assignees_names,
            assignees.assignees_badges,
            assignees.original_assignee,
            assignees.latest_assignee,

            pop_last.latest_pop_reason,

            /* --------------------------------------------------------
               row-level receipt-derived values
               -------------------------------------------------------- */
            ROUND(
    CASE
        WHEN ral.action = 8 THEN
            CASE
                WHEN COALESCE(
                    CAST(
                        JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.reporting.payomiCashback')) AS DECIMAL(15,2)
                    ),
                    0
                ) > 0
                THEN
                    COALESCE(
                        CAST(
                            REPLACE(
                                JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.cash_received')),
                                '$',
                                ''
                            ) AS DECIMAL(15,2)
                        ),
                        0
                    )
                ELSE
                    COALESCE(
                        CAST(
                            REPLACE(
                                JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.cash_received')),
                                '$',
                                ''
                            ) AS DECIMAL(15,2)
                        ),
                        0
                    )
                    -
                    COALESCE(
                        CAST(
                            REPLACE(
                                JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.change_due')),
                                '$',
                                ''
                            ) AS DECIMAL(15,2)
                        ),
                        0
                    )
            END

        WHEN ral.action = 15 THEN
            CASE
                WHEN ral.description LIKE 'Cash back from Payomi%' THEN 0
                ELSE
                    -1 * CASE
                        WHEN COALESCE(oo.is_void, 0) = 1 THEN COALESCE(ral.amount, 0)
                        ELSE COALESCE(
                            ABS(
                                CAST(
                                    REPLACE(
                                        REPLACE(
                                            SUBSTRING_INDEX(
                                                SUBSTRING_INDEX(orp.payload, '"CASH PAID OUT", "', -1),
                                                '"',
                                                1
                                            ),
                                            '$',
                                            ''
                                        ),
                                        ',',
                                        ''
                                    ) AS DECIMAL(15,2)
                                )
                            ),
                            COALESCE(ral.amount, 0)
                        )
                    END
            END

        ELSE 0
    END
, 2) AS cash_sales_collected,

            ROUND(
    CASE
        WHEN ral.action = 8 THEN
            COALESCE(
                CAST(
                    REPLACE(
                        JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.cash_received')),
                        '$',
                        ''
                    ) AS DECIMAL(15,2)
                ),
                0
            )
        WHEN ral.action = 15 THEN
            CASE
                WHEN ral.description LIKE 'Cash back from Payomi%' THEN 0
                ELSE -1 * COALESCE(ral.amount, 0)
            END
        ELSE 0
    END
, 2) AS cash_recorded_tender,

            ROUND(
    CASE
        WHEN ral.action = 8 THEN
            CASE
                WHEN COALESCE(
                    CAST(
                        JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.reporting.payomiCashback')) AS DECIMAL(15,2)
                    ),
                    0
                ) > 0
                THEN 0
                ELSE
                    COALESCE(
                        CAST(
                            REPLACE(
                                JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.change_due')),
                                '$',
                                ''
                            ) AS DECIMAL(15,2)
                        ),
                        0
                    )
            END
        ELSE 0
    END
, 2) AS change_given,

            ROUND(
                CASE
                    WHEN ral.action = 12 THEN COALESCE(ptl.tip_dollars, 0)
                    ELSE 0
                END
            , 2) AS debit_tips,

            ROUND(
                CASE
                    WHEN ral.action = 12 THEN COALESCE(ptl.amount_dollars, 0)
                    ELSE 0
                END
            , 2) AS debit_sales_collected,

            ROUND(
                CASE
                    WHEN ral.action = 12 THEN COALESCE(ptl.recorded_tender_dollars, 0)
                    ELSE 0
                END
            , 2) AS debit_recorded_tender,

            ROUND(
                CASE
                    WHEN ral.action = 12 THEN COALESCE(ptl.cash_back_dollars, 0)
                    ELSE 0
                END
            , 2) AS debit_change_given,

            /* --------------------------------------------------------
               event contributions for running totals
               -------------------------------------------------------- */

            /* raw cash action amounts for drawer legacy logic */
            CASE
    WHEN ral.action = 8 THEN
        CASE
            WHEN COALESCE(
                CAST(
                    JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.reporting.payomiCashback')) AS DECIMAL(15,2)
                ),
                0
            ) > 0
            THEN
                COALESCE(
                    CAST(
                        REPLACE(
                            JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.cash_received')),
                            '$',
                            ''
                        ) AS DECIMAL(15,2)
                    ),
                    0
                )
            ELSE
                COALESCE(
                    CAST(
                        REPLACE(
                            JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.cash_received')),
                            '$',
                            ''
                        ) AS DECIMAL(15,2)
                    ),
                    0
                )
                -
                COALESCE(
                    CAST(
                        REPLACE(
                            JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.change_due')),
                            '$',
                            ''
                        ) AS DECIMAL(15,2)
                    ),
                    0
                )
        END
    ELSE 0
END AS event_cash_sales_raw,
            CASE WHEN ral.action = 12 THEN COALESCE(ral.amount, 0) ELSE 0 END AS event_debit_sales_raw,
            CASE WHEN ral.action = 9  THEN COALESCE(ral.amount, 0) ELSE 0 END AS event_payin_raw,
            CASE WHEN ral.action = 7  THEN COALESCE(ral.amount, 0) ELSE 0 END AS event_drop_raw,
            CASE
                WHEN ral.action = 15 AND ral.description LIKE 'Cash back from Payomi%' THEN 0
                WHEN ral.action = 15 THEN COALESCE(ral.amount, 0)
                ELSE 0
            END AS event_refund_raw,
            CASE WHEN ral.action = 12 THEN COALESCE(ptl.cash_back_dollars, 0) ELSE 0 END AS event_debit_cash_back_raw,

            /* true net cash applied */
            CASE
    WHEN ral.action = 8 THEN
        CASE
            WHEN COALESCE(
                CAST(
                    JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.reporting.payomiCashback')) AS DECIMAL(15,2)
                ),
                0
            ) > 0
            THEN
                COALESCE(
                    CAST(
                        REPLACE(
                            JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.cash_received')),
                            '$',
                            ''
                        ) AS DECIMAL(15,2)
                    ),
                    0
                )
            ELSE
                COALESCE(
                    CAST(
                        REPLACE(
                            JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.cash_received')),
                            '$',
                            ''
                        ) AS DECIMAL(15,2)
                    ),
                    0
                )
                -
                COALESCE(
                    CAST(
                        REPLACE(
                            JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.change_due')),
                            '$',
                            ''
                        ) AS DECIMAL(15,2)
                    ),
                    0
                )
        END
    WHEN ral.action = 15 THEN
        CASE
            WHEN ral.description LIKE 'Cash back from Payomi%' THEN 0
            ELSE -1 * COALESCE(ral.amount, 0)
        END
    ELSE 0
END AS event_cash_applied,

            /* total contribution:
               each tender row contributes its own collected amount
               refund rows remain negative
            */
            CASE
                WHEN ral.action = 8 THEN
                    COALESCE(
                        CAST(
                            REPLACE(
                                REPLACE(
                                    SUBSTRING_INDEX(
                                        SUBSTRING_INDEX(orp.payload, '"CASH RECEIVED", "', -1),
                                        '"',
                                        1
                                    ),
                                    '$',
                                    ''
                                ),
                                ',',
                                ''
                            ) AS DECIMAL(15,2)
                        ),
                        0
                    )
                    -
                    CASE
                        WHEN ptl.order_id IS NOT NULL THEN 0
                        ELSE COALESCE(
                            CAST(
                                REPLACE(
                                    JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.change_due')),
                                    '$',
                                    ''
                                ) AS DECIMAL(15,2)
                            ),
                            0
                        )
                    END

                WHEN ral.action = 12 THEN
                    COALESCE(ptl.amount_dollars, 0)

                WHEN ral.action = 15 THEN
                    CASE
                        WHEN ral.description LIKE 'Cash back from Payomi%' THEN 0
                        ELSE
                            -1 * COALESCE(
                                ABS(
                                    CAST(
                                        REPLACE(
                                            JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.total_cash_debit_received[0][1]')),
                                            '$',
                                            ''
                                        ) AS DECIMAL(15,2)
                                    )
                                ),
                                COALESCE(ral.amount, 0)
                            )
                    END

                WHEN ral.action = 17 THEN
                    -1 * CASE
                        WHEN COALESCE(oo.is_void, 0) = 1 THEN COALESCE(ral.amount, 0)
                        ELSE COALESCE(
                            ABS(
                                CAST(
                                    REPLACE(
                                        JSON_UNQUOTE(JSON_EXTRACT(orp.payload, '$.total_cash_debit_received[0][1]')),
                                        '$',
                                        ''
                                    ) AS DECIMAL(15,2)
                                )
                            ),
                            COALESCE(ral.amount, 0)
                        )
                    END

                ELSE 0
            END AS event_total_contribution,

            CASE WHEN ral.action = 14 THEN 1 ELSE 0 END AS event_pop_increment

        FROM
        (
            SELECT
                x.id,
                x.register_id,
                x.session_id,
                x.amount,
                x.register_user_id,
                x.user_id,
                x.order_id,
                x.action,
                x.action_timestamp,
                x.details,
                x.created_at,
                x.updated_at,
                x.deleted_at,
                x.details AS description
            FROM register_activity_log x
            WHERE x.deleted_at IS NULL
              AND (@p_session_id IS NULL OR x.session_id = @p_session_id)
              AND NOT (
                  x.action = 15
                  AND x.details LIKE 'Cash back from Payomi%'
              )
        ) ral

        INNER JOIN registers r
            ON r.id = ral.register_id
           AND r.deleted_at IS NULL

        LEFT JOIN domains d
            ON d.id = r.domain_id

        LEFT JOIN oc_customer c
            ON c.customer_id = ral.user_id

        LEFT JOIN register_session rs
            ON rs.id = ral.session_id
           AND rs.register_id = ral.register_id
           AND rs.deleted_at IS NULL

        LEFT JOIN oc_customer c_open
            ON c_open.customer_id = rs.opened_by

        LEFT JOIN oc_customer c_close
            ON c_close.customer_id = rs.closed_by

        LEFT JOIN oc_order oo
            ON oo.order_id = ral.order_id

        LEFT JOIN (
            SELECT
                r2.id AS register_id,
                CONCAT(
                    '[',
                    IFNULL(
                        GROUP_CONCAT(
                            JSON_OBJECT(
                                'roomId', br2.id,
                                'roomName', br2.name
                            )
                            ORDER BY FIND_IN_SET(br2.id, r2.room_id)
                            SEPARATOR ','
                        ),
                        ''
                    ),
                    ']'
                ) AS rooms_json
            FROM registers r2
            LEFT JOIN bm_rooms br2
                ON FIND_IN_SET(br2.id, r2.room_id) > 0
               AND br2.deleted_at IS NULL
            WHERE r2.deleted_at IS NULL
            GROUP BY r2.id
        ) rooms
            ON rooms.register_id = ral.register_id

        LEFT JOIN order_receipt_payloads orp
            ON orp.id =
               CASE
                   /* sales rows still point to latest TRANSACTION receipt for the order */
                   WHEN ral.action IN (8, 12) THEN (
                       SELECT p_tx.id
                       FROM order_receipt_payloads p_tx
                       WHERE p_tx.order_id = ral.order_id
                         AND p_tx.receipt_type = 'TRANSACTION'
                       ORDER BY p_tx.id DESC
                       LIMIT 1
                   )

                   /* cash refund */
                   WHEN ral.action = 15 THEN (
                       SELECT p_rf.id
                       FROM order_receipt_payloads p_rf
                       WHERE p_rf.order_id = ral.order_id
                         AND p_rf.receipt_type = CASE
                             WHEN COALESCE(oo.is_void, 0) = 1 THEN 'TRANSACTION'
                             ELSE 'RETURN_RECEIPT'
                         END
                         AND p_rf.created_at >= ral.created_at
                       ORDER BY p_rf.created_at ASC, p_rf.id ASC
                       LIMIT 1
                   )

                   /* wallet refund */
                   WHEN ral.action = 17 THEN (
                       SELECT p_rf.id
                       FROM order_receipt_payloads p_rf
                       WHERE p_rf.order_id = ral.order_id
                         AND p_rf.receipt_type = CASE
                             WHEN COALESCE(oo.is_void, 0) = 1 THEN 'TRANSACTION'
                             ELSE 'RETURN_RECEIPT'
                         END
                         AND p_rf.created_at >= ral.created_at
                       ORDER BY p_rf.created_at ASC, p_rf.id ASC
                       LIMIT 1
                   )

                   ELSE NULL
               END

        LEFT JOIN (
            SELECT
                p1.order_id,
                CAST(JSON_UNQUOTE(JSON_EXTRACT(p1.logs, '$.amount')) AS DECIMAL(15,2)) / 100 AS amount_dollars,
                CAST(JSON_UNQUOTE(JSON_EXTRACT(p1.logs, '$.tip')) AS DECIMAL(15,2)) / 100 AS tip_dollars,
                CAST(JSON_UNQUOTE(JSON_EXTRACT(p1.logs, '$.cash_back')) AS DECIMAL(15,2)) / 100 AS cash_back_dollars,
                (
                    COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(p1.logs, '$.amount')) AS DECIMAL(15,2)), 0)
                    + COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(p1.logs, '$.tip')) AS DECIMAL(15,2)), 0)
                    + COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(p1.logs, '$.cash_back')) AS DECIMAL(15,2)), 0)
                ) / 100 AS recorded_tender_dollars
            FROM payomi_transaction_logs p1
            INNER JOIN (
                SELECT
                    order_id,
                    MAX(id) AS max_id
                FROM payomi_transaction_logs
                WHERE event_type = 1
                GROUP BY order_id
            ) p2
                ON p2.order_id = p1.order_id
               AND p2.max_id = p1.id
            WHERE p1.event_type = 1
        ) ptl
            ON ptl.order_id = ral.order_id

        LEFT JOIN (
            SELECT
                z.register_id,
                z.session_id,
                z.order_id,
                1 AS has_cash_pair
            FROM register_activity_log z
            WHERE z.deleted_at IS NULL
              AND z.action = 8
            GROUP BY z.register_id, z.session_id, z.order_id
        ) cash_pair
            ON cash_pair.register_id = ral.register_id
           AND cash_pair.session_id <=> ral.session_id
           AND cash_pair.order_id <=> ral.order_id

        LEFT JOIN (
            SELECT
                ru.register_id,
                ru.session_id,

                GROUP_CONCAT(
                    DISTINCT CONCAT(
                        COALESCE(cu.firstname, ''),
                        CASE
                            WHEN cu.lastname IS NOT NULL AND cu.lastname <> '' THEN CONCAT(' ', cu.lastname)
                            ELSE ''
                        END
                    )
                    ORDER BY ru.created_at ASC, ru.id ASC
                    SEPARATOR ', '
                ) AS assignees_names,

                GROUP_CONCAT(
                    DISTINCT CAST(ru.user_id AS CHAR)
                    ORDER BY ru.created_at ASC, ru.id ASC
                    SEPARATOR ', '
                ) AS assignees_badges,

                SUBSTRING_INDEX(
                    GROUP_CONCAT(
                        CONCAT(
                            COALESCE(cu.firstname, ''),
                            CASE
                                WHEN cu.lastname IS NOT NULL AND cu.lastname <> '' THEN CONCAT(' ', cu.lastname)
                                ELSE ''
                            END
                        )
                        ORDER BY ru.created_at ASC, ru.id ASC
                        SEPARATOR '||~||'
                    ),
                    '||~||',
                    1
                ) AS original_assignee,

                SUBSTRING_INDEX(
                    GROUP_CONCAT(
                        CONCAT(
                            COALESCE(cu.firstname, ''),
                            CASE
                                WHEN cu.lastname IS NOT NULL AND cu.lastname <> '' THEN CONCAT(' ', cu.lastname)
                                ELSE ''
                            END
                        )
                        ORDER BY ru.created_at DESC, ru.id DESC
                        SEPARATOR '||~||'
                    ),
                    '||~||',
                    1
                ) AS latest_assignee

            FROM register_users ru
            LEFT JOIN oc_customer cu
                ON cu.customer_id = ru.user_id
            WHERE ru.deleted_at IS NULL
            GROUP BY ru.register_id, ru.session_id
        ) assignees
            ON assignees.register_id = ral.register_id
           AND assignees.session_id <=> ral.session_id

        LEFT JOIN (
            SELECT
                p.register_id,
                p.session_id,
                SUBSTRING_INDEX(
                    GROUP_CONCAT(p.details ORDER BY p.action_timestamp DESC, p.id DESC SEPARATOR '||~||'),
                    '||~||',
                    1
                ) AS latest_pop_reason
            FROM register_activity_log p
            WHERE p.deleted_at IS NULL
              AND p.action = 14
            GROUP BY p.register_id, p.session_id
        ) pop_last
            ON pop_last.register_id = ral.register_id
           AND pop_last.session_id <=> ral.session_id

        ORDER BY
            ral.register_id,
            ral.session_id,
            ral.action_timestamp,
            ral.id
    ) e
) q
WHERE 1 = 1
  AND (@p_activity_id IS NULL OR q.activity_log_id = @p_activity_id)
ORDER BY
    q.name,
    q.date_time DESC,
    q.activity_log_id DESC;
EOSQL;

    public function setActivityId(int $activityId): self
    {
        $this->activityId = $activityId;
        return $this;
    }

    public function setSessionId(?int $sessionId): self
    {
        $this->sessionId = $sessionId;
        return $this;
    }

    public function setTimezone(?string $timezone): self
    {
        $this->timezone = $timezone ?? 'America/Los_Angeles';
        return $this;
    }

    /**
     * Execute the drawers report query. Sets @p_session_id, @p_activity_id, @p_timezone from builder,
     * then runs the exact raw SQL (remaining SETs + SELECT).
     *
     * @param string $connection DB connection name (e.g. backoffice_db)
     * @return array Array of stdClass rows
     */
    public function execute(string $connection = 'backoffice_db'): array
    {
        if ($this->activityId === null) {
            throw new \InvalidArgumentException('activity_id is required');
        }

        $conn = DB::connection($connection);

        $conn->statement('SET @p_session_id := ?', [$this->sessionId]);
        $conn->statement('SET @p_activity_id := ?', [$this->activityId]);
        $conn->statement('SET @p_timezone := ?', [$this->timezone]);

        $rest = substr(self::RAW_SQL, strpos(self::RAW_SQL, "\nSET @rt_key"));
        $conn->statement('SET SESSION group_concat_max_len = 262144');

        $statements = array_filter(array_map('trim', explode(";\n", $rest)));
        $last = array_pop($statements);
        foreach ($statements as $stmt) {
            if ($stmt !== '') {
                $conn->statement($stmt . ';');
            }
        }
        return $conn->select(rtrim($last, ';'));
    }
}

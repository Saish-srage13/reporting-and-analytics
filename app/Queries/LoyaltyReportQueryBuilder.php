<?php

namespace App\Queries;

class LoyaltyReportQueryBuilder
{
    private ?int $customerId = null;

    private ?int $walletLogId = null;

    /**
     * Set the customer ID to filter the query by (single customer; from customer_wallet_logs.customer_id).
     *
     * @return $this
     */
    public function setCustomerId(int $customerId): self
    {
        $this->customerId = $customerId;
        return $this;
    }

    /**
     * Set the wallet log ID to filter to a single row (customer_wallet_logs.id). Optional; when null, all rows for the customer are returned.
     *
     * @return $this
     */
    public function setWalletLogId(?int $walletLogId): self
    {
        $this->walletLogId = $walletLogId;
        return $this;
    }

    /**
     * Set multiple customer IDs for batch processing. Builds one query per customer; use buildForBatch() to get [ [query, bindings], ... ].
     *
     * @param array<int> $customerIds
     * @return array<int, array{query: string, bindings: array}>
     */
    public function buildForBatch(array $customerIds): array
    {
        $customerIds = array_filter(array_map('intval', $customerIds));
        if (empty($customerIds)) {
            throw new \InvalidArgumentException('At least one customer ID must be provided');
        }
        $out = [];
        foreach ($customerIds as $cid) {
            $out[] = $this->setCustomerId($cid)->setWalletLogId(null)->build();
        }
        return $out;
    }

    /**
     * Build the loyalty report query for the current single customer and optional wallet_log_id.
     * Returns array with 'query' (SQL string) and 'bindings' (array of parameters).
     * Column names match mysql_raw_query/loyalty_report.sql: order_id, store_id, store_name, credit_rewards_percentage, etc.
     *
     * @return array{query: string, bindings: array}
     */
    public function build(): array
    {
        if ($this->customerId === null) {
            throw new \InvalidArgumentException('Customer ID must be provided');
        }

        $query = "SELECT
    c.customer_id,
    CONCAT(TRIM(c.firstname), ' ', TRIM(c.lastname)) AS customer_name,
    CASE
        WHEN c.customer_usage_type = 1 THEN 'REC'
        WHEN c.customer_usage_type IN (2,3) THEN 'MED'
        ELSE 'UNKNOWN'
    END AS customer_type,

    final.credit_accrued_redeemed,
    final.credit_rewards_percentage,
    final.points_changed_at,
    final.points_source,
    final.employee_id,
    final.employee_name,
    final.order_id,
    final.store_id,
    final.store_name,
    final.total_sale_price,
    final.is_new_customer,
    final.description,
    final.type,
    final.causer,
    final.comments,
    final.expired,
    final.expiration_date,
    final.redeemed,
    final.created_at,
    final.last_updated,
    final.wallet_transaction_id
FROM oc_customer c
INNER JOIN (

    /* ============================================================
       PART 1A: ALL NON-TYPE2 rows (1 per cwl.id)
         - excludes redemption debits (type=3,is_earned=2) -> PART 1B
         - excludes ALL type=2                             -> PART 2/3/4
       ============================================================ */
    SELECT
        cwl.id AS wallet_transaction_id,
        cwl.order_id AS order_id,
        cwl.customer_id,
        o.total AS total_sale_price,
        CASE WHEN cwl.order_id IS NOT NULL THEN o.domain_id ELSE NULL END AS store_id,
        CASE WHEN cwl.order_id IS NOT NULL THEN d.display_name ELSE NULL END AS store_name,

        CASE
            WHEN cwl.is_earned = 2 THEN -ABS(cwl.amount)
            ELSE cwl.amount
        END AS credit_accrued_redeemed,

        CASE
            WHEN cwl.type = 23 THEN sd.value
            ELSE NULL
        END AS credit_rewards_percentage,

        cwl.transaction_date AS points_changed_at,

        CASE
            WHEN cwl.type = 1  THEN '(Accrual) Order Cancelled by Customer'
            WHEN cwl.type = 3  THEN 'Redemption'
            WHEN cwl.type = 4  THEN '(Accrual) Referral Bonus'
            WHEN cwl.type = 5  THEN '(Accrual) Referral Bonus (Capped)'
            WHEN cwl.type = 6  THEN '(Accrual) Late Delivery Bonus'
            WHEN cwl.type = 8  THEN '(Accrual) Admin Credit'
            WHEN cwl.type = 9  THEN 'Accrual Reversed'
            WHEN cwl.type = 10 THEN '(Accrual) One Day After Login Bonus'
            WHEN cwl.type = 11 THEN '(Accrual) First Order Anniversary Bonus'
            WHEN cwl.type = 12 THEN '(Accrual) Referral Bonus (After 3 Orders)'
            WHEN cwl.type = 13 THEN '(Accrual) Late Delivery Bonus Reverted'
            WHEN cwl.type = 14 THEN '(Accrual) Late Delivery Bonus Cancelled'
            WHEN cwl.type = 16 THEN '(Accrual) Marketing Discount & Expiry'
            WHEN cwl.type = 17 THEN '(Accrual) Slow Delivery Cancellation Credit'
            WHEN cwl.type = 18 THEN '(Accrual) Hypur Signup Bonus'
            WHEN cwl.type = 19 THEN '(Accrual) Coupon Cashback'
            WHEN cwl.type = 20 THEN '(Accrual) Extra Wallet Credit (Admin)'
            WHEN cwl.type = 21 THEN '(Accrual) Extra Wallet Deduction (Admin)'
            WHEN cwl.type = 22 THEN '(Accrual) Marketing Credit'
            WHEN cwl.type = 23 THEN '(Accrual) Purchase / Accrual'
            WHEN cwl.type = 24 THEN '(Accrual) Loyalty Program'
            WHEN cwl.type = 25 THEN '(Accrual) Loyalty Program Welcome Bonus'
            WHEN cwl.type = 30 THEN '(Accrual) Auto Customer Service Resolution Credit'
            WHEN cwl.type = 32 THEN '(Accrual) Tiered Reward / GWP'
            ELSE CONCAT('Unknown Type (', cwl.type, ')')
        END AS points_source,

        NULLIF(COALESCE(e.customer_id, vo.user_id), 0) AS employee_id,
        CONCAT(TRIM(e.firstname), ' ', TRIM(e.lastname)) AS employee_name,

        CASE WHEN o.date_added = fo.min_date THEN 'TRUE' ELSE 'FALSE' END AS is_new_customer,

        CASE
            WHEN cwl.type = 1  THEN 'Credit: Order cancelled by customer'
            WHEN cwl.type = 4  THEN 'Credit: Referral bonus earned'
            WHEN cwl.type = 5  THEN 'Credit: Referral bonus (capped)'
            WHEN cwl.type = 6  THEN 'Credit: Late delivery goodwill bonus'
            WHEN cwl.type = 8  THEN 'Credit: Added by admin'
            WHEN cwl.type = 9  THEN 'Accrual reversed due to refund/void'
            WHEN cwl.type = 10 THEN 'Credit: One-day login bonus'
            WHEN cwl.type = 11 THEN 'Credit: First-order anniversary bonus'
            WHEN cwl.type = 12 THEN 'Credit: Referral bonus (after 3 orders)'
            WHEN cwl.type = 13 THEN 'Reversal: Late delivery bonus reverted'
            WHEN cwl.type = 14 THEN 'Cancellation: Late delivery bonus removed'
            WHEN cwl.type = 16 THEN 'Credit: Marketing discount & expiry adjustment'
            WHEN cwl.type = 17 THEN 'Credit: Slow delivery cancellation compensation'
            WHEN cwl.type = 18 THEN 'Credit: Hypur signup bonus'
            WHEN cwl.type = 19 THEN 'Credit: Coupon cashback'
            WHEN cwl.type = 20 THEN 'Credit: Extra wallet credit by admin'
            WHEN cwl.type = 21 THEN 'Deduction: Extra wallet credit removed by admin'
            WHEN cwl.type = 22 THEN 'Credit: Marketing campaign credit'
            WHEN cwl.type = 23 THEN 'Credit: Credits earned on purchase'
            WHEN cwl.type = 24 THEN 'Credit: Loyalty program reward'
            WHEN cwl.type = 25 THEN 'Credit: Loyalty program welcome reward'
            WHEN cwl.type = 30 THEN 'Credit: ACS resolution / customer service credit'
            WHEN cwl.type = 32 THEN 'Credit: Tiered reward / Gift with purchase (GWP)'
            ELSE 'Loyalty transaction'
        END AS description,

        cwl.type,
        CONCAT(TRIM(causer.firstname), ' ', TRIM(causer.lastname)) AS causer,
        cwl.comment AS comments,
        cwl.expired,
        cwl.expiration_date,
        CASE WHEN cwl.is_earned = 2 THEN 1 ELSE 0 END AS redeemed,
        cwl.createdAt AS created_at,
        cwl.updatedAt AS last_updated

    FROM customer_wallet_logs cwl
    LEFT JOIN oc_order o ON o.order_id = cwl.order_id
    LEFT JOIN domains d ON d.id = o.domain_id
    LEFT JOIN setting_details sd
        ON sd.setting_id = 693
       AND sd.domain_id = o.domain_id
    LEFT JOIN (
        SELECT order_id, MAX(user_id) AS user_id
        FROM void_orders
        GROUP BY order_id
    ) vo ON vo.order_id = cwl.order_id
    LEFT JOIN (
        SELECT customer_id, MIN(date_added) AS min_date
        FROM oc_order
        GROUP BY customer_id
    ) fo ON fo.customer_id = cwl.customer_id
    LEFT JOIN oc_customer e
        ON e.customer_id = NULLIF(COALESCE(vo.user_id, cwl.updated_by_admin), 0)
    LEFT JOIN oc_customer causer ON causer.customer_id = cwl.customer_id

    WHERE cwl.customer_id = ?
      AND (? IS NULL OR cwl.id = ?)
      AND cwl.amount <> 0
      AND cwl.is_gift_card_transaction = 0
      AND cwl.type IN (1,3,4,5,6,8,9,10,11,12,13,14,16,17,18,19,20,21,22,23,24,25,30,32)
      AND NOT (cwl.type = 3 AND cwl.is_earned = 2)

    UNION ALL

    /* ============================================================
       PART 1B: REDEMPTION debits grouped by (order_id, customer_id)
                (type=3 AND is_earned=2)
       ============================================================ */
    SELECT
        rr.wallet_transaction_id,
        rr.order_id,
        rr.customer_id,
        rr.total_sale_price,
        CASE WHEN rr.order_id IS NOT NULL THEN rr.store_id ELSE NULL END AS store_id,
        CASE WHEN rr.order_id IS NOT NULL THEN rr.store_name ELSE NULL END AS store_name,
        rr.credit_accrued_redeemed,
        NULL AS credit_rewards_percentage,
        rr.points_changed_at,
        'Redemption' AS points_source,
        NULLIF(rr.employee_key, 0) AS employee_id,
        CONCAT(TRIM(emp.firstname), ' ', TRIM(emp.lastname)) AS employee_name,
        CASE WHEN rr.order_date_added = rr.min_date THEN 'TRUE' ELSE 'FALSE' END AS is_new_customer,
        'Loyalty credit used at checkout' AS description,
        3 AS type,
        CONCAT(TRIM(causer.firstname), ' ', TRIM(causer.lastname)) AS causer,
        NULL AS comments,
        0 AS expired,
        NULL AS expiration_date,
        1 AS redeemed,
        rr.created_at,
        rr.last_updated
    FROM (
        SELECT
            MAX(cwl.id) AS wallet_transaction_id,
            cwl.order_id AS order_id,
            cwl.customer_id,
            MAX(o.total) AS total_sale_price,
            MAX(o.domain_id) AS store_id,
            MAX(d.display_name) AS store_name,
            SUM(-ABS(cwl.amount)) AS credit_accrued_redeemed,
            MAX(cwl.transaction_date) AS points_changed_at,
            NULLIF(COALESCE(MAX(vo.user_id), MAX(cwl.updated_by_admin)), 0) AS employee_key,
            MIN(cwl.createdAt) AS created_at,
            MAX(cwl.updatedAt) AS last_updated,
            MAX(o.date_added) AS order_date_added,
            MAX(fo.min_date) AS min_date
        FROM customer_wallet_logs cwl
        LEFT JOIN oc_order o ON o.order_id = cwl.order_id
        LEFT JOIN domains d ON d.id = o.domain_id
        LEFT JOIN (
            SELECT order_id, MAX(user_id) AS user_id
            FROM void_orders
            GROUP BY order_id
        ) vo ON vo.order_id = cwl.order_id
        LEFT JOIN (
            SELECT customer_id, MIN(date_added) AS min_date
            FROM oc_order
            GROUP BY customer_id
        ) fo ON fo.customer_id = cwl.customer_id
        WHERE cwl.customer_id = ?
          AND cwl.amount <> 0
          AND cwl.type = 3
          AND cwl.is_earned = 2
          AND cwl.is_gift_card_transaction = 0
        GROUP BY cwl.order_id, cwl.customer_id
    ) rr
    LEFT JOIN oc_customer emp ON emp.customer_id = rr.employee_key
    LEFT JOIN oc_customer causer ON causer.customer_id = rr.customer_id
    WHERE ? IS NULL
       OR EXISTS (
            SELECT 1
            FROM customer_wallet_logs cwlx
            WHERE cwlx.id = ?
              AND cwlx.customer_id = rr.customer_id
              AND cwlx.order_id = rr.order_id
              AND cwlx.amount <> 0
              AND cwlx.type = 3
              AND cwlx.is_earned = 2
              AND cwlx.is_gift_card_transaction = 0
       )

    UNION ALL

    /* ============================================================
       PART 2: RETURNS/REFUNDS - GROUP type=2 credits where is_cash_conversion=0
              -> Redeemed Amount Returned (single row per order)
              (cap to redeemed_amt to avoid overstating)
       ============================================================ */
    SELECT
        t2.max_id AS wallet_transaction_id,
        t2.order_id AS order_id,
        t2.customer_id,
        o.total AS total_sale_price,
        CASE WHEN t2.order_id IS NOT NULL THEN o.domain_id ELSE NULL END AS store_id,
        CASE WHEN t2.order_id IS NOT NULL THEN d.display_name ELSE NULL END AS store_name,
        LEAST(COALESCE(r.redeemed_amt,0), t2.sum_amt) AS credit_accrued_redeemed,
        NULL AS credit_rewards_percentage,
        t2.max_dt AS points_changed_at,
        'Redeemed Amount Returned' AS points_source,
        NULLIF(t2.employee_key, 0) AS employee_id,
        CONCAT(TRIM(emp.firstname), ' ', TRIM(emp.lastname)) AS employee_name,
        CASE WHEN o.date_added = fo.min_date THEN 'TRUE' ELSE 'FALSE' END AS is_new_customer,
        'Credit: redeemed dollars returned' AS description,
        2 AS type,
        CONCAT(TRIM(causer.firstname), ' ', TRIM(causer.lastname)) AS causer,
        t2.any_comment AS comments,
        0 AS expired,
        NULL AS expiration_date,
        0 AS redeemed,
        t2.min_created AS created_at,
        t2.max_updated AS last_updated
    FROM (
        SELECT
            cwl.order_id,
            cwl.customer_id,
            SUM(cwl.amount) AS sum_amt,
            MAX(cwl.id) AS max_id,
            MAX(cwl.transaction_date) AS max_dt,
            NULLIF(COALESCE(MAX(vo.user_id), MAX(cwl.updated_by_admin)), 0) AS employee_key,
            MIN(cwl.createdAt) AS min_created,
            MAX(cwl.updatedAt) AS max_updated,
            MAX(cwl.comment) AS any_comment
        FROM customer_wallet_logs cwl
        LEFT JOIN (
            SELECT order_id, MAX(user_id) AS user_id
            FROM void_orders
            GROUP BY order_id
        ) vo ON vo.order_id = cwl.order_id
        WHERE cwl.customer_id = ?
          AND cwl.type = 2
          AND cwl.is_earned = 1
          AND cwl.is_gift_card_transaction = 0
          AND cwl.amount <> 0
          AND COALESCE(cwl.is_cash_conversion,0) = 0
        GROUP BY cwl.order_id, cwl.customer_id
    ) t2
    LEFT JOIN (
        SELECT order_id, customer_id, SUM(amount) AS redeemed_amt
        FROM customer_wallet_logs
        WHERE customer_id = ?
          AND type = 3
          AND is_earned = 2
          AND is_gift_card_transaction = 0
          AND amount <> 0
        GROUP BY order_id, customer_id
    ) r ON r.order_id = t2.order_id AND r.customer_id = t2.customer_id
    LEFT JOIN oc_order o ON o.order_id = t2.order_id
    LEFT JOIN domains d ON d.id = o.domain_id
    LEFT JOIN oc_customer emp ON emp.customer_id = t2.employee_key
    LEFT JOIN oc_customer causer ON causer.customer_id = t2.customer_id
    LEFT JOIN (
        SELECT customer_id, MIN(date_added) AS min_date
        FROM oc_order
        GROUP BY customer_id
    ) fo ON fo.customer_id = t2.customer_id
    WHERE LEAST(COALESCE(r.redeemed_amt,0), t2.sum_amt) > 0
      AND (
            ? IS NULL
            OR EXISTS (
                SELECT 1
                FROM customer_wallet_logs cwlx
                WHERE cwlx.id = ?
                  AND cwlx.customer_id = t2.customer_id
                  AND cwlx.order_id = t2.order_id
                  AND cwlx.type = 2
                  AND cwlx.is_earned = 1
                  AND cwlx.is_gift_card_transaction = 0
                  AND cwlx.amount <> 0
                  AND COALESCE(cwlx.is_cash_conversion,0) = 0
            )
      )

    UNION ALL

    /* ============================================================
       PART 3 (SAFETY): if type2(non-cash) > redeemed_amt, show remainder as admin wallet credit
       ============================================================ */
    SELECT
        t2.max_id AS wallet_transaction_id,
        t2.order_id AS order_id,
        t2.customer_id,
        o.total AS total_sale_price,
        CASE WHEN t2.order_id IS NOT NULL THEN o.domain_id ELSE NULL END AS store_id,
        CASE WHEN t2.order_id IS NOT NULL THEN d.display_name ELSE NULL END AS store_name,
        (t2.sum_amt - COALESCE(r.redeemed_amt,0)) AS credit_accrued_redeemed,
        NULL AS credit_rewards_percentage,
        t2.max_dt AS points_changed_at,
        'Admin Wallet Credit on Return' AS points_source,
        NULLIF(t2.employee_key, 0) AS employee_id,
        CONCAT(TRIM(emp.firstname), ' ', TRIM(emp.lastname)) AS employee_name,
        CASE WHEN o.date_added = fo.min_date THEN 'TRUE' ELSE 'FALSE' END AS is_new_customer,
        'Credit: additional wallet credit on return' AS description,
        2 AS type,
        CONCAT(TRIM(causer.firstname), ' ', TRIM(causer.lastname)) AS causer,
        t2.any_comment AS comments,
        0 AS expired,
        NULL AS expiration_date,
        0 AS redeemed,
        t2.min_created AS created_at,
        t2.max_updated AS last_updated
    FROM (
        SELECT
            cwl.order_id,
            cwl.customer_id,
            SUM(cwl.amount) AS sum_amt,
            MAX(cwl.id) AS max_id,
            MAX(cwl.transaction_date) AS max_dt,
            NULLIF(COALESCE(MAX(vo.user_id), MAX(cwl.updated_by_admin)), 0) AS employee_key,
            MIN(cwl.createdAt) AS min_created,
            MAX(cwl.updatedAt) AS max_updated,
            MAX(cwl.comment) AS any_comment
        FROM customer_wallet_logs cwl
        LEFT JOIN (
            SELECT order_id, MAX(user_id) AS user_id
            FROM void_orders
            GROUP BY order_id
        ) vo ON vo.order_id = cwl.order_id
        WHERE cwl.customer_id = ?
          AND cwl.type = 2
          AND cwl.is_earned = 1
          AND cwl.is_gift_card_transaction = 0
          AND cwl.amount <> 0
          AND COALESCE(cwl.is_cash_conversion,0) = 0
        GROUP BY cwl.order_id, cwl.customer_id
    ) t2
    LEFT JOIN (
        SELECT order_id, customer_id, SUM(amount) AS redeemed_amt
        FROM customer_wallet_logs
        WHERE customer_id = ?
          AND type = 3
          AND is_earned = 2
          AND is_gift_card_transaction = 0
          AND amount <> 0
        GROUP BY order_id, customer_id
    ) r ON r.order_id = t2.order_id AND r.customer_id = t2.customer_id
    LEFT JOIN oc_order o ON o.order_id = t2.order_id
    LEFT JOIN domains d ON d.id = o.domain_id
    LEFT JOIN oc_customer emp ON emp.customer_id = t2.employee_key
    LEFT JOIN oc_customer causer ON causer.customer_id = t2.customer_id
    LEFT JOIN (
        SELECT customer_id, MIN(date_added) AS min_date
        FROM oc_order
        GROUP BY customer_id
    ) fo ON fo.customer_id = t2.customer_id
    WHERE (t2.sum_amt - COALESCE(r.redeemed_amt,0)) > 0
      AND (
            ? IS NULL
            OR EXISTS (
                SELECT 1
                FROM customer_wallet_logs cwlx
                WHERE cwlx.id = ?
                  AND cwlx.customer_id = t2.customer_id
                  AND cwlx.order_id = t2.order_id
                  AND cwlx.type = 2
                  AND cwlx.is_earned = 1
                  AND cwlx.is_gift_card_transaction = 0
                  AND cwlx.amount <> 0
                  AND COALESCE(cwlx.is_cash_conversion,0) = 0
            )
      )

    UNION ALL

    /* ============================================================
       PART 4: RETURNS/REFUNDS - GROUP type=2 credits where is_cash_conversion=1
              -> Cash Refund -> Wallet Credit (single row per order)
       ============================================================ */
    SELECT
        t2.max_id AS wallet_transaction_id,
        t2.order_id AS order_id,
        t2.customer_id,
        o.total AS total_sale_price,
        CASE WHEN t2.order_id IS NOT NULL THEN o.domain_id ELSE NULL END AS store_id,
        CASE WHEN t2.order_id IS NOT NULL THEN d.display_name ELSE NULL END AS store_name,
        t2.sum_amt AS credit_accrued_redeemed,
        NULL AS credit_rewards_percentage,
        t2.max_dt AS points_changed_at,
        'Cash Refund -> Wallet Credit' AS points_source,
        NULLIF(t2.employee_key, 0) AS employee_id,
        CONCAT(TRIM(emp.firstname), ' ', TRIM(emp.lastname)) AS employee_name,
        CASE WHEN o.date_added = fo.min_date THEN 'TRUE' ELSE 'FALSE' END AS is_new_customer,
        'Credit: cash refund issued as wallet credit' AS description,
        2 AS type,
        CONCAT(TRIM(causer.firstname), ' ', TRIM(causer.lastname)) AS causer,
        t2.any_comment AS comments,
        0 AS expired,
        NULL AS expiration_date,
        0 AS redeemed,
        t2.min_created AS created_at,
        t2.max_updated AS last_updated
    FROM (
        SELECT
            cwl.order_id,
            cwl.customer_id,
            SUM(cwl.amount) AS sum_amt,
            MAX(cwl.id) AS max_id,
            MAX(cwl.transaction_date) AS max_dt,
            NULLIF(COALESCE(MAX(vo.user_id), MAX(cwl.updated_by_admin)), 0) AS employee_key,
            MIN(cwl.createdAt) AS min_created,
            MAX(cwl.updatedAt) AS max_updated,
            MAX(cwl.comment) AS any_comment
        FROM customer_wallet_logs cwl
        LEFT JOIN (
            SELECT order_id, MAX(user_id) AS user_id
            FROM void_orders
            GROUP BY order_id
        ) vo ON vo.order_id = cwl.order_id
        WHERE cwl.customer_id = ?
          AND cwl.type = 2
          AND cwl.is_earned = 1
          AND cwl.is_gift_card_transaction = 0
          AND cwl.amount <> 0
          AND COALESCE(cwl.is_cash_conversion,0) = 1
        GROUP BY cwl.order_id, cwl.customer_id
    ) t2
    LEFT JOIN oc_order o ON o.order_id = t2.order_id
    LEFT JOIN domains d ON d.id = o.domain_id
    LEFT JOIN oc_customer emp ON emp.customer_id = t2.employee_key
    LEFT JOIN oc_customer causer ON causer.customer_id = t2.customer_id
    LEFT JOIN (
        SELECT customer_id, MIN(date_added) AS min_date
        FROM oc_order
        GROUP BY customer_id
    ) fo ON fo.customer_id = t2.customer_id
    WHERE t2.sum_amt > 0
      AND (
            ? IS NULL
            OR EXISTS (
                SELECT 1
                FROM customer_wallet_logs cwlx
                WHERE cwlx.id = ?
                  AND cwlx.customer_id = t2.customer_id
                  AND cwlx.order_id = t2.order_id
                  AND cwlx.type = 2
                  AND cwlx.is_earned = 1
                  AND cwlx.is_gift_card_transaction = 0
                  AND cwlx.amount <> 0
                  AND COALESCE(cwlx.is_cash_conversion,0) = 1
            )
      )

) final ON final.customer_id = c.customer_id
WHERE c.country_code = 1
  AND c.customer_id = ?
ORDER BY final.points_changed_at DESC, final.wallet_transaction_id DESC";

        $bindings = [
            $this->customerId,                      // Part 1A: cwl.customer_id = ?
            $this->walletLogId, $this->walletLogId, // Part 1A: (? IS NULL OR cwl.id = ?)
            $this->customerId,                      // Part 1B inner: cwl.customer_id = ?
            $this->walletLogId, $this->walletLogId, // Part 1B: WHERE ? IS NULL OR EXISTS cwlx.id = ?
            $this->customerId, $this->customerId,    // Part 2 t2 + r
            $this->walletLogId, $this->walletLogId, // Part 2 EXISTS
            $this->customerId, $this->customerId,   // Part 3 t2 + r
            $this->walletLogId, $this->walletLogId, // Part 3 EXISTS
            $this->customerId,                      // Part 4 t2
            $this->walletLogId, $this->walletLogId, // Part 4 EXISTS
            $this->customerId,                      // Final: c.customer_id = ?
        ];

        return [
            'query' => $query,
            'bindings' => $bindings,
        ];
    }
}

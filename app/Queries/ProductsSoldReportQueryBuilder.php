<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;

class ProductsSoldReportQueryBuilder
{
    private ?int $receiptId = null;
    private ?int $orderId = null;
    private static ?string $selectSql = null;

    public function setReceiptId(int $receiptId): self
    {
        $this->receiptId = $receiptId;
        return $this;
    }

    public function setOrderId(?int $orderId): self
    {
        $this->orderId = $orderId;
        return $this;
    }

    /**
     * Return the exact SELECT query (embedded, matches mysql_raw_query/products_sold_query.sql from SELECT onward).
     */

    private function getSelectSql(): string
    {
        if (self::$selectSql !== null) return self::$selectSql;
        self::$selectSql = <<<'EOSQL'
SELECT
  base.order_id,
  base.receipt_id,

  CASE
    WHEN base.is_void = 1 THEN 'Void'
    WHEN base.receipt_type = 'RETURN_RECEIPT'    THEN 'Refund'
    WHEN base.receipt_type = 'EXCHANGE_RECEIPT'  THEN 'Exchange'
    WHEN base.receipt_type = 'PURCHASE_RECEIPT'  THEN 'Exchange Purchase'
    WHEN base.receipt_type = 'TRANSACTION'       THEN 'Purchase'
    ELSE 'Purchase'
  END AS transaction_type,

  CASE WHEN base.order_type = 'PICK_UP' THEN 'In store' ELSE base.order_type END AS order_type,

  COALESCE(rmeta.stf_id_json, base.sent_to_fulfillment_by_id) AS sent_to_fulfillment_by_id,
  CASE
    WHEN base.is_weedmap = 1 THEN 'Weedmaps'
    ELSE COALESCE(
      CONCAT(TRIM(emp_stf.firstname), ' ', TRIM(emp_stf.lastname)),
      base.sent_to_fulfillment_by
    )
  END AS sent_to_fulfillment_by,

  base.updated_at_utc AS updated_at_utc,
  base.receipt_generated_at_utc,
  base.receipt_generated_at,
  base.order_received_at_utc,
  base.order_received_at,

  sob_fulfilled.packed_by AS fulfilled_by_id,
  CONCAT(TRIM(dri.firstname), ' ', TRIM(dri.lastname)) AS fulfilled_by,

  base.fulfillment_began_at_utc,
  base.fulfillment_began_at,
  base.fulfilled_at_utc,
  base.fulfilled_at,

  CASE
    WHEN base.order_type = 'DELIVERY'
      THEN CONCAT(TRIM(sold_by_driver.firstname), ' ', TRIM(sold_by_driver.lastname))
    WHEN base.order_type IN ('PICK_UP','WALK_IN')
      THEN CONCAT(TRIM(sold_by_admin.firstname), ' ', TRIM(sold_by_admin.lastname))
    ELSE NULL
  END AS sold_by,

  base.completed_at,
  base.delivered_by_id,
  base.delivered_by,

  base.customer_id,
  base.customer_name,
  base.groups,
  base.purchase_type,
  base.customer_medical_id,
  base.customer_address,
  base.customer_city,
  base.customer_zipcode,
  base.customer_state,
  base.caregiver_name,
  base.caregiver_medical_id,

  base.store_id,
  base.store_name,

  CASE WHEN base.order_source = 'Pick Up' THEN 'In Store' ELSE base.order_source END AS order_source,
  base.sub_order_sources,

  rmeta.budtender_id_json AS budtender_id,
  CONCAT(TRIM(bud.firstname), ' ', TRIM(bud.lastname)) AS budtender_name,

  rp.product_id,

  p.external_erp_id AS erp_id,
  p.sku            AS erp_name,
  p.tag            AS tag,
  p.manufacturer   AS manufacturer,

  rp.product_name,
  rp.brand,
  rp.product_weight,
  rp.weight_volume,
  rp.unit_of_measure,
  rp.product_type,
  rp.metrc_tag,
  rp.package_tag,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.product_quantity,0)) ELSE rp.product_quantity END AS product_quantity,

  pst.name AS strain_species,
  cat_map.category_name AS category,

  CASE
    WHEN base.receipt_type IN ('TRANSACTION','PURCHASE_RECEIPT') THEN NULL
    ELSE COALESCE(soi_return_counts.seal_broken_unit_count, 0)
  END AS seal_broken_unit_count,

  CASE
    WHEN base.receipt_type IN ('TRANSACTION','PURCHASE_RECEIPT') THEN NULL
    ELSE COALESCE(soi_return_counts.left_store_unit_count, 0)
  END AS left_store_unit_count,

  CASE
    WHEN base.receipt_type IN ('TRANSACTION','PURCHASE_RECEIPT') THEN NULL
    ELSE COALESCE(soi_return_counts.unsellable_unit_count, 0)
  END AS unsellable_unit_count,

  CASE
    WHEN base.is_void = 1 THEN -ABS(ROUND(
      CASE
        WHEN NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0) IS NULL THEN NULL
        ELSE
          (
            CASE
              WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
                COALESCE(vp.amount, 0) *
                (
                  -1 * GREATEST(
                    ABS(COALESCE(rp.product_quantity, 0))
                    - COALESCE(soi_return_counts.unsellable_unit_count, 0),
                    0
                  )
                )
              ELSE
                COALESCE(vp.amount, 0) * COALESCE(rp.product_quantity, 0)
            END
          ) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0)
      END,
      4
    ))
    ELSE ROUND(
      CASE
        WHEN NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0) IS NULL THEN NULL
        ELSE
          (
            CASE
              WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
                COALESCE(vp.amount, 0) *
                (
                  -1 * GREATEST(
                    ABS(COALESCE(rp.product_quantity, 0))
                    - COALESCE(soi_return_counts.unsellable_unit_count, 0),
                    0
                  )
                )
              ELSE
                COALESCE(vp.amount, 0) * COALESCE(rp.product_quantity, 0)
            END
          ) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0)
      END,
      4
    )
  END AS unit_cost,

  CASE
    WHEN base.is_void = 1 THEN -ABS(
      CASE
        WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
          ROUND(
            COALESCE(vp.amount, 0) *
            (
              -1 * GREATEST(
                ABS(COALESCE(rp.product_quantity, 0))
                - COALESCE(soi_return_counts.unsellable_unit_count, 0),
                0
              )
            ),
            2
          )
        ELSE
          ROUND(COALESCE(vp.amount, 0) * COALESCE(rp.product_quantity, 0), 2)
      END
    )
    ELSE
      CASE
        WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
          ROUND(
            COALESCE(vp.amount, 0) *
            (
              -1 * GREATEST(
                ABS(COALESCE(rp.product_quantity, 0))
                - COALESCE(soi_return_counts.unsellable_unit_count, 0),
                0
              )
            ),
            2
          )
        ELSE
          ROUND(COALESCE(vp.amount, 0) * COALESCE(rp.product_quantity, 0), 2)
      END
  END AS line_cost,

  CASE
    WHEN base.is_void = 1 THEN -ABS(ROUND(
      COALESCE((
        SELECT SUM(cost_rows.calc_line_cost)
        FROM (
          SELECT
            g.receipt_id,
            ROUND(
              COALESCE(vp2.amount, 0) *
              CASE
                WHEN g.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
                  -1 * GREATEST(ABS(g.product_quantity) - COALESCE(u.unsellable_unit_count, 0), 0)
                ELSE
                  g.product_quantity
              END,
              2
            ) AS calc_line_cost
          FROM (
            SELECT
              t.receipt_id,
              t.product_id,
              t.package_tag,
              MAX(t.receipt_type) AS receipt_type,
              SUM(t.product_quantity) AS product_quantity,
              MAX(t.vendor_purchase_id) AS vendor_purchase_id
            FROM (
              SELECT
                r2.id AS receipt_id,
                JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) AS receipt_type,
                CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))),'0') AS UNSIGNED) AS product_id,
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].packageTag'))), 'null') AS package_tag,
                (
                  CASE
                    WHEN JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT')
                    THEN -1 ELSE 1
                  END
                ) * COALESCE(
                  CAST(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].quantity'))) AS DECIMAL(10,2)),
                  0
                ) AS product_quantity,
                COALESCE(
                  CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED),
                  (
                    SELECT CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.products[', j.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED)
                    FROM (
                      SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                      UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                      UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                      UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                      UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                      UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                      UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                      UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                      UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                      UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
                    ) j
                    WHERE j.n < JSON_LENGTH(r2.payload, '$.products')
                      AND CAST(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.products[', j.n, '].product_id'))) AS UNSIGNED)
                          = CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))),'0') AS UNSIGNED)
                    LIMIT 1
                  )
                ) AS vendor_purchase_id
              FROM order_receipt_payloads r2
              JOIN (
                SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
              ) idx2 ON idx2.n < JSON_LENGTH(r2.payload, '$.reporting.products')
              WHERE r2.order_id = @order_id
            ) t
            GROUP BY
              t.receipt_id,
              t.product_id,
              t.package_tag
          ) g
          LEFT JOIN (
            SELECT
              soi.order_receipt_payload_id AS receipt_id,
              oop.product_id,
              pkg.package_tag,
              COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 OR soi.left_store = 1 THEN soi.id END) AS unsellable_unit_count
            FROM schedule_order_inventory soi
            JOIN oc_order_product oop
              ON oop.order_product_id = soi.order_product_id
             AND oop.order_id = soi.order_id
            LEFT JOIN (
              SELECT DISTINCT
                r3.id AS receipt_id,
                CAST(
                  COALESCE(
                    JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].productId'))),
                    '0'
                  ) AS UNSIGNED
                ) AS product_id,
                NULLIF(
                  JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].packageTag'))),
                  'null'
                ) AS package_tag
              FROM order_receipt_payloads r3
              JOIN (
                SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
              ) idx3
                ON idx3.n < JSON_LENGTH(r3.payload, '$.reporting.products')
              WHERE r3.order_id = @order_id
                AND (@receipt_id IS NULL OR r3.id = @receipt_id)
            ) pkg
              ON pkg.receipt_id = soi.order_receipt_payload_id
             AND pkg.product_id = oop.product_id
            WHERE soi.order_id = @order_id
              AND soi.order_receipt_payload_id IS NOT NULL
              AND soi.return_type = 'RETURN'
              AND (@receipt_id IS NULL OR soi.order_receipt_payload_id = @receipt_id)
            GROUP BY
              soi.order_receipt_payload_id,
              oop.product_id,
              pkg.package_tag
          ) u
            ON u.receipt_id = g.receipt_id
           AND u.product_id = g.product_id
           AND (
             (u.package_tag IS NULL AND g.package_tag IS NULL)
             OR u.package_tag = g.package_tag
           )
          LEFT JOIN vendor_purchase vp2
            ON vp2.id = g.vendor_purchase_id
        ) cost_rows
        WHERE cost_rows.receipt_id = base.receipt_id
      ), 0),
      2
    ))
    ELSE ROUND(
      COALESCE((
        SELECT SUM(cost_rows.calc_line_cost)
        FROM (
          SELECT
            g.receipt_id,
            ROUND(
              COALESCE(vp2.amount, 0) *
              CASE
                WHEN g.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
                  -1 * GREATEST(ABS(g.product_quantity) - COALESCE(u.unsellable_unit_count, 0), 0)
                ELSE
                  g.product_quantity
              END,
              2
            ) AS calc_line_cost
          FROM (
            SELECT
              t.receipt_id,
              t.product_id,
              t.package_tag,
              MAX(t.receipt_type) AS receipt_type,
              SUM(t.product_quantity) AS product_quantity,
              MAX(t.vendor_purchase_id) AS vendor_purchase_id
            FROM (
              SELECT
                r2.id AS receipt_id,
                JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) AS receipt_type,
                CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))),'0') AS UNSIGNED) AS product_id,
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].packageTag'))), 'null') AS package_tag,
                (
                  CASE
                    WHEN JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT')
                    THEN -1 ELSE 1
                  END
                ) * COALESCE(
                  CAST(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].quantity'))) AS DECIMAL(10,2)),
                  0
                ) AS product_quantity,
                COALESCE(
                  CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED),
                  (
                    SELECT CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.products[', j.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED)
                    FROM (
                      SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                      UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                      UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                      UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                      UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                      UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                      UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                      UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                      UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                      UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
                    ) j
                    WHERE j.n < JSON_LENGTH(r2.payload, '$.products')
                      AND CAST(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.products[', j.n, '].product_id'))) AS UNSIGNED)
                          = CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))),'0') AS UNSIGNED)
                    LIMIT 1
                  )
                ) AS vendor_purchase_id
              FROM order_receipt_payloads r2
              JOIN (
                SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
              ) idx2 ON idx2.n < JSON_LENGTH(r2.payload, '$.reporting.products')
              WHERE r2.order_id = @order_id
            ) t
            GROUP BY
              t.receipt_id,
              t.product_id,
              t.package_tag
          ) g
          LEFT JOIN (
            SELECT
              soi.order_receipt_payload_id AS receipt_id,
              oop.product_id,
              pkg.package_tag,
              COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 OR soi.left_store = 1 THEN soi.id END) AS unsellable_unit_count
            FROM schedule_order_inventory soi
            JOIN oc_order_product oop
              ON oop.order_product_id = soi.order_product_id
             AND oop.order_id = soi.order_id
            LEFT JOIN (
              SELECT DISTINCT
                r3.id AS receipt_id,
                CAST(
                  COALESCE(
                    JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].productId'))),
                    '0'
                  ) AS UNSIGNED
                ) AS product_id,
                NULLIF(
                  JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].packageTag'))),
                  'null'
                ) AS package_tag
              FROM order_receipt_payloads r3
              JOIN (
                SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
              ) idx3
                ON idx3.n < JSON_LENGTH(r3.payload, '$.reporting.products')
              WHERE r3.order_id = @order_id
                AND (@receipt_id IS NULL OR r3.id = @receipt_id)
            ) pkg
              ON pkg.receipt_id = soi.order_receipt_payload_id
             AND pkg.product_id = oop.product_id
            WHERE soi.order_id = @order_id
              AND soi.order_receipt_payload_id IS NOT NULL
              AND soi.return_type = 'RETURN'
              AND (@receipt_id IS NULL OR soi.order_receipt_payload_id = @receipt_id)
            GROUP BY
              soi.order_receipt_payload_id,
              oop.product_id,
              pkg.package_tag
          ) u
            ON u.receipt_id = g.receipt_id
           AND u.product_id = g.product_id
           AND (
             (u.package_tag IS NULL AND g.package_tag IS NULL)
             OR u.package_tag = g.package_tag
           )
          LEFT JOIN vendor_purchase vp2
            ON vp2.id = g.vendor_purchase_id
        ) cost_rows
        WHERE cost_rows.receipt_id = base.receipt_id
      ), 0),
      2
    )
  END AS order_cost,

  CASE
    WHEN base.is_void = 1 THEN -ABS(ROUND(
      CASE
        WHEN NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0) IS NULL THEN NULL
        ELSE
          (
            CASE
              WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
                COALESCE(p.unit_cost, 0) *
                (
                  -1 * GREATEST(
                    ABS(COALESCE(rp.product_quantity, 0))
                    - COALESCE(soi_return_counts.unsellable_unit_count, 0),
                    0
                  )
                )
              ELSE
                COALESCE(p.unit_cost, 0) * COALESCE(rp.product_quantity, 0)
            END
          ) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0)
      END,
      4
    ))
    ELSE ROUND(
      CASE
        WHEN NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0) IS NULL THEN NULL
        ELSE
          (
            CASE
              WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
                COALESCE(p.unit_cost, 0) *
                (
                  -1 * GREATEST(
                    ABS(COALESCE(rp.product_quantity, 0))
                    - COALESCE(soi_return_counts.unsellable_unit_count, 0),
                    0
                  )
                )
              ELSE
                COALESCE(p.unit_cost, 0) * COALESCE(rp.product_quantity, 0)
            END
          ) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0)
      END,
      4
    )
  END AS unit_catalog_cost,

  CASE
    WHEN base.is_void = 1 THEN -ABS(
      CASE
        WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
          ROUND(
            COALESCE(p.unit_cost, 0) *
            (
              -1 * GREATEST(
                ABS(COALESCE(rp.product_quantity, 0))
                - COALESCE(soi_return_counts.unsellable_unit_count, 0),
                0
              )
            ),
            2
          )
        ELSE
          ROUND(COALESCE(p.unit_cost,0) * COALESCE(rp.product_quantity,0), 2)
      END
    )
    ELSE
      CASE
        WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
          ROUND(
            COALESCE(p.unit_cost, 0) *
            (
              -1 * GREATEST(
                ABS(COALESCE(rp.product_quantity, 0))
                - COALESCE(soi_return_counts.unsellable_unit_count, 0),
                0
              )
            ),
            2
          )
        ELSE
          ROUND(COALESCE(p.unit_cost,0) * COALESCE(rp.product_quantity,0), 2)
      END
  END AS line_catalog_cost,

  CASE
    WHEN base.is_void = 1 THEN -ABS(ROUND(
      COALESCE((
        SELECT SUM(cost_rows.calc_line_catalog_cost)
        FROM (
          SELECT
            g.receipt_id,
            ROUND(
              COALESCE(p2.unit_cost, 0) *
              CASE
                WHEN g.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
                  -1 * GREATEST(ABS(g.product_quantity) - COALESCE(u.unsellable_unit_count, 0), 0)
                ELSE
                  g.product_quantity
              END,
              2
            ) AS calc_line_catalog_cost
          FROM (
            SELECT
              t.receipt_id,
              t.product_id,
              t.package_tag,
              MAX(t.receipt_type) AS receipt_type,
              SUM(t.product_quantity) AS product_quantity
            FROM (
              SELECT
                r2.id AS receipt_id,
                JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) AS receipt_type,
                CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))),'0') AS UNSIGNED) AS product_id,
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].packageTag'))), 'null') AS package_tag,
                (
                  CASE
                    WHEN JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT')
                    THEN -1 ELSE 1
                  END
                ) * COALESCE(
                  CAST(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].quantity'))) AS DECIMAL(10,2)),
                  0
                ) AS product_quantity
              FROM order_receipt_payloads r2
              JOIN (
                SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
              ) idx2 ON idx2.n < JSON_LENGTH(r2.payload, '$.reporting.products')
              WHERE r2.order_id = @order_id
            ) t
            GROUP BY
              t.receipt_id,
              t.product_id,
              t.package_tag
          ) g
          LEFT JOIN (
            SELECT
              soi.order_receipt_payload_id AS receipt_id,
              oop.product_id,
              pkg.package_tag,
              COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 OR soi.left_store = 1 THEN soi.id END) AS unsellable_unit_count
            FROM schedule_order_inventory soi
            JOIN oc_order_product oop
              ON oop.order_product_id = soi.order_product_id
             AND oop.order_id = soi.order_id
            LEFT JOIN (
              SELECT DISTINCT
                r3.id AS receipt_id,
                CAST(
                  COALESCE(
                    JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].productId'))),
                    '0'
                  ) AS UNSIGNED
                ) AS product_id,
                NULLIF(
                  JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].packageTag'))),
                  'null'
                ) AS package_tag
              FROM order_receipt_payloads r3
              JOIN (
                SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
              ) idx3
                ON idx3.n < JSON_LENGTH(r3.payload, '$.reporting.products')
              WHERE r3.order_id = @order_id
                AND (@receipt_id IS NULL OR r3.id = @receipt_id)
            ) pkg
              ON pkg.receipt_id = soi.order_receipt_payload_id
             AND pkg.product_id = oop.product_id
            WHERE soi.order_id = @order_id
              AND soi.order_receipt_payload_id IS NOT NULL
              AND soi.return_type = 'RETURN'
              AND (@receipt_id IS NULL OR soi.order_receipt_payload_id = @receipt_id)
            GROUP BY
              soi.order_receipt_payload_id,
              oop.product_id,
              pkg.package_tag
          ) u
            ON u.receipt_id = g.receipt_id
           AND u.product_id = g.product_id
           AND (
             (u.package_tag IS NULL AND g.package_tag IS NULL)
             OR u.package_tag = g.package_tag
           )
          LEFT JOIN products p2
            ON p2.id = g.product_id
        ) cost_rows
        WHERE cost_rows.receipt_id = base.receipt_id
      ), 0),
      2
    ))
    ELSE ROUND(
      COALESCE((
        SELECT SUM(cost_rows.calc_line_catalog_cost)
        FROM (
          SELECT
            g.receipt_id,
            ROUND(
              COALESCE(p2.unit_cost, 0) *
              CASE
                WHEN g.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
                  -1 * GREATEST(ABS(g.product_quantity) - COALESCE(u.unsellable_unit_count, 0), 0)
                ELSE
                  g.product_quantity
              END,
              2
            ) AS calc_line_catalog_cost
          FROM (
            SELECT
              t.receipt_id,
              t.product_id,
              t.package_tag,
              MAX(t.receipt_type) AS receipt_type,
              SUM(t.product_quantity) AS product_quantity
            FROM (
              SELECT
                r2.id AS receipt_id,
                JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) AS receipt_type,
                CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))),'0') AS UNSIGNED) AS product_id,
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].packageTag'))), 'null') AS package_tag,
                (
                  CASE
                    WHEN JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT')
                    THEN -1 ELSE 1
                  END
                ) * COALESCE(
                  CAST(JSON_UNQUOTE(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx2.n, '].quantity'))) AS DECIMAL(10,2)),
                  0
                ) AS product_quantity
              FROM order_receipt_payloads r2
              JOIN (
                SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
              ) idx2 ON idx2.n < JSON_LENGTH(r2.payload, '$.reporting.products')
              WHERE r2.order_id = @order_id
            ) t
            GROUP BY
              t.receipt_id,
              t.product_id,
              t.package_tag
          ) g
          LEFT JOIN (
            SELECT
              soi.order_receipt_payload_id AS receipt_id,
              oop.product_id,
              pkg.package_tag,
              COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 OR soi.left_store = 1 THEN soi.id END) AS unsellable_unit_count
            FROM schedule_order_inventory soi
            JOIN oc_order_product oop
              ON oop.order_product_id = soi.order_product_id
             AND oop.order_id = soi.order_id
            LEFT JOIN (
              SELECT DISTINCT
                r3.id AS receipt_id,
                CAST(
                  COALESCE(
                    JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].productId'))),
                    '0'
                  ) AS UNSIGNED
                ) AS product_id,
                NULLIF(
                  JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].packageTag'))),
                  'null'
                ) AS package_tag
              FROM order_receipt_payloads r3
              JOIN (
                SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
              ) idx3
                ON idx3.n < JSON_LENGTH(r3.payload, '$.reporting.products')
              WHERE r3.order_id = @order_id
                AND (@receipt_id IS NULL OR r3.id = @receipt_id)
            ) pkg
              ON pkg.receipt_id = soi.order_receipt_payload_id
             AND pkg.product_id = oop.product_id
            WHERE soi.order_id = @order_id
              AND soi.order_receipt_payload_id IS NOT NULL
              AND soi.return_type = 'RETURN'
              AND (@receipt_id IS NULL OR soi.order_receipt_payload_id = @receipt_id)
            GROUP BY
              soi.order_receipt_payload_id,
              oop.product_id,
              pkg.package_tag
          ) u
            ON u.receipt_id = g.receipt_id
           AND u.product_id = g.product_id
           AND (
             (u.package_tag IS NULL AND g.package_tag IS NULL)
             OR u.package_tag = g.package_tag
           )
          LEFT JOIN products p2
            ON p2.id = g.product_id
        ) cost_rows
        WHERE cost_rows.receipt_id = base.receipt_id
      ), 0),
      2
    )
  END AS order_catalog_cost,

  v.name           AS supplier_name,
  v.license_number AS supplier_license,

  CASE
    WHEN base.is_void = 1 THEN -ABS(ROUND(COALESCE(rp.original_price_post_tax_total, 0) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0), 2))
    ELSE ROUND(COALESCE(rp.original_price_post_tax_total, 0) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0), 2)
  END AS unit_shelf_price,

  CASE
    WHEN base.is_void = 1 THEN -ABS(ROUND(COALESCE(rp.original_price_post_tax_total, 0), 2))
    ELSE ROUND(COALESCE(rp.original_price_post_tax_total, 0), 2)
  END AS line_shelf_price,

  CASE
    WHEN base.is_void = 1 THEN -ABS(ROUND(COALESCE(rp.line_price_pre_discount_pre_tax, 0) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0), 2))
    ELSE ROUND(COALESCE(rp.line_price_pre_discount_pre_tax, 0) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0), 2)
  END AS unit_price_pre_discount_pre_tax,

  CASE
    WHEN base.is_void = 1 THEN -ABS(ROUND(COALESCE(rp.line_price_post_discount_pre_tax, 0) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0), 2))
    ELSE ROUND(COALESCE(rp.line_price_post_discount_pre_tax, 0) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0), 2)
  END AS unit_price_post_discount_pre_tax,

  CASE
    WHEN base.is_void = 1 THEN NULL
    WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ROUND(
      (
        (
          (COALESCE(rp.line_price_pre_discount_pre_tax, 0) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0))
          - COALESCE(vp.amount, 0)
        )
        / NULLIF(COALESCE(vp.amount, 0), 0)
      ) * 100,
      2
    )
  END AS original_markup_pct,

  CASE
    WHEN base.is_void = 1 THEN NULL
    WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ROUND(
      (
        (
          (COALESCE(rp.line_price_post_discount_pre_tax, 0) / NULLIF(ABS(COALESCE(rp.product_quantity, 0)), 0))
          - COALESCE(vp.amount, 0)
        )
        / NULLIF(COALESCE(vp.amount, 0), 0)
      ) * 100,
      2
    )
  END AS final_markup_pct,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.wallet_credits_earned_total,0)) ELSE base.wallet_credits_earned_total END AS wallet_credits_earned_total,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.wallet_credits_rewards_deducted_total,0)) ELSE base.wallet_credits_rewards_deducted_total END AS wallet_credits_rewards_deducted_total,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.wallet_credits_spent_share,0)) ELSE rp.wallet_credits_spent_share END AS wallet_credits_spent_share,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_total_wallet_credits_spent,0)) ELSE base.order_total_wallet_credits_spent END AS order_total_wallet_credits_spent,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.line_price_pre_discount_pre_tax,0)) ELSE rp.line_price_pre_discount_pre_tax END AS line_price_pre_discount_pre_tax,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.line_price_post_discount_pre_tax,0)) ELSE rp.line_price_post_discount_pre_tax END AS line_price_post_discount_pre_tax,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.line_loyalty_discount_amount,0)) ELSE rp.line_loyalty_discount_amount END AS line_loyalty_discount_amount,
  rp.line_loyalty_discount_percentage,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.line_next_order_discount_amount,0)) ELSE rp.line_next_order_discount_amount END AS line_next_order_discount_amount,
  rp.line_next_order_discount_percentage,

  CASE WHEN base.is_void = 1 THEN NULL ELSE rp.product_deal_id END AS product_deal_id,
  CASE WHEN base.is_void = 1 THEN NULL ELSE rp.product_deal_name END AS product_deal_name,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.product_deal_discount_amount,0)) ELSE rp.product_deal_discount_amount END AS product_deal_discount_amount,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.admin_item_discount_amount,0)) ELSE rp.admin_item_discount_amount END AS admin_item_discount_amount,
  rp.admin_item_discount_type,
  rp.admin_item_discount_reason,

  CASE WHEN base.is_void = 1 THEN NULL ELSE rp.coupon_item_discount_id END AS coupon_item_discount_id,
  CASE WHEN base.is_void = 1 THEN NULL ELSE rp.coupon_item_discount_name END AS coupon_item_discount_name,
  CASE WHEN base.is_void = 1 THEN NULL ELSE rp.coupon_item_discount_type END AS coupon_item_discount_type,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.coupon_item_discount_amount,0)) ELSE rp.coupon_item_discount_amount END AS coupon_item_discount_amount,

  CASE WHEN base.is_void = 1 THEN NULL ELSE rp.buy_get_id END AS buy_get_id,
  CASE WHEN base.is_void = 1 THEN NULL ELSE rp.buy_get_name END AS buy_get_name,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.buy_get_discount_amount,0)) ELSE rp.buy_get_discount_amount END AS buy_get_discount_amount,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.admin_cart_discount_amount,0)) ELSE rp.admin_cart_discount_amount END AS admin_cart_discount_amount,
  rp.admin_cart_discount_name,
  rp.admin_cart_discount_type,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.coupon_cart_discount_amount,0)) ELSE rp.coupon_cart_discount_amount END AS coupon_cart_discount_amount,
  rp.coupon_cart_discount_name,
  rp.coupon_cart_discount_type,
  CASE
    WHEN base.is_void = 1 THEN -ABS(
        COALESCE(rp.line_price_pre_discount_pre_tax,0) - COALESCE(rp.line_price_post_discount_pre_tax,0)
    )
    ELSE
        ROUND(
        COALESCE(rp.line_price_pre_discount_pre_tax,0) - COALESCE(rp.line_price_post_discount_pre_tax,0),
        2
    )
  END AS line_total_discounts,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.line_local_cannabis_tax,0)) ELSE rp.line_local_cannabis_tax END AS line_local_cannabis_tax,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.line_excise_tax,0)) ELSE rp.line_excise_tax END AS line_excise_tax,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.line_sales_tax,0)) ELSE rp.line_sales_tax END AS line_sales_tax,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.line_total_tax,0)) ELSE rp.line_total_tax END AS line_total_tax,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(rp.line_total_post_discount_post_tax,0)) ELSE rp.line_total_post_discount_post_tax END AS line_total_post_discount_post_tax,

  room.room_id,
  room.room_name,

  drawer.drawer_id,
  drawer.drawer_name,
  drawer.checked_in_at_utc,
  CONVERT_TZ(drawer.checked_in_at_utc, 'UTC','America/Los_Angeles') AS checked_in_at,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_quantity,0)) ELSE base.order_quantity END AS order_quantity,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_pre_discount_pre_tax_total,0)) ELSE base.order_pre_discount_pre_tax_total END AS order_pre_discount_pre_tax_total,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_total_post_discount_pre_tax_total,0)) ELSE base.order_total_post_discount_pre_tax_total END AS order_total_post_discount_pre_tax_total,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_cart_level_discounts,0)) ELSE base.order_cart_level_discounts END AS order_cart_level_discounts,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_total_item_level_discounts,0)) ELSE base.order_total_item_level_discounts END AS order_total_item_level_discounts,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_loyalty_discount_amount,0)) ELSE base.order_loyalty_discount_amount END AS order_loyalty_discount_amount,
  base.order_loyalty_discount_percentage,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_next_order_discount_amount,0)) ELSE base.order_next_order_discount_amount END AS order_next_order_discount_amount,
  base.order_next_order_discount_percentage,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_total_discounts,0)) ELSE base.order_total_discounts END AS order_total_discounts,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_total_taxes,0)) ELSE base.order_total_taxes END AS order_total_taxes,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_total_local_cannabis_tax,0)) ELSE base.order_total_local_cannabis_tax END AS order_total_local_cannabis_tax,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_total_excise_tax,0)) ELSE base.order_total_excise_tax END AS order_total_excise_tax,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_total_sales_tax,0)) ELSE base.order_total_sales_tax END AS order_total_sales_tax,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(base.order_total_collected_post_discount_post_tax_post_fees,0)) ELSE base.order_total_collected_post_discount_post_tax_post_fees END AS order_total_collected_post_discount_post_tax_post_fees,

  CASE WHEN base.is_void = 1 THEN -ABS(IFNULL(wl.gift_cards_sold, 0)) ELSE IFNULL(wl.gift_cards_sold, 0) END AS order_gift_cards_sold,
  CASE WHEN base.is_void = 1 THEN -ABS(IFNULL(wl.gift_cards_received, 0)) ELSE IFNULL(wl.gift_cards_received, 0) END AS order_gift_cards_received,

  CASE
    WHEN base.is_void = 1 THEN 0
    ELSE base.order_cash_received
  END AS order_cash_received,

  CASE
    WHEN base.is_void = 1 THEN 0
    WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
    ELSE COALESCE(ptl.debit_received_store, 0)
  END AS order_debit_received,

  CASE
    WHEN base.is_void = 1 THEN 0
    WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
    ELSE COALESCE(ptl.debit_fee, 0)
  END AS order_debit_fee,

  CASE
    WHEN base.is_void = 1 THEN 0
    WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
    ELSE COALESCE(ptl.debit_change_given, 0)
  END AS order_debit_change_given,

  CASE
  WHEN base.is_void = 1 THEN -ABS(ROUND(COALESCE(base.order_cash_change_due, 0), 2))
  WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
  WHEN COALESCE(ptl.debit_received_store, 0) > 0 THEN 0
  ELSE ROUND(COALESCE(base.order_cash_change_due, 0), 2)
END AS order_cash_change_given,

CASE
  WHEN base.is_void = 1 THEN -ABS(ROUND(
    (CASE
       WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
       WHEN COALESCE(ptl.debit_received_store, 0) > 0 THEN 0
       ELSE COALESCE(base.order_cash_change_due, 0)
     END)
    +
    (CASE
       WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
       ELSE COALESCE(ptl.debit_change_given, 0)
     END),
    2
  ))
  ELSE ROUND(
    (CASE
       WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
       WHEN COALESCE(ptl.debit_received_store, 0) > 0 THEN 0
       ELSE COALESCE(base.order_cash_change_due, 0)
     END)
    +
    (CASE
       WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
       ELSE COALESCE(ptl.debit_change_given, 0)
     END),
    2
  )
END AS order_total_change_given,

  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(pay.credit_received,0)) ELSE pay.credit_received END AS order_credit_received,
  CASE WHEN base.is_void = 1 THEN -ABS(COALESCE(pay.other_received,0)) ELSE pay.other_received END AS order_other_received,

  CASE
    WHEN base.is_void = 1 THEN NULL
    WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN '0'
    ELSE COALESCE(ptl.last_4_of_debit_card, '0')
  END AS order_last_4_of_debit_card,
  
  CASE
    WHEN base.is_void = 1 THEN 0
    WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
    ELSE COALESCE(ptl.debit_tip, 0)
  END AS order_debit_tip,

  base.void_timestamp,
  base.voided_by,
  base.voided_by_id,
  base.void_reason,
  base.void_notes

FROM
(
  SELECT
    o.order_id,
    o.order_type,
    o.is_void,
    o.is_weedmap,

    receipt.receipt_id,
    receipt.receipt_type,
    receipt.updated_at_utc,

    receipt.receipt_generated_at_utc,
    CONVERT_TZ(receipt.receipt_generated_at_utc, 'UTC','America/Los_Angeles') AS receipt_generated_at,

    receipt.order_total_wallet_credits_spent,
    receipt.wallet_credits_earned_total,
    receipt.wallet_credits_rewards_deducted_total,

    receipt.order_cash_received,
    receipt.order_debit_received,
    receipt.order_cash_change_due,

    receipt.order_quantity,
    receipt.order_pre_discount_pre_tax_total,
    receipt.order_total_post_discount_pre_tax_total,
    receipt.order_cart_level_discounts,
    receipt.order_total_item_level_discounts,

    receipt.order_loyalty_discount_amount,
    receipt.order_loyalty_discount_percentage,
    receipt.order_next_order_discount_amount,
    receipt.order_next_order_discount_percentage,

    receipt.order_total_discounts,

    receipt.order_total_taxes,
    receipt.order_total_local_cannabis_tax,
    receipt.order_total_excise_tax,
    receipt.order_total_sales_tax,
    receipt.order_total_collected_post_discount_post_tax_post_fees,

    c.customer_id AS customer_id,

    oi.inventory_pack_id AS sent_to_fulfillment_by_id,
    CASE
      WHEN o.is_weedmap = 1 THEN 'Weedmaps'
      ELSE CONCAT(TRIM(emp.firstname), ' ', TRIM(emp.lastname))
    END AS sent_to_fulfillment_by,

    o.delivered_datetime AS order_received_at_utc,
    CONVERT_TZ(o.delivered_datetime, 'UTC', 'America/Los_Angeles') AS order_received_at,

    o.date_added AS fulfillment_began_at_utc,
    CONVERT_TZ(o.date_added, 'UTC', 'America/Los_Angeles') AS fulfillment_began_at,

    o.delivered_datetime AS fulfilled_at_utc,
    CONVERT_TZ(o.delivered_datetime, 'UTC', 'America/Los_Angeles') AS fulfilled_at,

    CONVERT_TZ(
      CASE WHEN o.delivered_datetime IS NOT NULL AND o.order_status_id = 4 THEN o.delivered_datetime ELSE NULL END,
      'UTC','America/Los_Angeles'
    ) AS completed_at,

    o.driver_id AS delivered_by_id,
    CONCAT(TRIM(driver_phone_number.firstname), ' ', TRIM(driver_phone_number.lastname)) AS delivered_by,

    CONCAT(TRIM(c.firstname), ' ', TRIM(c.lastname)) AS customer_name,
    ur.user_role_name AS groups,

    CASE
      WHEN c.customer_usage_type = 1 THEN 'REC'
      WHEN c.customer_usage_type IN (2,3) THEN 'MED'
      ELSE NULL
    END AS purchase_type,

    c.medical_id_number AS customer_medical_id,
    SUBSTRING_INDEX(SUBSTRING_INDEX(a.address_1, ", ", 1), ", ", -1) AS customer_address,
    a.city AS customer_city,
    IFNULL(a.zipcode, a.postcode) AS customer_zipcode,
    
    CASE
        WHEN a.state IS NULL OR TRIM(a.state) = '' THEN NULL

        WHEN UPPER(TRIM(a.state)) IN ('AL', 'ALABAMA') THEN 'AL'
        WHEN UPPER(TRIM(a.state)) IN ('AK', 'ALASKA') THEN 'AK'
        WHEN UPPER(TRIM(a.state)) IN ('AZ', 'ARIZONA') THEN 'AZ'
        WHEN UPPER(TRIM(a.state)) IN ('AR', 'ARKANSAS') THEN 'AR'
        WHEN UPPER(TRIM(a.state)) IN ('CA', 'CALIFORNIA') THEN 'CA'
        WHEN UPPER(TRIM(a.state)) IN ('CO', 'COLORADO') THEN 'CO'
        WHEN UPPER(TRIM(a.state)) IN ('CT', 'CONNECTICUT') THEN 'CT'
        WHEN UPPER(TRIM(a.state)) IN ('DE', 'DELAWARE') THEN 'DE'
        WHEN UPPER(TRIM(a.state)) IN ('FL', 'FLORIDA') THEN 'FL'
        WHEN UPPER(TRIM(a.state)) IN ('GA', 'GEORGIA') THEN 'GA'
        WHEN UPPER(TRIM(a.state)) IN ('HI', 'HAWAII') THEN 'HI'
        WHEN UPPER(TRIM(a.state)) IN ('ID', 'IDAHO') THEN 'ID'
        WHEN UPPER(TRIM(a.state)) IN ('IL', 'ILLINOIS') THEN 'IL'
        WHEN UPPER(TRIM(a.state)) IN ('IN', 'INDIANA') THEN 'IN'
        WHEN UPPER(TRIM(a.state)) IN ('IA', 'IOWA') THEN 'IA'
        WHEN UPPER(TRIM(a.state)) IN ('KS', 'KANSAS') THEN 'KS'
        WHEN UPPER(TRIM(a.state)) IN ('KY', 'KENTUCKY') THEN 'KY'
        WHEN UPPER(TRIM(a.state)) IN ('LA', 'LOUISIANA') THEN 'LA'
        WHEN UPPER(TRIM(a.state)) IN ('ME', 'MAINE') THEN 'ME'
        WHEN UPPER(TRIM(a.state)) IN ('MD', 'MARYLAND') THEN 'MD'
        WHEN UPPER(TRIM(a.state)) IN ('MA', 'MASSACHUSETTS') THEN 'MA'
        WHEN UPPER(TRIM(a.state)) IN ('MI', 'MICHIGAN') THEN 'MI'
        WHEN UPPER(TRIM(a.state)) IN ('MN', 'MINNESOTA') THEN 'MN'
        WHEN UPPER(TRIM(a.state)) IN ('MS', 'MISSISSIPPI') THEN 'MS'
        WHEN UPPER(TRIM(a.state)) IN ('MO', 'MISSOURI') THEN 'MO'
        WHEN UPPER(TRIM(a.state)) IN ('MT', 'MONTANA') THEN 'MT'
        WHEN UPPER(TRIM(a.state)) IN ('NE', 'NEBRASKA') THEN 'NE'
        WHEN UPPER(TRIM(a.state)) IN ('NV', 'NEVADA') THEN 'NV'
        WHEN UPPER(TRIM(a.state)) IN ('NH', 'NEW HAMPSHIRE') THEN 'NH'
        WHEN UPPER(TRIM(a.state)) IN ('NJ', 'NEW JERSEY') THEN 'NJ'
        WHEN UPPER(TRIM(a.state)) IN ('NM', 'NEW MEXICO') THEN 'NM'
        WHEN UPPER(TRIM(a.state)) IN ('NY', 'NEW YORK') THEN 'NY'
        WHEN UPPER(TRIM(a.state)) IN ('NC', 'NORTH CAROLINA') THEN 'NC'
        WHEN UPPER(TRIM(a.state)) IN ('ND', 'NORTH DAKOTA') THEN 'ND'
        WHEN UPPER(TRIM(a.state)) IN ('OH', 'OHIO') THEN 'OH'
        WHEN UPPER(TRIM(a.state)) IN ('OK', 'OKLAHOMA') THEN 'OK'
        WHEN UPPER(TRIM(a.state)) IN ('OR', 'OREGON') THEN 'OR'
        WHEN UPPER(TRIM(a.state)) IN ('PA', 'PENNSYLVANIA') THEN 'PA'
        WHEN UPPER(TRIM(a.state)) IN ('RI', 'RHODE ISLAND') THEN 'RI'
        WHEN UPPER(TRIM(a.state)) IN ('SC', 'SOUTH CAROLINA') THEN 'SC'
        WHEN UPPER(TRIM(a.state)) IN ('SD', 'SOUTH DAKOTA') THEN 'SD'
        WHEN UPPER(TRIM(a.state)) IN ('TN', 'TENNESSEE') THEN 'TN'
        WHEN UPPER(TRIM(a.state)) IN ('TX', 'TEXAS') THEN 'TX'
        WHEN UPPER(TRIM(a.state)) IN ('UT', 'UTAH') THEN 'UT'
        WHEN UPPER(TRIM(a.state)) IN ('VT', 'VERMONT') THEN 'VT'
        WHEN UPPER(TRIM(a.state)) IN ('VA', 'VIRGINIA') THEN 'VA'
        WHEN UPPER(TRIM(a.state)) IN ('WA', 'WASHINGTON') THEN 'WA'
        WHEN UPPER(TRIM(a.state)) IN ('WV', 'WEST VIRGINIA') THEN 'WV'
        WHEN UPPER(TRIM(a.state)) IN ('WI', 'WISCONSIN') THEN 'WI'
        WHEN UPPER(TRIM(a.state)) IN ('WY', 'WYOMING') THEN 'WY'
        WHEN UPPER(TRIM(a.state)) IN ('DC', 'DISTRICT OF COLUMBIA', 'WASHINGTON DC', 'WASHINGTON, DC') THEN 'DC'

    ELSE UPPER(TRIM(a.state))
    END AS customer_state,

    NULL AS caregiver_name,
    NULL AS caregiver_medical_id,

    dpos.id AS store_id,
    dpos.display_name AS store_name,

    CASE
      WHEN o.order_type = 'PICK_UP' THEN 'Pick Up'
      WHEN op_flags.has_asap = 1 THEN 'ASAP'
      WHEN op_flags.has_sched = 1 THEN 'Scheduled'
      WHEN o.placed_by_admin = 1 THEN 'Admin'
      WHEN dpos.name LIKE '%weedmaps%' THEN 'Weedmaps'
    END AS order_source,

    op_flags.sub_order_sources AS sub_order_sources,

    vo.created_at AS void_timestamp,
    CONCAT(TRIM(voided.firstname), ' ', TRIM(voided.lastname)) AS voided_by,
    vo.user_id AS voided_by_id,
    vo.reason AS void_reason,
    vo.notes AS void_notes

  FROM oc_order o
  INNER JOIN oc_address a ON a.address_id = o.address_id
  INNER JOIN oc_customer c ON c.customer_id = o.customer_id AND c.country_code = 1
  INNER JOIN domains dpos ON dpos.id = o.domain_id AND dpos.is_pos = 1
  LEFT JOIN user_roles ur ON ur.id = c.user_role_id
  LEFT JOIN driver_phone_number ON driver_phone_number.id = o.driver_id

  JOIN (
    SELECT
      rb.*,
      (
        CASE
          WHEN rb.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
            rb.order_cart_level_discounts
          ELSE
            ROUND(rb.order_pre_discount_pre_tax_total - rb.order_total_post_discount_pre_tax_total, 2)
        END
      ) AS order_total_discounts
    FROM (
      SELECT
        r.order_id,
        r.id AS receipt_id,
        r.updated_at AS updated_at_utc,

        COALESCE(
          STR_TO_DATE(REPLACE(LEFT(r.receipt_generated_at, 19), 'T',' '), '%Y-%m-%d %H:%i:%s'),
          r.created_at,
          r.updated_at
        ) AS receipt_generated_at_utc,

        JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) AS receipt_type,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1
          ELSE 1
        END AS sign_mult,

        (
          (CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1 ELSE 1 END)
          *
          CAST(
            REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.creditsSpent')),'0'),'$',''),',',''),'-','')
            AS DECIMAL(10,2)
          )
        ) AS order_total_wallet_credits_spent,

        ABS(
          (
            (CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1 ELSE 1 END)
            *
            CAST(
              REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.creditsEarned')),'0'),'$',''),',',''),'-','')
              AS DECIMAL(10,2)
            )
          )
        ) AS wallet_credits_earned_total,

        (
          (CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1 ELSE 1 END)
          *
          ABS(
            CAST(
              REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.creditBackRewardDeducted')),'0'),'$',''),',',''), ' ', '')
              AS DECIMAL(10,2)
            )
          )
        ) AS wallet_credits_rewards_deducted_total,

        (
          CASE
            WHEN JSON_SEARCH(r.payload,'one','PRE-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]') IS NOT NULL THEN
              COALESCE(
                CAST(
                  REPLACE(REPLACE(REPLACE(
                    COALESCE(
                      JSON_UNQUOTE(
                        JSON_EXTRACT(
                          r.payload,
                          REPLACE(
                            JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','PRE-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]')),
                            '][0]','][1]'
                          )
                        )
                      ),
                      '0'
                    ),
                    '$',''
                  ),',',''),
                  ' ',''
                  ) AS DECIMAL(10,2)
                ),
                0
              )
            WHEN JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]') IS NOT NULL THEN
              COALESCE(
                CAST(
                  REPLACE(REPLACE(REPLACE(
                    COALESCE(
                      JSON_UNQUOTE(
                        JSON_EXTRACT(
                          r.payload,
                          REPLACE(
                            JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]')),
                            '][0]','][1]'
                          )
                        )
                      ),
                      '0'
                    ),
                    '$',''
                  ),',',''),
                  ' ',''
                  ) AS DECIMAL(10,2)
                ),
                0
              )
            ELSE
              (
                COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.subtotal') AS DECIMAL(10,2)), 0)
                + COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.wallet.credit') AS DECIMAL(10,2)), 0)
              )
          END
        ) AS order_pre_discount_pre_tax_total,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              COALESCE(
                CASE
                  WHEN JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]') IS NULL THEN NULL
                  ELSE CAST(
                    REPLACE(REPLACE(REPLACE(
                      COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                        r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'0'),
                      '$',''
                    ),',',''),' ','')
                    AS DECIMAL(10,2)
                  )
                END,
                CASE
                  WHEN JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]') IS NULL THEN NULL
                  ELSE CAST(
                    REPLACE(REPLACE(REPLACE(
                      COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                        r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'0'),
                      '$',''
                    ),',',''),' ','')
                    AS DECIMAL(10,2)
                  )
                END,
                0
              )
            ELSE
              (
                COALESCE(
                  CASE
                    WHEN JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]') IS NULL THEN NULL
                    ELSE CAST(
                      REPLACE(REPLACE(REPLACE(
                        COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                          r.payload,
                          REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]')),'][0]','][1]')
                        )),'0'),
                        '$',''
                      ),',',''),' ','')
                      AS DECIMAL(10,2)
                    )
                  END,
                  CASE
                    WHEN JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]') IS NULL THEN NULL
                    ELSE CAST(
                      REPLACE(REPLACE(REPLACE(
                        COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                          r.payload,
                          REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]')),'][0]','][1]')
                        )),'0'),
                        '$',''
                      ),',',''),' ','')
                      AS DECIMAL(10,2)
                    )
                  END,
                  (
                    COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.subtotal') AS DECIMAL(10,2)), 0)
                    + COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.wallet.credit') AS DECIMAL(10,2)), 0)
                  )
                )
              )
          END
        ) AS order_total_post_discount_pre_tax_total,

        (
  CASE
    WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
      -1 * ABS(
        CASE
          WHEN JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]') IS NULL THEN 0
          ELSE COALESCE(
            CAST(
              REPLACE(REPLACE(REPLACE(
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                  r.payload,
                  REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]')),'][0]','][1]')
                )),'0'),
                '$',''
              ),',',''),' ','')
              AS DECIMAL(10,2)
            ),
            0
          )
        END
      )

    WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) = 'PURCHASE_RECEIPT' THEN
      ABS(
        CASE
          WHEN JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]') IS NULL THEN 0
          ELSE COALESCE(
            CAST(
              REPLACE(REPLACE(REPLACE(
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                  r.payload,
                  REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]')),'][0]','][1]')
                )),'0'),
                '$',''
              ),',',''),' ','')
              AS DECIMAL(10,2)
            ),
            0
          )
        END
      )

    ELSE
      COALESCE((
        SELECT SUM(COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', i.n, '].discounts.coupons.cartLevel.discountAmount')) AS DECIMAL(10,2)), 0))
        FROM (
          SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
          UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
          UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
          UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
          UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
          UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
          UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
          UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
          UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
          UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
        ) i
        WHERE i.n < JSON_LENGTH(r.payload,'$.reporting.products')
      ), 0)
  END
) AS order_cart_level_discounts,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
            ELSE
              COALESCE((
                SELECT SUM(COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', i.n, '].discounts.coupons.itemLevel.discountAmount')) AS DECIMAL(10,2)), 0))
                FROM (
                  SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                  UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                  UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                  UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                  UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                  UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
                  UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
                  UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
                  UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
                  UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
                ) i
                WHERE i.n < JSON_LENGTH(r.payload,'$.reporting.products')
              ), 0)
          END
        ) AS order_total_item_level_discounts,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
          ELSE ABS(
            CAST(
              REPLACE(REPLACE(REPLACE(REPLACE(
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.loyaltyDiscountTotal')),'0'),
                '$',''
              ),',',''),' ',''),'+','')
              AS DECIMAL(10,2)
            )
          )
        END AS order_loyalty_discount_amount,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
          ELSE CAST(
            REPLACE(REPLACE(REPLACE(
              COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.loyaltyDiscountPercentage')),'0'),
              '%',''
            ),' ',''),'+','')
            AS DECIMAL(10,2)
          )
        END AS order_loyalty_discount_percentage,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
          ELSE ABS(
            CAST(
              REPLACE(REPLACE(REPLACE(REPLACE(
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.nextOrderDiscountTotal')),'0'),
                '$',''
              ),',',''),' ',''),'+','')
              AS DECIMAL(10,2)
            )
          )
        END AS order_next_order_discount_amount,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
          ELSE CAST(
            REPLACE(REPLACE(REPLACE(
              COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.nextOrderDiscountPercentage')),'0'),
              '%',''
            ),' ',''),'+','')
            AS DECIMAL(10,2)
          )
        END AS order_next_order_discount_percentage,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              (
                (CASE WHEN JSON_SEARCH(r.payload,'one','Local Cannabis Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE COALESCE(CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Local Cannabis Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)),0) END)
                +
                (CASE WHEN JSON_SEARCH(r.payload,'one','Excise Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE COALESCE(CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Excise Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)),0) END)
                +
                (CASE WHEN JSON_SEARCH(r.payload,'one','Sales Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE COALESCE(CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Sales Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)),0) END)
                +
                (CASE WHEN JSON_SEARCH(r.payload,'one','Sales Tax Non-MMJ',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE COALESCE(CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Sales Tax Non-MMJ',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)),0) END)
              )
            ELSE COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.totalTax') AS DECIMAL(10,2)),0)
          END
        ) AS order_total_taxes,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              CASE WHEN JSON_SEARCH(r.payload,'one','Local Cannabis Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                   ELSE COALESCE(CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                     REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Local Cannabis Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                   )),'$',''),',',''),' ','') AS DECIMAL(10,2)),0) END
            ELSE COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.localTax') AS DECIMAL(10,2)),0)
          END
        ) AS order_total_local_cannabis_tax,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              CASE WHEN JSON_SEARCH(r.payload,'one','Excise Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                   ELSE COALESCE(CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                     REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Excise Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                   )),'$',''),',',''),' ','') AS DECIMAL(10,2)),0) END
            ELSE COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.exciseTax') AS DECIMAL(10,2)),0)
          END
        ) AS order_total_excise_tax,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              (
                (CASE WHEN JSON_SEARCH(r.payload,'one','Sales Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE COALESCE(CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Sales Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)),0) END)
                +
                (CASE WHEN JSON_SEARCH(r.payload,'one','Sales Tax Non-MMJ',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE COALESCE(CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Sales Tax Non-MMJ',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)),0) END)
              )
            ELSE
              (
                COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.salesTax') AS DECIMAL(10,2)),0)
                + COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.nonCannabisSalesTax') AS DECIMAL(10,2)),0)
              )
          END
        ) AS order_total_sales_tax,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              (
                COALESCE(
                  CASE
                    WHEN JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]') IS NULL THEN NULL
                    ELSE CAST(REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                      REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]')),'][0]','][1]')
                    )),'0'),'$',''),',',''),' ','') AS DECIMAL(10,2))
                  END,
                  CASE
                    WHEN JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]') IS NULL THEN NULL
                    ELSE CAST(REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                      REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]')),'][0]','][1]')
                    )),'0'),'$',''),',',''),' ','') AS DECIMAL(10,2))
                  END,
                  0
                )
                +
                (CASE WHEN JSON_SEARCH(r.payload,'one','Local Cannabis Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Local Cannabis Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)) END)
                +
                (CASE WHEN JSON_SEARCH(r.payload,'one','Excise Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Excise Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)) END)
                +
                (CASE WHEN JSON_SEARCH(r.payload,'one','Sales Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Sales Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)) END)
                +
                (CASE WHEN JSON_SEARCH(r.payload,'one','Sales Tax Non-MMJ',NULL,'$.tax[*][0]') IS NULL THEN 0
                      ELSE CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                        REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Sales Tax Non-MMJ',NULL,'$.tax[*][0]')),'][0]','][1]')
                      )),'$',''),',',''),' ','') AS DECIMAL(10,2)) END)
              )
            ELSE
              (
                COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.subtotal') AS DECIMAL(10,2)),0)
                + COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.wallet.credit') AS DECIMAL(10,2)),0)
                + COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.totalTax') AS DECIMAL(10,2)),0)
                -
                COALESCE(
                  CAST(
                    REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.creditsSpent')),'0'),'$',''),',',''),' ','')
                    AS DECIMAL(10,2)
                  ),
                  0
                )
              )
          END
        ) AS order_total_collected_post_discount_post_tax_post_fees,

        (
          (CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1 ELSE 1 END)
          *
          COALESCE((
            SELECT SUM(COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', i.n, '].quantity'))) AS DECIMAL(10,2)),0))
            FROM (
              SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
              UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
              UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
              UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
              UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
              UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
              UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
              UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
              UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
              UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
            ) i
            WHERE i.n < JSON_LENGTH(r.payload,'$.reporting.products')
          ), 0)
        ) AS order_quantity,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('PURCHASE_RECEIPT') THEN 0
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN
              (-1 * ABS(
                CASE
                  WHEN JSON_SEARCH(r.payload,'one','CASH PAID OUT',NULL,'$.total_cash_debit_received[*][0]') IS NULL THEN 0
                  ELSE COALESCE(
                    CAST(
                      REPLACE(REPLACE(REPLACE(
                        COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                          r.payload,
                          REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','CASH PAID OUT',NULL,'$.total_cash_debit_received[*][0]')),'][0]','][1]')
                        )),'0'),
                        '$',''
                      ),',',''),' ','')
                      AS DECIMAL(10,2)
                    ),
                    0
                  )
                END
              ))
            ELSE
              COALESCE(
                CAST(REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.cash_received')),'0'),'$',''),',',''),' ','') AS DECIMAL(10,2)),
                0
              )
          END
        ) AS order_cash_received,

        0 AS order_debit_received,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
            ELSE COALESCE(
              CAST(REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.change_due')),'0'),'$',''),',',''),' ','') AS DECIMAL(10,2)),
              0
            )
          END
        ) AS order_cash_change_due

      FROM order_receipt_payloads r
      WHERE r.order_id = @order_id
        AND (@receipt_id IS NULL OR r.id = @receipt_id)
    ) rb
  ) receipt ON receipt.order_id = o.order_id

  LEFT JOIN order_inventory oi ON oi.order_id = o.order_id
  LEFT JOIN oc_customer emp ON emp.customer_id = oi.inventory_pack_id

  LEFT JOIN void_orders vo ON vo.order_id = o.order_id
  LEFT JOIN oc_customer voided ON voided.customer_id = vo.user_id

  LEFT JOIN (
    SELECT
      op.order_id,
      MAX(op.product_added_from LIKE '%ASAP%')      AS has_asap,
      MAX(op.product_added_from LIKE '%Scheduled%') AS has_sched,
      (
        SELECT GROUP_CONCAT(DISTINCT op2.product_added_from ORDER BY op2.product_added_from SEPARATOR ', ')
        FROM oc_order_product op2
        WHERE op2.order_id = @order_id
          AND op2.product_added_from IN (
            'Other products you may like list',
            'Schedule List-All Vapes',
            'Schedule List-Flower',
            'Schedule List-Pre-Roll'
          )
      ) AS sub_order_sources
    FROM oc_order_product op
    WHERE op.order_id = @order_id
    GROUP BY op.order_id
  ) op_flags ON op_flags.order_id = o.order_id

  WHERE o.order_id = @order_id
    AND o.date_added >= '2024-12-01 00:00:00'
) base

LEFT JOIN (
  SELECT
    r.order_id,
    r.id AS receipt_id,
    CAST(JSON_EXTRACT(r.payload,'$.reporting.budtenderId') AS UNSIGNED) AS budtender_id_json,
    CAST(JSON_EXTRACT(r.payload,'$.reporting.sentToFulfillmentById') AS UNSIGNED) AS stf_id_json
  FROM order_receipt_payloads r
  WHERE r.order_id = @order_id
    AND (@receipt_id IS NULL OR r.id = @receipt_id)
) rmeta
  ON rmeta.order_id   = base.order_id
 AND rmeta.receipt_id = base.receipt_id
LEFT JOIN oc_customer bud     ON bud.customer_id     = rmeta.budtender_id_json
LEFT JOIN oc_customer emp_stf ON emp_stf.customer_id = rmeta.stf_id_json

JOIN (
  SELECT
    y.order_id,
    y.receipt_id,
    MAX(y.sign_mult) AS sign_mult,

    y.product_id,
    MAX(y.product_name) AS product_name,
    MAX(y.brand) AS brand,
    MAX(y.product_weight) AS product_weight,
    MAX(y.vendor_purchase_id) AS vendor_purchase_id,
    MAX(y.product_details_id) AS product_details_id,
    SUM(y.original_price_post_tax_total) AS original_price_post_tax_total,

    MAX(y.weight_volume) AS weight_volume,
    MAX(y.unit_of_measure) AS unit_of_measure,
    MAX(y.product_type) AS product_type,
    MAX(y.metrc_tag) AS metrc_tag,
    y.package_tag,

    SUM(y.product_quantity) AS product_quantity,
    SUM(y.wallet_credits_spent_share) AS wallet_credits_spent_share,
    SUM(y.line_price_post_discount_pre_tax) AS line_price_post_discount_pre_tax,

    CASE
      WHEN MAX(y.sign_mult) = -1 THEN MAX(y.line_price_pre_discount_pre_tax)
      ELSE SUM(y.line_price_pre_discount_pre_tax)
    END AS line_price_pre_discount_pre_tax,

    SUM(y.admin_cart_discount_amount) AS admin_cart_discount_amount,
    MAX(y.admin_cart_discount_name) AS admin_cart_discount_name,
    MAX(y.admin_cart_discount_type) AS admin_cart_discount_type,

    SUM(y.coupon_cart_discount_amount) AS coupon_cart_discount_amount,
    MAX(y.coupon_cart_discount_name) AS coupon_cart_discount_name,
    MAX(y.coupon_cart_discount_type) AS coupon_cart_discount_type,

    MAX(y.product_deal_id) AS product_deal_id,
    MAX(y.product_deal_name) AS product_deal_name,
    SUM(y.product_deal_discount_amount) AS product_deal_discount_amount,

    SUM(y.admin_item_discount_amount) AS admin_item_discount_amount,
    MAX(y.admin_item_discount_type) AS admin_item_discount_type,
    MAX(y.admin_item_discount_reason) AS admin_item_discount_reason,

    MAX(y.coupon_item_discount_id) AS coupon_item_discount_id,
    MAX(y.coupon_item_discount_name) AS coupon_item_discount_name,
    MAX(y.coupon_item_discount_type) AS coupon_item_discount_type,
    SUM(y.coupon_item_discount_amount) AS coupon_item_discount_amount,

    MAX(y.buy_get_id) AS buy_get_id,
    MAX(y.buy_get_name) AS buy_get_name,
    SUM(y.buy_get_discount_amount) AS buy_get_discount_amount,

    SUM(y.line_loyalty_discount_amount) AS line_loyalty_discount_amount,
    MAX(y.line_loyalty_discount_percentage) AS line_loyalty_discount_percentage,
    SUM(y.line_next_order_discount_amount) AS line_next_order_discount_amount,
    MAX(y.line_next_order_discount_percentage) AS line_next_order_discount_percentage,

    SUM(y.line_local_cannabis_tax) AS line_local_cannabis_tax,
    SUM(y.line_excise_tax) AS line_excise_tax,
    SUM(y.line_sales_tax) AS line_sales_tax,
    SUM(y.line_total_tax) AS line_total_tax,
    SUM(y.line_total_post_discount_post_tax) AS line_total_post_discount_post_tax

  FROM (
    SELECT
      x.order_id,
      x.receipt_id,
      x.sign_mult,

      x.product_id,
      x.product_name,
      x.brand,
      x.product_weight,
      x.vendor_purchase_id,
      x.product_details_id,
      x.original_price_post_tax_total,

      CASE
        WHEN x.product_weight IS NULL THEN NULL
        ELSE CAST(
          REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(TRIM(x.product_weight)), ' ', ''), 'grams',''), 'gram',''), 'ml',''), 'g','')
          AS DECIMAL(10,3)
        )
      END AS weight_volume,

      CASE
        WHEN x.product_weight IS NULL THEN NULL
        WHEN LOWER(x.product_weight) LIKE '%ml%' THEN 'ML'
        WHEN LOWER(x.product_weight) LIKE '%gram%' OR LOWER(x.product_weight) LIKE '% g%' OR LOWER(x.product_weight) LIKE '%g' THEN 'Grams'
        ELSE NULL
      END AS unit_of_measure,

      x.product_type,
      x.metrc_tag,
      x.package_tag,

      (x.sign_mult * x.qty) AS product_quantity,

      CASE WHEN x.receipt_type = 'TRANSACTION' THEN x.wallet_credit_abs ELSE 0 END AS wallet_credits_spent_share,

      CASE
        WHEN x.sign_mult = -1 THEN ROUND(x.sign_mult * x.subtotal_post_discount_pre_tax_after_credits, 2)
        WHEN x.receipt_type IN ('PURCHASE_RECEIPT','EXCHANGE_RECEIPT') THEN ROUND(x.sign_mult * x.subtotal_post_discount_pre_tax_after_credits, 2)
        WHEN x.receipt_type = 'TRANSACTION' THEN ROUND(x.sign_mult * x.subtotal_post_discount_pre_tax_after_credits, 2)
        ELSE ROUND(x.sign_mult * x.subtotal_post_discount_pre_tax_after_credits, 2)
      END AS line_price_post_discount_pre_tax,

      CASE
        WHEN x.receipt_type IN ('PURCHASE_RECEIPT','EXCHANGE_RECEIPT') THEN ROUND(x.pos_price_signed, 2)
        WHEN x.sign_mult = -1 THEN ROUND(x.pos_price_signed, 2)
        ELSE (x.sign_mult * (
          (x.subtotal_post_discount_pre_tax_after_credits + x.wallet_credit_abs)
          + x.cart_discount_abs
          + x.deal_discount_abs
          + x.admin_item_discount_coupon_abs
          + x.buy_get_discount_abs
          + x.line_loyalty_discount_amount_abs
          + x.line_next_order_discount_amount_abs
        ))
      END AS line_price_pre_discount_pre_tax,

      CASE
        WHEN x.sign_mult = -1 THEN 0
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.type')), 'null') = 'manual' THEN x.cart_coupon0_alloc_abs
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.type')), 'null') = 'manual' THEN x.cart_coupon1_alloc_abs
        ELSE 0
      END AS admin_cart_discount_amount,

      CASE
        WHEN x.sign_mult = -1 THEN NULL
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.type')), 'null') = 'manual'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.couponName')), 'null')
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.type')), 'null') = 'manual'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.couponName')), 'null')
        ELSE NULL
      END AS admin_cart_discount_name,

      CASE
        WHEN x.sign_mult = -1 THEN NULL
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.type')), 'null') = 'manual'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.discountType')), 'null')
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.type')), 'null') = 'manual'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.discountType')), 'null')
        ELSE NULL
      END AS admin_cart_discount_type,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.type')), 'null') = 'generic' THEN x.cart_coupon0_alloc_abs
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.type')), 'null') = 'generic' THEN x.cart_coupon1_alloc_abs
        ELSE 0
      END AS coupon_cart_discount_amount,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.type')), 'null') = 'generic'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.couponName')), 'null')
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.type')), 'null') = 'generic'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.couponName')), 'null')
        ELSE NULL
      END AS coupon_cart_discount_name,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.type')), 'null') = 'generic'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon0, '$.discountType')), 'null')
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.type')), 'null') = 'generic'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.cart_coupon1, '$.discountType')), 'null')
        ELSE NULL
      END AS coupon_cart_discount_type,

      CASE WHEN x.sign_mult = -1 THEN NULL ELSE x.product_deal_id   END AS product_deal_id,
      CASE WHEN x.sign_mult = -1 THEN NULL ELSE x.product_deal_name END AS product_deal_name,
      CASE WHEN x.sign_mult = -1 THEN 0    ELSE x.deal_discount_abs END AS product_deal_discount_amount,

      CASE WHEN x.sign_mult = -1 THEN NULL ELSE x.buy_get_id   END AS buy_get_id,
      CASE WHEN x.sign_mult = -1 THEN NULL ELSE x.buy_get_name END AS buy_get_name,
      CASE WHEN x.sign_mult = -1 THEN 0    ELSE x.buy_get_discount_abs END AS buy_get_discount_amount,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.type')), 'null') = 'manual' THEN x.item_coupon0_alloc_abs
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.type')), 'null') = 'manual' THEN x.item_coupon1_alloc_abs
        ELSE 0
      END AS admin_item_discount_amount,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.type')), 'null') = 'manual'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.discountType')), 'null')
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.type')), 'null') = 'manual'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.discountType')), 'null')
        ELSE NULL
      END AS admin_item_discount_type,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.type')), 'null') = 'manual'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.couponName')), 'null')
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.type')), 'null') = 'manual'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.couponName')), 'null')
        ELSE NULL
      END AS admin_item_discount_reason,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.type')), 'null') = 'generic' THEN x.item_coupon0_alloc_abs
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.type')), 'null') = 'generic' THEN x.item_coupon1_alloc_abs
        ELSE 0
      END AS coupon_item_discount_amount,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.type')), 'null') = 'generic'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.discountType')), 'null')
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.type')), 'null') = 'generic'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.discountType')), 'null')
        ELSE NULL
      END AS coupon_item_discount_type,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.type')), 'null') = 'generic'
          THEN CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.couponId')), 'null') AS UNSIGNED)
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.type')), 'null') = 'generic'
          THEN CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.couponId')), 'null') AS UNSIGNED)
        ELSE NULL
      END AS coupon_item_discount_id,

      CASE
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.type')), 'null') = 'generic'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon0, '$.couponName')), 'null')
        WHEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.type')), 'null') = 'generic'
          THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(x.item_coupon1, '$.couponName')), 'null')
        ELSE NULL
      END AS coupon_item_discount_name,

      CASE WHEN x.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0 ELSE ROUND(x.line_loyalty_discount_amount_abs,2) END
        AS line_loyalty_discount_amount,
      CASE WHEN x.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0 ELSE x.line_loyalty_discount_percentage END
        AS line_loyalty_discount_percentage,
      CASE WHEN x.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0 ELSE ROUND(x.line_next_order_discount_amount_abs,2) END
        AS line_next_order_discount_amount,
      CASE WHEN x.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0 ELSE x.line_next_order_discount_percentage END
        AS line_next_order_discount_percentage,

      (x.sign_mult * x.local_tax)  AS line_local_cannabis_tax,
      (x.sign_mult * x.excise_tax) AS line_excise_tax,
      (x.sign_mult * x.sales_tax)  AS line_sales_tax,
      (x.sign_mult * x.total_tax)  AS line_total_tax,
      (x.sign_mult * x.total_post_discount_post_tax) AS line_total_post_discount_post_tax

    FROM (
      SELECT
        r.order_id,
        r.id AS receipt_id,
        JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) AS receipt_type,

        CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1 ELSE 1 END AS sign_mult,

        CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].productId'))),'0') AS UNSIGNED) AS product_id,
        JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].productName'))) AS product_name,

        (
          SELECT NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.products[', j.n, '].brand'))), 'null')
          FROM (
            SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
            UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
            UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
            UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
            UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
            UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
            UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
            UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
            UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
            UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
          ) j
          WHERE j.n < JSON_LENGTH(r.payload, '$.products')
            AND CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.products[', j.n, '].product_id'))) AS UNSIGNED)
                = CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].productId'))),'0') AS UNSIGNED)
          LIMIT 1
        ) AS brand,

        (
          SELECT NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.products[', j.n, '].weight'))), 'null')
          FROM (
            SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
            UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
            UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
            UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
            UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
            UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
            UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
            UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
            UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
            UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
          ) j
          WHERE j.n < JSON_LENGTH(r.payload, '$.products')
            AND CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.products[', j.n, '].product_id'))) AS UNSIGNED)
                = CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].productId'))),'0') AS UNSIGNED)
          LIMIT 1
        ) AS product_weight,

        COALESCE(
          (
            SELECT CAST(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.products[', j.n, '].price'))), 'null'),'0'),'$',''),',',''),' ','') AS DECIMAL(10,2))
            FROM (
              SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
              UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
              UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
              UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
              UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
              UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
              UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
              UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
              UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
              UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
            ) j
            WHERE j.n < JSON_LENGTH(r.payload, '$.products')
              AND CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.products[', j.n, '].product_id'))) AS UNSIGNED)
                  = CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].productId'))),'0') AS UNSIGNED)
            LIMIT 1
          ),
          0
        ) AS pos_price_signed,

        COALESCE(
          CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].pricing.originalTotal')) AS DECIMAL(12,2)),
          0
        ) AS original_price_post_tax_total,

        COALESCE(
          CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED),
          (
            SELECT CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.products[', j.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED)
            FROM (
              SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
              UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
              UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
              UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
              UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
              UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
              UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
              UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
              UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
              UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
            ) j
            WHERE j.n < JSON_LENGTH(r.payload, '$.products')
              AND CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.products[', j.n, '].product_id'))) AS UNSIGNED)
                  = CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].productId'))),'0') AS UNSIGNED)
            LIMIT 1
          )
        ) AS vendor_purchase_id,

        CAST(
          COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].productDetailsId'))), 'null'),'0')
          AS UNSIGNED
        ) AS product_details_id,

        CASE WHEN JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].isCannabis')) = true THEN 'cannabis' ELSE 'non-cannabis' END
          AS product_type,

        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].metrcTag'))), 'null')  AS metrc_tag,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].packageTag'))), 'null') AS package_tag,

        COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].quantity'))) AS DECIMAL(10,2)),0) AS qty,
        COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].credit')))   AS DECIMAL(10,2)),0) AS wallet_credit_abs,
        COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].taxes.subtotal'))) AS DECIMAL(10,2)),0)
          AS subtotal_post_discount_pre_tax_after_credits,

        COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.cartLevel.discountAmount')) AS DECIMAL(10,2)),0)
          AS cart_discount_abs,
        JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.cartLevel.coupons[0]')) AS cart_coupon0,
        JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.cartLevel.coupons[1]')) AS cart_coupon1,

        COALESCE(CAST(COALESCE(
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.cartLevel.coupons[0].discountShare')),
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.cartLevel.coupons[0].share')),
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.cartLevel.coupons[0].discountAmount'))
        ) AS DECIMAL(10,2)),0) AS cart_coupon0_alloc_abs,

        COALESCE(CAST(COALESCE(
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.cartLevel.coupons[1].discountShare')),
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.cartLevel.coupons[1].share')),
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.cartLevel.coupons[1].discountAmount'))
        ) AS DECIMAL(10,2)),0) AS cart_coupon1_alloc_abs,

        CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.deal.dealId'))),'null') AS UNSIGNED)
          AS product_deal_id,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.deal.dealName'))),'null')
          AS product_deal_name,
        COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.deal.discountAmount')) AS DECIMAL(10,2)),0)
          AS deal_discount_abs,

        CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.campaign.buyXGetY.campaignId'))),'null') AS UNSIGNED)
          AS buy_get_id,
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.campaign.buyXGetY.campaignName'))),'null')
          AS buy_get_name,
        COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.campaign.buyXGetY.discountAmount')) AS DECIMAL(10,2)),0)
          AS buy_get_discount_abs,

        COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.itemLevel.discountAmount')) AS DECIMAL(10,2)), 0)
          AS admin_item_discount_coupon_abs,

        JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.itemLevel.coupons[0]')) AS item_coupon0,
        JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.itemLevel.coupons[1]')) AS item_coupon1,

        COALESCE(CAST(COALESCE(
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.itemLevel.coupons[0].discountAmount')),
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.itemLevel.coupons[0].discountShare')),
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.itemLevel.coupons[0].share'))
        ) AS DECIMAL(10,2)),0) AS item_coupon0_alloc_abs,

        COALESCE(CAST(COALESCE(
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.itemLevel.coupons[1].discountAmount')),
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.itemLevel.coupons[1].discountShare')),
          JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.coupons.itemLevel.coupons[1].share'))
        ) AS DECIMAL(10,2)),0) AS item_coupon1_alloc_abs,

        COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.loyalty.discountAmount')) AS DECIMAL(10,2)), 0)
          AS line_loyalty_discount_amount_abs,
        COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.loyalty.percentage')) AS DECIMAL(10,2)), 0)
          AS line_loyalty_discount_percentage,

        COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.nextOrder.discountAmount')) AS DECIMAL(10,2)), 0)
          AS line_next_order_discount_amount_abs,
        COALESCE(CAST(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].discounts.nextOrder.percentage')) AS DECIMAL(10,2)), 0)
          AS line_next_order_discount_percentage,

        COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].taxes.localTax')))  AS DECIMAL(10,2)),0) AS local_tax,
        COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].taxes.exciseTax'))) AS DECIMAL(10,2)),0) AS excise_tax,

        CASE
          WHEN JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].isCannabis')) = true
            THEN COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].taxes.salesTax'))) AS DECIMAL(10,2)), 0)
          ELSE
            COALESCE(
              CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].taxes.nonCannabisSalesTax'))) AS DECIMAL(10,2)),
              CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].taxes.salesTax'))) AS DECIMAL(10,2)),
              0
            )
        END AS sales_tax,

        COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].taxes.totalTax'))) AS DECIMAL(10,2)),0) AS total_tax,
        COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(r.payload, CONCAT('$.reporting.products[', idx.n, '].taxes.total')))    AS DECIMAL(10,2)),0) AS total_post_discount_post_tax

      FROM order_receipt_payloads r
      JOIN (
        SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
        UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
        UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
        UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
        UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
        UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
        UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
        UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
        UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
        UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
      ) idx ON idx.n < JSON_LENGTH(r.payload, '$.reporting.products')
      WHERE r.order_id = @order_id
        AND (@receipt_id IS NULL OR r.id = @receipt_id)
    ) x
  ) y
  GROUP BY
    y.order_id,
    y.receipt_id,
    y.product_id,
    y.package_tag
) rp
  ON rp.order_id   = base.order_id
 AND rp.receipt_id = base.receipt_id

LEFT JOIN (
  SELECT
    soi.order_id,
    soi.order_receipt_payload_id AS receipt_id,
    oop.product_id,
    pkg.package_tag,

    COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 THEN soi.id END) AS seal_broken_unit_count,
    COUNT(DISTINCT CASE WHEN soi.left_store  = 1 THEN soi.id END) AS left_store_unit_count,
    COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 OR soi.left_store = 1 THEN soi.id END) AS unsellable_unit_count

  FROM schedule_order_inventory soi
  JOIN oc_order_product oop
    ON oop.order_product_id = soi.order_product_id
   AND oop.order_id = soi.order_id

  LEFT JOIN (
    SELECT DISTINCT
      r3.id AS receipt_id,
      CAST(
        COALESCE(
          JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].productId'))),
          '0'
        ) AS UNSIGNED
      ) AS product_id,
      NULLIF(
        JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx3.n, '].packageTag'))),
        'null'
      ) AS package_tag
    FROM order_receipt_payloads r3
    JOIN (
      SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
      UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
      UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
      UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
      UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
      UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
      UNION ALL SELECT 30 UNION ALL SELECT 31 UNION ALL SELECT 32 UNION ALL SELECT 33 UNION ALL SELECT 34
      UNION ALL SELECT 35 UNION ALL SELECT 36 UNION ALL SELECT 37 UNION ALL SELECT 38 UNION ALL SELECT 39
      UNION ALL SELECT 40 UNION ALL SELECT 41 UNION ALL SELECT 42 UNION ALL SELECT 43 UNION ALL SELECT 44
      UNION ALL SELECT 45 UNION ALL SELECT 46 UNION ALL SELECT 47 UNION ALL SELECT 48 UNION ALL SELECT 49
    ) idx3
      ON idx3.n < JSON_LENGTH(r3.payload, '$.reporting.products')
    WHERE r3.order_id = @order_id
      AND (@receipt_id IS NULL OR r3.id = @receipt_id)
  ) pkg
    ON pkg.receipt_id = soi.order_receipt_payload_id
   AND pkg.product_id = oop.product_id

  WHERE soi.order_id = @order_id
    AND soi.order_receipt_payload_id IS NOT NULL
    AND soi.return_type = 'RETURN'
    AND (@receipt_id IS NULL OR soi.order_receipt_payload_id = @receipt_id)

  GROUP BY
    soi.order_id,
    soi.order_receipt_payload_id,
    oop.product_id,
    pkg.package_tag
) soi_return_counts
  ON soi_return_counts.order_id   = base.order_id
 AND soi_return_counts.receipt_id = base.receipt_id
 AND soi_return_counts.product_id = rp.product_id
 AND (
   (soi_return_counts.package_tag IS NULL AND rp.package_tag IS NULL)
   OR soi_return_counts.package_tag = rp.package_tag
 )
 AND base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT')

LEFT JOIN products p ON p.id = rp.product_id
LEFT JOIN product_strain_type pst ON pst.id = p.product_strain_type_id
LEFT JOIN product_details pd ON pd.id = rp.product_details_id

LEFT JOIN (
  SELECT
    fsp1.product_details_id,
    fsc.name AS category_name
  FROM full_shop_product fsp1
  JOIN (
    SELECT
      product_details_id,
      MAX(id) AS max_id
    FROM full_shop_product
    WHERE status = 1
    GROUP BY product_details_id
  ) pick
    ON pick.product_details_id = fsp1.product_details_id
   AND pick.max_id = fsp1.id
  JOIN full_shop_category fsc
    ON fsc.id = fsp1.full_shop_category_id
   AND fsc.status = 1
  WHERE fsp1.status = 1
) cat_map
  ON cat_map.product_details_id = pd.id
  
LEFT JOIN vendor_purchase vp       ON vp.id = rp.vendor_purchase_id
LEFT JOIN vendor_batch_details vbd ON vbd.id = vp.vendor_batch_detail_id
LEFT JOIN vendor v                 ON v.id = vbd.vendor_id

LEFT JOIN (
  SELECT s.order_id, s.packed_by
  FROM schedule_order_barcodes s
  JOIN (
    SELECT order_id, MAX(created_at) AS mx
    FROM schedule_order_barcodes
    WHERE order_id = @order_id AND status IN (4,5,6,7)
    GROUP BY order_id
  ) m ON m.order_id=s.order_id AND s.created_at=m.mx
  WHERE s.order_id = @order_id AND s.status IN (4,5,6,7)
) sob_fulfilled ON sob_fulfilled.order_id = base.order_id
LEFT JOIN oc_customer dri ON dri.customer_id = sob_fulfilled.packed_by

LEFT JOIN (
  SELECT oh.order_id, oh.driver_id
  FROM oc_order_history oh
  JOIN oc_order oo ON oo.order_id = oh.order_id
  JOIN (SELECT order_id, MAX(date_added) AS mx_date FROM oc_order_history WHERE order_id=@order_id GROUP BY order_id) m1
    ON m1.order_id = oh.order_id AND m1.mx_date = oh.date_added
  JOIN (SELECT order_id, date_added, MAX(order_history_id) AS mx_hist_id
        FROM oc_order_history WHERE order_id=@order_id GROUP BY order_id, date_added) m2
    ON m2.order_id = oh.order_id AND m2.date_added = oh.date_added AND m2.mx_hist_id = oh.order_history_id
  WHERE oh.order_id=@order_id AND oo.order_type='DELIVERY' AND oh.driver_id IS NOT NULL
) sold_by_last_driver ON sold_by_last_driver.order_id = base.order_id
LEFT JOIN oc_customer sold_by_driver ON sold_by_driver.customer_id = sold_by_last_driver.driver_id

LEFT JOIN (
  SELECT oh.order_id, oh.admin_id
  FROM oc_order_history oh
  JOIN oc_order oo ON oo.order_id = oh.order_id
  JOIN (SELECT order_id, MAX(date_added) AS mx_date FROM oc_order_history WHERE order_id=@order_id GROUP BY order_id) m1
    ON m1.order_id = oh.order_id AND m1.mx_date = oh.date_added
  JOIN (SELECT order_id, date_added, MAX(order_history_id) AS mx_hist_id
        FROM oc_order_history WHERE order_id=@order_id GROUP BY order_id, date_added) m2
    ON m2.order_id = oh.order_id AND m2.date_added = oh.date_added AND m2.mx_hist_id = oh.order_history_id
  WHERE oh.order_id=@order_id AND oo.order_type IN ('PICK_UP','WALK_IN') AND oh.admin_id IS NOT NULL
) sold_by_last_admin ON sold_by_last_admin.order_id = base.order_id
LEFT JOIN oc_customer sold_by_admin ON sold_by_admin.customer_id = sold_by_last_admin.admin_id

LEFT JOIN (
  SELECT
    pick.order_id,
    pick.receipt_id,
    pick.room_id,
    br.name AS room_name
  FROM (
    SELECT
      c.order_id,
      c.receipt_id,
      MIN(c.room_id) AS room_id
    FROM (
      SELECT
        soi.order_id,
        soi.order_receipt_payload_id AS receipt_id,
        ipd.room_id,
        COUNT(*) AS cnt
      FROM schedule_order_inventory soi
      JOIN inventory_packs_details ipd ON ipd.id = soi.inventory_pack_id
      WHERE soi.order_id = @order_id
        AND soi.order_receipt_payload_id IS NOT NULL
        AND (@receipt_id IS NULL OR soi.order_receipt_payload_id = @receipt_id)
      GROUP BY soi.order_id, soi.order_receipt_payload_id, ipd.room_id
    ) c
    JOIN (
      SELECT
        c2.order_id,
        c2.receipt_id,
        MAX(c2.cnt) AS max_cnt
      FROM (
        SELECT
          soi.order_id,
          soi.order_receipt_payload_id AS receipt_id,
          ipd.room_id,
          COUNT(*) AS cnt
        FROM schedule_order_inventory soi
        JOIN inventory_packs_details ipd ON ipd.id = soi.inventory_pack_id
        WHERE soi.order_id = @order_id
          AND soi.order_receipt_payload_id IS NOT NULL
          AND (@receipt_id IS NULL OR soi.order_receipt_payload_id = @receipt_id)
        GROUP BY soi.order_id, soi.order_receipt_payload_id, ipd.room_id
      ) c2
      GROUP BY c2.order_id, c2.receipt_id
    ) mx
      ON mx.order_id   = c.order_id
     AND mx.receipt_id = c.receipt_id
     AND mx.max_cnt    = c.cnt
    GROUP BY c.order_id, c.receipt_id
  ) pick
  JOIN bm_rooms br ON br.id = pick.room_id
) room
  ON room.order_id   = base.order_id
 AND room.receipt_id = base.receipt_id

LEFT JOIN (
  SELECT
    ral.order_id,
    r.register_name AS drawer_name,
    r.id            AS drawer_id,
    MIN(CASE WHEN ral.action IN (8,12) THEN ral.created_at END) AS checked_in_at_utc
  FROM register_activity_log ral
  JOIN registers r ON r.id=ral.register_id
  WHERE ral.order_id=@order_id
  GROUP BY ral.order_id, r.register_name, r.id
  ORDER BY MAX(ral.created_at) DESC
  LIMIT 1
) drawer ON drawer.order_id = base.order_id

LEFT JOIN (
  SELECT
    order_id,
    ROUND(SUM(CASE WHEN is_gift_card_transaction=1 AND type=1 THEN amount ELSE 0 END),2) AS gift_cards_sold,
    ROUND(SUM(CASE WHEN is_gift_card_transaction=1 AND type=3 THEN amount ELSE 0 END),2) AS gift_cards_received
  FROM customer_wallet_logs
  WHERE order_id=@order_id
  GROUP BY order_id
) wl ON wl.order_id = base.order_id

LEFT JOIN (
  SELECT
    order_id,
    ROUND(SUM(CASE WHEN payment_type IN (2,3,4,6,7,10,12,14,15) THEN amount ELSE 0 END),2) AS credit_received,
    ROUND(SUM(CASE WHEN payment_type=9 THEN amount ELSE 0 END),2) AS debit_cash_back,
    ROUND(SUM(CASE WHEN payment_type NOT IN (1,2,3,4,5,6,7,8,9,10,11,12,13,14,15) THEN amount ELSE 0 END),2) AS other_received
  FROM oc_customer_transaction
  WHERE order_id=@order_id
  GROUP BY order_id
) pay ON pay.order_id = base.order_id

LEFT JOIN (
  SELECT
    t.order_id,
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.logs, '$.card.last_4')), 'null') AS last_4_of_debit_card,
    CASE
      WHEN JSON_EXTRACT(t.logs, '$.cash_back') IS NULL THEN 0
      ELSE ROUND(CAST(JSON_EXTRACT(t.logs, '$.cash_back') AS DECIMAL(12,2)) / 100, 2)
    END AS debit_cash_back,
    CASE
      WHEN JSON_EXTRACT(t.logs, '$.cash_back') IS NULL THEN 0
      ELSE ROUND(CAST(JSON_EXTRACT(t.logs, '$.cash_back') AS DECIMAL(12,2)) / 100, 2)
    END AS debit_change_given,
    CASE
      WHEN JSON_EXTRACT(t.logs, '$.tip') IS NULL THEN 0
      ELSE ROUND(CAST(JSON_EXTRACT(t.logs, '$.tip') AS DECIMAL(12,2)) / 100, 2)
    END AS debit_tip,
    CASE
      WHEN JSON_EXTRACT(t.logs, '$.fee') IS NULL THEN 0
      ELSE ROUND(CAST(JSON_EXTRACT(t.logs, '$.fee') AS DECIMAL(12,2)) / 100, 2)
    END AS debit_fee,
    ROUND(
      (
        COALESCE(CAST(JSON_EXTRACT(t.logs, '$.amount')   AS DECIMAL(12,2)), 0)
        + COALESCE(CAST(JSON_EXTRACT(t.logs, '$.cash_back') AS DECIMAL(12,2)), 0)
      ) / 100,
      2
    ) AS debit_received_store
  FROM payomi_transaction_logs t
  JOIN (
    SELECT order_id, MAX(id) AS max_id
    FROM payomi_transaction_logs
    WHERE order_id=@order_id
    GROUP BY order_id
  ) m ON m.order_id = t.order_id AND m.max_id = t.id
  WHERE t.order_id=@order_id
) ptl ON ptl.order_id = base.order_id

ORDER BY base.receipt_id, rp.product_id, rp.package_tag;
EOSQL;
        return self::$selectSql;
    }

    /**
     * Run the products sold report query for the configured receipt_id (and optional order_id).
     *
     * @param string $connection Connection name (e.g. "backoffice_db")
     * @return array<int, object>
     */
    public function execute(string $connection = "backoffice_db"): array
    {
        if ($this->receiptId === null) {
            throw new \InvalidArgumentException("receipt_id is required");
        }

        $conn = DB::connection($connection);

        $conn->statement("SET @receipt_id := ?", [$this->receiptId]);
        $conn->statement("SET @order_id := ?", [$this->orderId]);

        $conn->statement(<<<'SQL'
SET @order_id := COALESCE(
  @order_id,
  (SELECT r0.order_id FROM order_receipt_payloads r0 WHERE r0.id = @receipt_id LIMIT 1)
)
SQL);

        $results = $conn->select($this->getSelectSql());

        return $results;
    }
}
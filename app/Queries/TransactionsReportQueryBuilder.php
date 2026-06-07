<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;

class TransactionsReportQueryBuilder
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
     * Return the exact SELECT query (embedded, not loaded from file).
     */
    private function getSelectSql(): string
    {
        if (self::$selectSql !== null) {
            return self::$selectSql;
        }
        self::$selectSql = <<<'EOSQL'

SELECT
  /* ============================================================
     1) Primary identifiers + transaction classification
     ============================================================ */
  s.order_id,
  s.receipt_id,
  s.transaction_type,
  s.order_type,

  /* ============================================================
     2) Key timestamps (receipt + lifecycle)
     ============================================================ */
  s.updated_at AS updated_at_utc,
  s.receipt_generated_at_utc,
  s.receipt_generated_at,

  s.order_received_at_utc,
  s.order_received_at,
  s.fulfillment_began_at_utc,
  s.fulfillment_began_at,
  s.fulfilled_at_utc,
  s.fulfilled_at,
  s.completed_at,

  /* ============================================================
     3) People attribution (who did what)
     ============================================================ */
  s.sent_to_fulfillment_by_id,
  s.sent_to_fulfillment_by,

  s.fulfilled_by_id,
  s.fulfilled_by,

  s.budtender_id,
  s.budtender_name,

  s.sold_by,
  s.sold_by_employee_id,

  s.delivered_by_id,
  s.delivered_by,

  /* ============================================================
     4) Customer / patient / caregiver identity + address
     ============================================================ */
  s.customer_id,
  s.customer_name,
  s.groups,
  s.purchase_type,
  s.customer_medical_id,
  s.caregiver_name,
  s.caregiver_medical_id,
  s.customer_address,
  s.customer_city,
  s.customer_zipcode,
  s.customer_state,

  /* ============================================================
     5) Store + channel metadata
     ============================================================ */
  s.store_id,
  s.store_name,
  s.order_source,
  s.sub_order_sources,

  /* ============================================================
     6) Ops context (room/register)
     ============================================================ */
  s.room_id,
  s.room_name,
  s.drawer_id,
  s.drawer_name,
  s.checked_in_at_utc,
  s.checked_in_at,

  /* ============================================================
     7) Quantity + pricing totals
     ============================================================ */
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.quantity,0)) ELSE s.quantity END AS quantity,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.pre_discount_pre_tax_total,0)) ELSE s.pre_discount_pre_tax_total END AS pre_discount_pre_tax_total,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.post_discount_pre_tax_total,0)) ELSE s.post_discount_pre_tax_total END AS post_discount_pre_tax_total,
  
  CASE 
    WHEN s.is_void = 1 THEN -ABS(COALESCE(s.cart_level_discounts,0)) 
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -ABS(COALESCE(s.cart_level_discounts,0))
    ELSE s.cart_level_discounts 
  END AS cart_level_discounts,

  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.product_level_discounts,0)) ELSE s.product_level_discounts END AS product_level_discounts,

  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.loyalty_discount_amount,0)) ELSE s.loyalty_discount_amount END AS loyalty_discount_amount,
  s.loyalty_discount_percentage,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.next_order_discount_amount,0)) ELSE s.next_order_discount_amount END AS next_order_discount_amount,
  s.next_order_discount_percentage,

  CASE 
    WHEN s.is_void = 1 THEN -ABS(COALESCE(s.total_discounts,0))
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -ABS(COALESCE(s.total_discounts,0)) 
    ELSE s.total_discounts 
  END AS total_discounts,

  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.taxes,0)) ELSE s.taxes END AS taxes,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.local_cannabis_tax,0)) ELSE s.local_cannabis_tax END AS local_cannabis_tax,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.excise_tax,0)) ELSE s.excise_tax END AS excise_tax,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.sales_tax,0)) ELSE s.sales_tax END AS sales_tax,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.total_collected_post_discount_post_tax_post_fees,0)) ELSE s.total_collected_post_discount_post_tax_post_fees END AS total_collected_post_discount_post_tax_post_fees,

  /* ============================================================
     8) Return / damage counts
     ============================================================ */
  s.seal_broken_unit_count,
  s.left_store_unit_count,
  s.unsellable_unit_count,

  /* ============================================================
     9) Cost + profitability
     ============================================================ */
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.cost,0)) ELSE s.cost END AS cost,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.catalog_cost,0)) ELSE s.catalog_cost END AS catalog_cost,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.unsellable_cost,0)) ELSE s.unsellable_cost END AS unsellable_cost,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.unsellable_catalog_cost,0)) ELSE s.unsellable_catalog_cost END AS unsellable_catalog_cost,

  CASE
    WHEN s.is_void = 1 THEN -ABS(ROUND(
      (COALESCE(s.total_collected_post_discount_post_tax_post_fees,0) - COALESCE(s.taxes,0))
      - COALESCE(s.cost,0),
      2
    ))
    ELSE ROUND(
      (COALESCE(s.total_collected_post_discount_post_tax_post_fees,0) - COALESCE(s.taxes,0))
      - COALESCE(s.cost,0),
      2
    )
  END AS order_net_profit_pre_tax,

  CASE
    WHEN s.is_void = 1 THEN -ABS(ROUND(
      COALESCE(s.total_collected_post_discount_post_tax_post_fees,0)
      - COALESCE(s.cost,0),
      2
    ))
    ELSE ROUND(
      COALESCE(s.total_collected_post_discount_post_tax_post_fees,0)
      - COALESCE(s.cost,0),
      2
    )
  END AS order_net_profit_post_tax,

  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.cannabis_revenue,0)) ELSE s.cannabis_revenue END AS cannabis_revenue,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.non_cannabis_revenue,0)) ELSE s.non_cannabis_revenue END AS non_cannabis_revenue,

  /* ============================================================
     10) Tender / payments / wallet / tips
     ============================================================ */
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.wallet_credits_spent,0)) ELSE s.wallet_credits_spent END AS wallet_credits_spent,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.wallet_credits_earned,0)) ELSE s.wallet_credits_earned END AS wallet_credits_earned,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.wallet_credits_rewards_deducted,0)) ELSE s.wallet_credits_rewards_deducted END AS wallet_credits_rewards_deducted,

  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.cash_received,0)) ELSE s.cash_received END AS cash_received,

  CASE
    WHEN s.is_void = 1 THEN 0
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
  ELSE COALESCE(ptl.debit_received_store, s.debit_received, 0)
  END AS debit_received,

  CASE
    WHEN s.is_void = 1 THEN 0
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
  ELSE COALESCE(ptl.debit_fee, 0)
  END AS debit_fee,

  CASE
    WHEN s.is_void = 1 THEN 0
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
  ELSE COALESCE(ptl.debit_change_given, 0)
  END AS debit_change_given,   

  CASE
    WHEN s.is_void = 1 THEN -ABS(ROUND(COALESCE(s.cash_change_due, 0), 2))
  ELSE ROUND(COALESCE(s.cash_change_due, 0), 2)
  END AS cash_change_given,

  CASE
  WHEN s.is_void = 1 THEN -ABS(ROUND(
    COALESCE(ptl.debit_change_given, 0) + COALESCE(s.cash_change_due, 0),
    2
  ))
  ELSE ROUND(
    COALESCE(ptl.debit_change_given, 0) + COALESCE(s.cash_change_due, 0),
    2
  )
END AS change_given,

  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ptl.last_4_of_debit_card
  END AS last_4_of_debit_card,

  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ptl.debit_card_name
  END AS debit_card_name,

  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ptl.debit_card_expiry
  END AS debit_card_expiry,

  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ptl.payomi_transaction_id
  END AS payomi_transaction_id,

  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ptl.payomi_from_uid
  END AS payomi_from_uid,

  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ptl.payomi_muid
  END AS payomi_muid,

  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ptl.payomi_tid
  END AS payomi_tid,

  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ptl.debit_transaction_datetime
  END AS debit_transaction_datetime,

  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    ELSE ptl.payomi_transaction_state
  END AS payomi_transaction_state,

  pay.aeropay_received AS aeropay_received,
  pay.credit_received  AS credit_received,
  pay.other_received   AS other_received,

  CASE
    WHEN s.is_void = 1 THEN 0
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
    ELSE COALESCE(ptl.debit_tip, 0)
  END AS debit_tip,

  IFNULL(wl.gift_cards_sold, 0) AS gift_cards_sold,
  IFNULL(wl.gift_cards_received, 0) AS gift_cards_received,

  0 AS prepaid_received,

  /* ============================================================
     11) Deal / discount flags (metadata only)
     ============================================================ */
  CASE
    WHEN s.is_void = 1 THEN NULL
    WHEN s.receipt_type_raw IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
    WHEN bxgy.id IS NOT NULL THEN bxgy.id
    ELSE o.coupon_code_id
  END AS deal_id,

  s.cart_deals,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.buyxgety_discount_total,0)) ELSE s.buyxgety_discount_total END AS buyxgety_discount_total,
  s.buyxgety_campaigns,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.product_deal_discount_total,0)) ELSE s.product_deal_discount_total END AS product_deal_discount_total,
  s.product_deals,
  CASE WHEN s.is_void = 1 THEN -ABS(COALESCE(s.product_coupon_discounts_total,0)) ELSE s.product_coupon_discounts_total END AS product_coupon_discounts_total,
  s.product_coupons,

  /* ============================================================
     12) Void metadata
     ============================================================ */
  s.void_timestamp,
  s.voided_by,
  s.voided_by_id,
  s.void_reason,
  s.void_notes

FROM
  (
    SELECT *
    FROM oc_order
    WHERE (@order_id IS NULL OR order_id = @order_id)
    LIMIT 1
  ) o

JOIN (
  SELECT
    base.order_id,
    base.receipt_id,
    base.receipt_type AS receipt_type_raw,
    base.is_void,
    CASE WHEN base.is_void = 1 THEN -1 ELSE 1 END AS void_sign_mult,

    base.order_type,

    base.sent_to_fulfillment_by_id,
    base.sent_to_fulfillment_by,

    base.updated_at_utc AS updated_at,

    base.receipt_generated_at_utc AS receipt_generated_at_utc,
    CONVERT_TZ(base.receipt_generated_at_utc, 'UTC','America/Los_Angeles') AS receipt_generated_at,

    base.order_received_at_utc,
    base.order_received_at,

    sob_fulfilled.packed_by AS fulfilled_by_id,
    CONCAT(TRIM(emp_fulfilled.firstname), ' ', TRIM(emp_fulfilled.lastname)) AS fulfilled_by,

    rmeta.budtender_id_json AS budtender_id,
    CONCAT(TRIM(bud.firstname), ' ', TRIM(bud.lastname)) AS budtender_name,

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

    NULL AS caregiver_name,
    NULL AS caregiver_medical_id,

    base.store_id,
    base.store_name,
    base.order_source,
    base.sub_order_sources,

    base.order_quantity AS quantity,
    base.order_pre_discount_pre_tax_total AS pre_discount_pre_tax_total,
    base.order_total_post_discount_pre_tax_total AS post_discount_pre_tax_total,
    base.order_cart_level_discounts AS cart_level_discounts,
    base.order_total_item_level_discounts AS product_level_discounts,
    base.order_total_discounts AS total_discounts,

    base.order_total_taxes AS taxes,
    base.order_total_local_cannabis_tax AS local_cannabis_tax,
    base.order_total_excise_tax AS excise_tax,
    base.order_total_sales_tax AS sales_tax,
    base.order_total_collected_post_discount_post_tax_post_fees AS total_collected_post_discount_post_tax_post_fees,

    base.order_total_wallet_credits_spent AS wallet_credits_spent,
    base.wallet_credits_received_total AS wallet_credits_earned,
    base.wallet_credits_rewards_deducted_total AS wallet_credits_rewards_deducted,

    base.loyalty_discount_amount_total        AS loyalty_discount_amount,
    base.loyalty_discount_percentage_total    AS loyalty_discount_percentage,
    base.next_order_discount_amount_total     AS next_order_discount_amount,
    base.next_order_discount_percentage_total AS next_order_discount_percentage,

    base.order_cash_received  AS cash_received,
    CASE
      WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
      ELSE COALESCE(base.order_debit_received, 0)
    END AS debit_received,

    CASE
      WHEN base.receipt_type IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
      WHEN COALESCE(base.order_debit_received,0) > 0 THEN 0
      ELSE COALESCE(base.order_cash_change_due,0)
    END AS cash_change_due,

    COALESCE(rev.cannabis_revenue, 0) AS cannabis_revenue,
    COALESCE(rev.non_cannabis_revenue, 0) AS non_cannabis_revenue,

    ROUND(COALESCE(ocost.order_cost, 0) + COALESCE(rinv.unsellable_cost, 0), 2) AS cost,
    ROUND(COALESCE(ccost.catalog_cost, 0) + COALESCE(rinv.unsellable_catalog_cost, 0), 2) AS catalog_cost,

    COALESCE(rinv.seal_broken_unit_count, 0) AS seal_broken_unit_count,
    COALESCE(rinv.left_store_unit_count, 0)  AS left_store_unit_count,
    COALESCE(rinv.unsellable_unit_count, 0)  AS unsellable_unit_count,

    ROUND(COALESCE(rinv.unsellable_cost, 0), 2) AS unsellable_cost,
    ROUND(COALESCE(rinv.unsellable_catalog_cost, 0), 2) AS unsellable_catalog_cost,

    room.room_id,
    room.room_name,

    COALESCE(rmeta.drawer_id_json, drawer.drawer_id) AS drawer_id,
    COALESCE(rmeta.drawer_name_json, drawer.drawer_name) AS drawer_name,
    drawer.checked_in_at_utc,
    CONVERT_TZ(drawer.checked_in_at_utc, 'UTC','America/Los_Angeles') AS checked_in_at,

    CASE
      WHEN base.is_void = 1 THEN 'Void'
      WHEN base.receipt_type = 'RETURN_RECEIPT'    THEN 'Refund'
      WHEN base.receipt_type = 'EXCHANGE_RECEIPT'  THEN 'Exchange'
      WHEN base.receipt_type = 'PURCHASE_RECEIPT'  THEN 'Exchange Purchase'
      WHEN base.receipt_type = 'TRANSACTION'       THEN 'Purchase'
      ELSE 'Purchase'
    END AS transaction_type,

    CASE
      WHEN base.order_type = 'DELIVERY' THEN sold_by_last_driver.driver_id
      WHEN base.order_type IN ('PICK_UP','WALK_IN') THEN sold_by_last_admin.admin_id
      ELSE NULL
    END AS sold_by_employee_id,

    base.cart_deals_payload AS cart_deals,
    base.buyxgety_discount_total_payload AS buyxgety_discount_total,
    base.buyxgety_campaigns_payload      AS buyxgety_campaigns,
    base.product_deal_discount_total_payload AS product_deal_discount_total,
    base.product_deal_deals_payload          AS product_deals,
    base.product_coupon_discounts_total_payload AS product_coupon_discounts_total,
    base.product_coupons_payload                AS product_coupons,

    base.void_timestamp,
    base.voided_by,
    base.voided_by_id,
    base.void_reason,
    base.void_notes

  FROM
  (
    SELECT
      o2.order_id,
      o2.order_type,
      o2.is_void,
      o2.is_weedmap,

      receipt.receipt_id,
      receipt.receipt_type,
      receipt.updated_at_utc,

      receipt.receipt_generated_at_utc,

      receipt.order_total_wallet_credits_spent,

      receipt.wallet_credits_received_total,
      receipt.wallet_credits_rewards_deducted_total,

      receipt.loyalty_discount_amount_total,
      receipt.loyalty_discount_percentage_total,
      receipt.next_order_discount_amount_total,
      receipt.next_order_discount_percentage_total,

      receipt.order_cash_received,
      receipt.order_debit_received,
      receipt.order_cash_change_due,

      receipt.order_quantity,
      receipt.order_pre_discount_pre_tax_total,
      receipt.order_total_post_discount_pre_tax_total,
      receipt.order_cart_level_discounts,
      receipt.order_total_item_level_discounts,
      receipt.order_total_discounts,
      receipt.order_total_taxes,
      receipt.order_total_local_cannabis_tax,
      receipt.order_total_excise_tax,
      receipt.order_total_sales_tax,
      receipt.order_total_collected_post_discount_post_tax_post_fees,

      receipt.cart_deals_payload,
      receipt.buyxgety_discount_total_payload,
      receipt.buyxgety_campaigns_payload,
      receipt.product_deal_discount_total_payload,
      receipt.product_deal_deals_payload,
      receipt.product_coupon_discounts_total_payload,
      receipt.product_coupons_payload,

      c.customer_id AS customer_id,

      oi.inventory_pack_id AS sent_to_fulfillment_by_id,
      CASE
        WHEN o2.is_weedmap = 1 THEN 'Weedmaps'
        ELSE CONCAT(TRIM(emp.firstname), ' ', TRIM(emp.lastname))
      END AS sent_to_fulfillment_by,

      o2.delivered_datetime AS order_received_at_utc,
      CONVERT_TZ(o2.delivered_datetime, 'UTC', 'America/Los_Angeles') AS order_received_at,

      o2.date_added AS fulfillment_began_at_utc,
      CONVERT_TZ(o2.date_added, 'UTC', 'America/Los_Angeles') AS fulfillment_began_at,

      o2.delivered_datetime AS fulfilled_at_utc,
      CONVERT_TZ(o2.delivered_datetime, 'UTC', 'America/Los_Angeles') AS fulfilled_at,

      CONVERT_TZ(
        CASE WHEN o2.delivered_datetime IS NOT NULL AND o2.order_status_id = 4 THEN o2.delivered_datetime ELSE NULL END,
        'UTC','America/Los_Angeles'
      ) AS completed_at,

      o2.driver_id AS delivered_by_id,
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
      a.state AS customer_state,

      dpos.id AS store_id,
      dpos.display_name AS store_name,

      CASE
        WHEN o2.order_type = 'PICK_UP' THEN 'Pick Up'
        WHEN op_flags.has_asap = 1 THEN 'ASAP'
        WHEN op_flags.has_sched = 1 THEN 'Scheduled'
        WHEN o2.placed_by_admin = 1 THEN 'Admin'
        WHEN dpos.name LIKE '%weedmaps%' THEN 'Weedmaps'
      END AS order_source,

      op_flags.sub_order_sources AS sub_order_sources,

      vo.created_at AS void_timestamp,
      CONCAT(TRIM(voided.firstname), ' ', TRIM(voided.lastname)) AS voided_by,
      vo.user_id AS voided_by_id,
      vo.reason AS void_reason,
      vo.notes AS void_notes

    FROM oc_order o2
    INNER JOIN oc_address a ON a.address_id = o2.address_id
    INNER JOIN oc_customer c ON c.customer_id = o2.customer_id AND c.country_code = 1
    INNER JOIN domains dpos ON dpos.id = o2.domain_id AND dpos.is_pos = 1
    LEFT JOIN user_roles ur ON ur.id = c.user_role_id
    LEFT JOIN driver_phone_number ON driver_phone_number.id = o2.driver_id

    JOIN (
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
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1
            ELSE 1
          END
          *
          CAST(
            REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.creditsSpent')),'0'),'$',''),',',''),'-','')
            AS DECIMAL(10,2)
          )
        ) AS order_total_wallet_credits_spent,

        CAST(
          REPLACE(REPLACE(REPLACE(
            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.creditsEarned')),'0'),
            '$',''
          ),',',''),' ','')
          AS DECIMAL(10,2)
        ) AS wallet_credits_received_total,

        CAST(
          REPLACE(REPLACE(REPLACE(
            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.creditBackRewardDeducted')),'0'),
            '$',''
          ),',',''),' ','')
          AS DECIMAL(10,2)
        ) AS wallet_credits_rewards_deducted_total,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT')
            THEN 0
          ELSE ABS(
            CAST(
              REPLACE(REPLACE(REPLACE(REPLACE(
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.loyaltyDiscountTotal')),'0'),
                '$',''
              ),',',''),' ',''),'+','')
              AS DECIMAL(10,2)
            )
          )
        END AS loyalty_discount_amount_total,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT')
            THEN 0
          ELSE CAST(
            REPLACE(REPLACE(REPLACE(
              COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.loyaltyDiscountPercentage')),'0'),
              '%',''
            ),' ',''),'+','')
            AS DECIMAL(10,2)
          )
        END AS loyalty_discount_percentage_total,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT')
            THEN 0
          ELSE ABS(
            CAST(
              REPLACE(REPLACE(REPLACE(REPLACE(
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.nextOrderDiscountTotal')),'0'),
                '$',''
              ),',',''),' ',''),'+','')
              AS DECIMAL(10,2)
            )
          )
        END AS next_order_discount_amount_total,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT')
            THEN 0
          ELSE CAST(
            REPLACE(REPLACE(REPLACE(
              COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.nextOrderDiscountPercentage')),'0'),
              '%',''
            ),' ',''),'+','')
            AS DECIMAL(10,2)
          )
        END AS next_order_discount_percentage_total,

        COALESCE(
          CASE
            WHEN JSON_SEARCH(r.payload,'one','PRE-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]') IS NULL THEN NULL
            ELSE CAST(
              REPLACE(REPLACE(REPLACE(
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                  r.payload,
                  REPLACE(
                    JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','PRE-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]')),
                    '][0]','][1]'
                  )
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
                  REPLACE(
                    JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]')),
                    '][0]','][1]'
                  )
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
                        REPLACE(
                          JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]')),
                          '][0]','][1]'
                        )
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
                        REPLACE(
                          JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]')),
                          '][0]','][1]'
                        )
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
            ELSE
              COALESCE(
                CASE
                  WHEN JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]') IS NULL THEN NULL
                  ELSE CAST(
                    REPLACE(REPLACE(REPLACE(
                      COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                        r.payload,
                        REPLACE(
                          JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]')),
                          '][0]','][1]'
                        )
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
                        REPLACE(
                          JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]')),
                          '][0]','][1]'
                        )
                      )),'0'),
                      '$',''
                    ),',',''),' ','')
                    AS DECIMAL(10,2)
                  )
                END,
                COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.subtotal') AS DECIMAL(10,2)), 0)
              )
          END
        ) AS order_total_post_discount_pre_tax_total,

        (
  CASE
    WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
      CASE
        WHEN JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]') IS NULL THEN 0
        ELSE
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) = 'PURCHASE_RECEIPT' THEN
              ABS(
                COALESCE(
                  CAST(
                    REPLACE(REPLACE(REPLACE(
                      COALESCE(
                        JSON_UNQUOTE(JSON_EXTRACT(
                          r.payload,
                          REPLACE(
                            JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]')),
                            '][0]','][1]'
                          )
                        )),
                        '0'
                      ),
                      '$',''
                    ),',',''),' ','')
                    AS DECIMAL(10,2)
                  ),
                  0
                )
              )
            ELSE
              COALESCE(
                CAST(
                  REPLACE(REPLACE(REPLACE(
                    COALESCE(
                      JSON_UNQUOTE(JSON_EXTRACT(
                        r.payload,
                        REPLACE(
                          JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]')),
                          '][0]','][1]'
                        )
                      )),
                      '0'
                    ),
                    '$',''
                  ),',',''),' ','')
                  AS DECIMAL(10,2)
                ),
                0
              )
          END
      END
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
                SELECT SUM(
                  COALESCE(CAST(JSON_EXTRACT(r.payload,
                    CONCAT('$.reporting.products[', i.n, '].discounts.deal.discountAmount')
                  ) AS DECIMAL(10,2)), 0)
                  +
                  COALESCE(CAST(JSON_EXTRACT(r.payload,
                    CONCAT('$.reporting.products[', i.n, '].discounts.campaign.buyXGetY.discountAmount')
                  ) AS DECIMAL(10,2)), 0)
                  +
                  COALESCE(CAST(JSON_EXTRACT(r.payload,
                    CONCAT('$.reporting.products[', i.n, '].discounts.coupons.itemLevel.discountAmount')
                  ) AS DECIMAL(10,2)), 0)
                )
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

        (
  (
    CASE
      WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
        CASE
          WHEN JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]') IS NULL THEN 0
          ELSE
            CASE
              WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) = 'PURCHASE_RECEIPT' THEN
                ABS(
                  COALESCE(
                    CAST(
                      REPLACE(REPLACE(REPLACE(
                        COALESCE(
                          JSON_UNQUOTE(JSON_EXTRACT(
                            r.payload,
                            REPLACE(
                              JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]')),
                              '][0]','][1]'
                            )
                          )),
                          '0'
                        ),
                        '$',''
                      ),',',''),' ','')
                      AS DECIMAL(10,2)
                    ),
                    0
                  )
                )
              ELSE
                COALESCE(
                  CAST(
                    REPLACE(REPLACE(REPLACE(
                      COALESCE(
                        JSON_UNQUOTE(JSON_EXTRACT(
                          r.payload,
                          REPLACE(
                            JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','REFUND DISCOUNT',NULL,'$.tax[*][0]')),
                            '][0]','][1]'
                          )
                        )),
                        '0'
                      ),
                      '$',''
                    ),',',''),' ','')
                    AS DECIMAL(10,2)
                  ),
                  0
                )
            END
        END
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
  )
  +
  (
    CASE
      WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
      ELSE COALESCE((
        SELECT SUM(
          COALESCE(CAST(JSON_EXTRACT(r.payload,
            CONCAT('$.reporting.products[', i.n, '].discounts.deal.discountAmount')
          ) AS DECIMAL(10,2)), 0)
          +
          COALESCE(CAST(JSON_EXTRACT(r.payload,
            CONCAT('$.reporting.products[', i.n, '].discounts.campaign.buyXGetY.discountAmount')
          ) AS DECIMAL(10,2)), 0)
          +
          COALESCE(CAST(JSON_EXTRACT(r.payload,
            CONCAT('$.reporting.products[', i.n, '].discounts.coupons.itemLevel.discountAmount')
          ) AS DECIMAL(10,2)), 0)
        )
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
      + ABS(
          CAST(
            REPLACE(REPLACE(REPLACE(REPLACE(
              COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.loyaltyDiscountTotal')),'0'),
              '$',''
            ),',',''),' ',''),'+','')
            AS DECIMAL(10,2)
          )
        )
      + ABS(
          CAST(
            REPLACE(REPLACE(REPLACE(REPLACE(
              COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.nextOrderDiscountTotal')),'0'),
              '$',''
            ),',',''),' ',''),'+','')
            AS DECIMAL(10,2)
          )
        )
      + ABS(
          CAST(
            REPLACE(REPLACE(REPLACE(REPLACE(
              COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.creditsSpent')),'0'),
              '$',''
            ),',',''),' ',''),'+','')
            AS DECIMAL(10,2)
          )
        )
    END
  )
) AS order_total_discounts,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              (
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
            ELSE COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.totalTax') AS DECIMAL(10,2)),0)
          END
        ) AS order_total_taxes,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              CASE WHEN JSON_SEARCH(r.payload,'one','Local Cannabis Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                   ELSE CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                     REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Local Cannabis Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                   )),'$',''),',',''),' ','') AS DECIMAL(10,2)) END
            ELSE COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.localTax') AS DECIMAL(10,2)),0)
          END
        ) AS order_total_local_cannabis_tax,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              CASE WHEN JSON_SEARCH(r.payload,'one','Excise Tax',NULL,'$.tax[*][0]') IS NULL THEN 0
                   ELSE CAST(REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,
                     REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','Excise Tax',NULL,'$.tax[*][0]')),'][0]','][1]')
                   )),'$',''),',',''),' ','') AS DECIMAL(10,2)) END
            ELSE COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.exciseTax') AS DECIMAL(10,2)),0)
          END
        ) AS order_total_excise_tax,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN
              (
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
                    ELSE CAST(
                      REPLACE(REPLACE(REPLACE(
                        COALESCE(JSON_UNQUOTE(JSON_EXTRACT(
                          r.payload,
                          REPLACE(
                            JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','POST-DISCOUNT SUBTOTAL',NULL,'$.tax[*][0]')),
                            '][0]','][1]'
                          )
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
                          REPLACE(
                            JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','SUBTOTAL',NULL,'$.tax[*][0]')),
                            '][0]','][1]'
                          )
                        )),'0'),
                        '$',''
                      ),',',''),' ','')
                      AS DECIMAL(10,2)
                    )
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
                + COALESCE(CAST(JSON_EXTRACT(r.payload,'$.reporting.taxes.totalTax') AS DECIMAL(10,2)),0)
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
                        COALESCE(
                          JSON_UNQUOTE(JSON_EXTRACT(
                            r.payload,
                            REPLACE(JSON_UNQUOTE(JSON_SEARCH(r.payload,'one','CASH PAID OUT',NULL,'$.total_cash_debit_received[*][0]')),'][0]','][1]')
                          )),
                          '0'
                        ),
                        '$',''
                      ),',',''),
                      ' ',''
                      ) AS DECIMAL(10,2)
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

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
          ELSE COALESCE(
            CAST(
              REPLACE(REPLACE(REPLACE(
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.debit_received')),'0'),
                '$',''
              ),',',''),' ','')
              AS DECIMAL(10,2)
            ),
            0
          )
        END AS order_debit_received,

        (
          CASE
            WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
            ELSE
              COALESCE(
                CAST(REPLACE(REPLACE(REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.change_due')),'0'),'$',''),',',''),' ','') AS DECIMAL(10,2)),
                0
              )
          END
        ) AS order_cash_change_due,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
          ELSE cartlvl_rpt.cart_deals
        END AS cart_deals_payload,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
          ELSE COALESCE(bxgy_rpt.buyxgety_discount_total, 0)
        END AS buyxgety_discount_total_payload,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
          ELSE bxgy_rpt.buyxgety_campaigns
        END AS buyxgety_campaigns_payload,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
          ELSE COALESCE(deal_rpt.deal_discount_total, 0)
        END AS product_deal_discount_total_payload,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
          ELSE deal_rpt.deal_deals
        END AS product_deal_deals_payload,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN 0
          ELSE COALESCE(itemlvl_rpt.product_coupon_discounts_total, 0)
        END AS product_coupon_discounts_total_payload,

        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT','PURCHASE_RECEIPT') THEN NULL
          ELSE itemlvl_rpt.product_coupons
        END AS product_coupons_payload

      FROM order_receipt_payloads r

      LEFT JOIN (
        SELECT
          a.order_id,
          a.receipt_id,
          CASE
            WHEN COUNT(*) = 0 THEN NULL
            ELSE CONCAT(
              '[',
              GROUP_CONCAT(
                CONCAT(
                  '{',
                    '"type":', IF(a.type_label IS NULL, 'null', JSON_QUOTE(a.type_label)),
                  ',"couponId":', IF(a.coupon_id IS NULL, 'null', a.coupon_id),
                  ',"couponName":', IF(a.coupon_name IS NULL OR a.coupon_name='', 'null', JSON_QUOTE(a.coupon_name)),
                  ',"discountType":', IF(a.discount_type IS NULL OR a.discount_type='', 'null', JSON_QUOTE(a.discount_type)),
                  ',"discountPercentage":', IF(a.percentage IS NULL, 'null', TRIM(TRAILING '0' FROM TRIM(TRAILING '.' FROM CAST(a.percentage AS CHAR)))),
                  ',"discountPercentageApplied":', IF(a.new_percentage_value IS NULL, 'null', TRIM(TRAILING '0' FROM TRIM(TRAILING '.' FROM CAST(a.new_percentage_value AS CHAR)))),
                  ',"discountAmount":', ROUND(a.discount_amount, 2),
                  '}'
                )
                ORDER BY a.type_label, a.coupon_id, a.coupon_name, a.discount_type
                SEPARATOR ','
              ),
              ']'
            )
          END AS cart_deals
        FROM (
          SELECT
            t.order_id,
            t.receipt_id,
            t.type_label,
            t.coupon_id,
            t.coupon_name,
            t.discount_type,
            MAX(t.percentage) AS percentage,
            MAX(t.new_percentage_value) AS new_percentage_value,
            MAX(t.discount_amount) AS discount_amount
          FROM (
            SELECT
              rcl.order_id,
              rcl.id AS receipt_id,

              CASE
                WHEN JSON_UNQUOTE(JSON_EXTRACT(rcl.payload,
                  CONCAT('$.reporting.products[', p.n, '].discounts.coupons.cartLevel.coupons[', c.n, '].type')
                )) = 'manual' THEN 'Admin'
                WHEN JSON_UNQUOTE(JSON_EXTRACT(rcl.payload,
                  CONCAT('$.reporting.products[', p.n, '].discounts.coupons.cartLevel.coupons[', c.n, '].type')
                )) = 'generic' THEN 'Coupon'
                ELSE NULL
              END AS type_label,

              CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(rcl.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.cartLevel.coupons[', c.n, '].couponId')
              )), 'null') AS UNSIGNED) AS coupon_id,

              NULLIF(JSON_UNQUOTE(JSON_EXTRACT(rcl.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.cartLevel.coupons[', c.n, '].couponName')
              )), '') AS coupon_name,

              NULLIF(JSON_UNQUOTE(JSON_EXTRACT(rcl.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.cartLevel.coupons[', c.n, '].discountType')
              )), '') AS discount_type,

              CAST(JSON_EXTRACT(rcl.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.cartLevel.coupons[', c.n, '].percentage')
              ) AS DECIMAL(18,8)) AS percentage,

              CAST(JSON_EXTRACT(rcl.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.cartLevel.coupons[', c.n, '].newPercentageValue')
              ) AS DECIMAL(18,8)) AS new_percentage_value,

              COALESCE(
                CAST(JSON_EXTRACT(rcl.payload,
                  CONCAT('$.reporting.products[', p.n, '].discounts.coupons.cartLevel.coupons[', c.n, '].discountAmount')
                ) AS DECIMAL(10,2)),
                0
              ) AS discount_amount

            FROM order_receipt_payloads rcl
            JOIN (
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
            ) p ON 1=1
            JOIN (
              SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
              UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
            ) c ON 1=1
            WHERE (@order_id IS NULL OR rcl.order_id = @order_id)
              AND (@receipt_id IS NULL OR rcl.id = @receipt_id)
              AND p.n < JSON_LENGTH(rcl.payload,'$.reporting.products')
              AND c.n < COALESCE(JSON_LENGTH(rcl.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.cartLevel.coupons')
              ), 0)
          ) t
          GROUP BY
            t.order_id,
            t.receipt_id,
            t.type_label,
            t.coupon_id,
            t.coupon_name,
            t.discount_type
          HAVING MAX(t.discount_amount) <> 0
        ) a
        GROUP BY a.order_id, a.receipt_id
      ) cartlvl_rpt
        ON cartlvl_rpt.order_id   = r.order_id
       AND cartlvl_rpt.receipt_id = r.id

      LEFT JOIN (
        SELECT
          t.order_id,
          t.receipt_id,
          ROUND(SUM(t.discount_amount), 2) AS buyxgety_discount_total,
          CASE
            WHEN COUNT(*) = 0 THEN NULL
            ELSE CONCAT(
              '[',
              GROUP_CONCAT(
                CONCAT(
                  '{"campaignId":', t.campaign_id,
                  ',"campaignName":', JSON_QUOTE(t.campaign_name),
                  ',"discountAmount":', ROUND(t.discount_amount, 2),
                  '}'
                )
                ORDER BY t.campaign_id
                SEPARATOR ','
              ),
              ']'
            )
          END AS buyxgety_campaigns
        FROM (
          SELECT
            rbx.order_id,
            rbx.id AS receipt_id,
            CAST(JSON_EXTRACT(rbx.payload,
              CONCAT('$.reporting.products[', i.n, '].discounts.campaign.buyXGetY.campaignId')
            ) AS UNSIGNED) AS campaign_id,
            NULLIF(JSON_UNQUOTE(JSON_EXTRACT(rbx.payload,
              CONCAT('$.reporting.products[', i.n, '].discounts.campaign.buyXGetY.campaignName')
            )), '') AS campaign_name,
            SUM(
              COALESCE(
                CAST(JSON_EXTRACT(rbx.payload,
                  CONCAT('$.reporting.products[', i.n, '].discounts.campaign.buyXGetY.discountAmount')
                ) AS DECIMAL(10,2)),
                0
              )
            ) AS discount_amount
          FROM order_receipt_payloads rbx
          JOIN (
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
          ) i ON 1=1
          WHERE (@order_id IS NULL OR rbx.order_id = @order_id)
            AND (@receipt_id IS NULL OR rbx.id = @receipt_id)
            AND i.n < JSON_LENGTH(rbx.payload,'$.reporting.products')
          GROUP BY rbx.order_id, rbx.id, campaign_id, campaign_name
          HAVING campaign_id IS NOT NULL
             AND campaign_name IS NOT NULL
             AND discount_amount <> 0
        ) t
        GROUP BY t.order_id, t.receipt_id
      ) bxgy_rpt
        ON bxgy_rpt.order_id   = r.order_id
       AND bxgy_rpt.receipt_id = r.id

      LEFT JOIN (
        SELECT
          t.order_id,
          t.receipt_id,
          ROUND(SUM(t.discount_amount), 2) AS deal_discount_total,
          CASE
            WHEN COUNT(*) = 0 THEN NULL
            ELSE CONCAT(
              '[',
              GROUP_CONCAT(
                CONCAT(
                  '{"dealId":', t.deal_id,
                  ',"dealName":', JSON_QUOTE(t.deal_name),
                  ',"discountAmount":', ROUND(t.discount_amount, 2),
                  '}'
                )
                ORDER BY t.deal_id
                SEPARATOR ','
              ),
              ']'
            )
          END AS deal_deals
        FROM (
          SELECT
            rdx.order_id,
            rdx.id AS receipt_id,
            CAST(JSON_EXTRACT(rdx.payload,
              CONCAT('$.reporting.products[', i.n, '].discounts.deal.dealId')
            ) AS UNSIGNED) AS deal_id,
            NULLIF(JSON_UNQUOTE(JSON_EXTRACT(rdx.payload,
              CONCAT('$.reporting.products[', i.n, '].discounts.deal.dealName')
            )), '') AS deal_name,
            SUM(
              COALESCE(
                CAST(JSON_EXTRACT(rdx.payload,
                  CONCAT('$.reporting.products[', i.n, '].discounts.deal.discountAmount')
                ) AS DECIMAL(10,2)),
                0
              )
            ) AS discount_amount
          FROM order_receipt_payloads rdx
          JOIN (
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
          ) i ON 1=1
          WHERE (@order_id IS NULL OR rdx.order_id = @order_id)
            AND (@receipt_id IS NULL OR rdx.id = @receipt_id)
            AND i.n < JSON_LENGTH(rdx.payload,'$.reporting.products')
          GROUP BY rdx.order_id, rdx.id, deal_id, deal_name
          HAVING deal_id IS NOT NULL
             AND deal_name IS NOT NULL
             AND discount_amount <> 0
        ) t
        GROUP BY t.order_id, t.receipt_id
      ) deal_rpt
        ON deal_rpt.order_id   = r.order_id
       AND deal_rpt.receipt_id = r.id

      LEFT JOIN (
        SELECT
          x.order_id,
          x.receipt_id,
          ROUND(SUM(x.discount_amount), 2) AS product_coupon_discounts_total,
          CASE
            WHEN COUNT(*) = 0 THEN NULL
            ELSE CONCAT(
              '[',
              GROUP_CONCAT(
                CONCAT(
                  '{',
                    '"type":',        IF(x.type_label IS NULL, 'null', JSON_QUOTE(x.type_label)),
                  ',"couponCode":',  IF(x.coupon_code IS NULL OR x.coupon_code='', 'null', JSON_QUOTE(x.coupon_code)),
                  ',"couponName":',  IF(x.coupon_name IS NULL OR x.coupon_name='', 'null', JSON_QUOTE(x.coupon_name)),
                  ',"discountType":',IF(x.discount_type IS NULL OR x.discount_type='', 'null', JSON_QUOTE(x.discount_type)),
                  ',"discountAmount":', ROUND(x.discount_amount, 2),
                  ',"discountNote":', IF(x.discount_note IS NULL OR x.discount_note='', 'null', JSON_QUOTE(x.discount_note)),
                  ',"discountValue":',IF(x.discount_value IS NULL OR x.discount_value='', 'null', JSON_QUOTE(x.discount_value)),
                  ',"discountValueApplied":', IF(x.discount_value_applied IS NULL, 'null', TRIM(TRAILING '0' FROM TRIM(TRAILING '.' FROM CAST(x.discount_value_applied AS CHAR)))),
                  '}'
                )
                ORDER BY x.type_label, x.coupon_code, x.coupon_name, x.discount_type
                SEPARATOR ','
              ),
              ']'
            )
          END AS product_coupons
        FROM (
          SELECT
            t.order_id,
            t.receipt_id,
            t.type_label,
            t.coupon_code,
            t.coupon_name,
            t.discount_type,
            t.discount_note,
            t.discount_value,
            t.discount_value_applied,
            ROUND(SUM(t.discount_amount), 2) AS discount_amount
          FROM (
            SELECT
              ril.order_id,
              ril.id AS receipt_id,

              CASE
                WHEN JSON_UNQUOTE(JSON_EXTRACT(ril.payload,
                  CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].type')
                )) = 'manual' THEN 'Admin'
                WHEN JSON_UNQUOTE(JSON_EXTRACT(ril.payload,
                  CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].type')
                )) = 'generic' THEN 'Coupon'
                ELSE NULL
              END AS type_label,

              NULLIF(JSON_UNQUOTE(JSON_EXTRACT(ril.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].couponCode')
              )), '') AS coupon_code,

              NULLIF(JSON_UNQUOTE(JSON_EXTRACT(ril.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].couponName')
              )), '') AS coupon_name,

              NULLIF(JSON_UNQUOTE(JSON_EXTRACT(ril.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].discountType')
              )), '') AS discount_type,

              NULLIF(JSON_UNQUOTE(JSON_EXTRACT(ril.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].discountNote')
              )), '') AS discount_note,

              COALESCE(
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT(ril.payload,
                  CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].discountValue')
                )), ''),
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT(ril.payload,
                  CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].discount')
                )), '')
              ) AS discount_value,

              CAST(JSON_EXTRACT(ril.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].newPercentageValue')
              ) AS DECIMAL(18,8)) AS discount_value_applied,

              COALESCE(
                CAST(JSON_EXTRACT(ril.payload,
                  CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons[', c.n, '].discountAmount')
                ) AS DECIMAL(10,2)),
                0
              ) AS discount_amount

            FROM order_receipt_payloads ril
            JOIN (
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
            ) p ON 1=1
            JOIN (
              SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
              UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
            ) c ON 1=1

            WHERE (@order_id IS NULL OR ril.order_id = @order_id)
              AND (@receipt_id IS NULL OR ril.id = @receipt_id)
              AND p.n < JSON_LENGTH(ril.payload,'$.reporting.products')
              AND c.n < COALESCE(JSON_LENGTH(ril.payload,
                CONCAT('$.reporting.products[', p.n, '].discounts.coupons.itemLevel.coupons')
              ), 0)
          ) t
          GROUP BY
            t.order_id,
            t.receipt_id,
            t.type_label,
            t.coupon_code,
            t.coupon_name,
            t.discount_type,
            t.discount_note,
            t.discount_value,
            t.discount_value_applied
          HAVING discount_amount <> 0
        ) x
        GROUP BY x.order_id, x.receipt_id
      ) itemlvl_rpt
        ON itemlvl_rpt.order_id   = r.order_id
       AND itemlvl_rpt.receipt_id = r.id

      WHERE (@order_id IS NULL OR r.order_id = @order_id)
        AND (@receipt_id IS NULL OR r.id = @receipt_id)
    ) receipt ON receipt.order_id = o2.order_id

    LEFT JOIN order_inventory oi ON oi.order_id = o2.order_id
    LEFT JOIN oc_customer emp ON emp.customer_id = oi.inventory_pack_id

    LEFT JOIN void_orders vo ON vo.order_id = o2.order_id
    LEFT JOIN oc_customer voided ON voided.customer_id = vo.user_id

    LEFT JOIN (
      SELECT
        op.order_id,
        MAX(op.product_added_from LIKE '%ASAP%') AS has_asap,
        MAX(op.product_added_from LIKE '%Scheduled%') AS has_sched,
        (
          SELECT GROUP_CONCAT(DISTINCT op2.product_added_from ORDER BY op2.product_added_from SEPARATOR ', ')
          FROM oc_order_product op2
          WHERE (@order_id IS NULL OR op2.order_id = @order_id)
            AND op2.product_added_from IN (
              'Other products you may like list',
              'Schedule List-All Vapes',
              'Schedule List-Flower',
              'Schedule List-Pre-Roll'
            )
        ) AS sub_order_sources
      FROM oc_order_product op
      WHERE (@order_id IS NULL OR op.order_id = @order_id)
      GROUP BY op.order_id
    ) op_flags ON op_flags.order_id = o2.order_id

    WHERE (@order_id IS NULL OR o2.order_id = @order_id)
      AND o2.date_added >= '2024-12-01 00:00:00'
  ) base

  LEFT JOIN (
    SELECT
      r1.order_id,
      r1.id AS receipt_id,
      CAST(JSON_EXTRACT(r1.payload,'$.reporting.budtenderId') AS UNSIGNED) AS budtender_id_json,
      CAST(JSON_EXTRACT(r1.payload,'$.reporting.registerId') AS UNSIGNED) AS drawer_id_json,
      COALESCE(
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r1.payload,'$.reporting.registerName')),''),
        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r1.payload,'$.drawerName')),'')
      ) AS drawer_name_json
    FROM order_receipt_payloads r1
    WHERE (@order_id IS NULL OR r1.order_id = @order_id)
      AND (@receipt_id IS NULL OR r1.id = @receipt_id)
  ) rmeta
    ON rmeta.order_id   = base.order_id
   AND rmeta.receipt_id = base.receipt_id

  LEFT JOIN oc_customer bud ON bud.customer_id = rmeta.budtender_id_json

  LEFT JOIN (
    SELECT s1.order_id, s1.packed_by
    FROM schedule_order_barcodes s1
    JOIN (
      SELECT order_id, MAX(created_at) AS mx
      FROM schedule_order_barcodes
      WHERE (@order_id IS NULL OR order_id = @order_id) AND status IN (4,5,6,7)
      GROUP BY order_id
    ) m ON m.order_id=s1.order_id AND s1.created_at=m.mx
    WHERE (@order_id IS NULL OR s1.order_id = @order_id) AND s1.status IN (4,5,6,7)
  ) sob_fulfilled ON sob_fulfilled.order_id = base.order_id
  LEFT JOIN oc_customer emp_fulfilled ON emp_fulfilled.customer_id = sob_fulfilled.packed_by

  LEFT JOIN (
    SELECT oh.order_id, oh.driver_id
    FROM oc_order_history oh
    JOIN oc_order oo ON oo.order_id = oh.order_id
    JOIN (SELECT order_id, MAX(date_added) AS mx_date FROM oc_order_history WHERE (@order_id IS NULL OR order_id=@order_id) GROUP BY order_id) m1
      ON m1.order_id = oh.order_id AND m1.mx_date = oh.date_added
    JOIN (SELECT order_id, date_added, MAX(order_history_id) AS mx_hist_id
          FROM oc_order_history WHERE (@order_id IS NULL OR order_id=@order_id) GROUP BY order_id, date_added) m2
      ON m2.order_id = oh.order_id AND m2.date_added = oh.date_added AND m2.mx_hist_id = oh.order_history_id
    WHERE (@order_id IS NULL OR oh.order_id=@order_id) AND oo.order_type='DELIVERY' AND oh.driver_id IS NOT NULL
  ) sold_by_last_driver ON sold_by_last_driver.order_id = base.order_id
  LEFT JOIN oc_customer sold_by_driver ON sold_by_driver.customer_id = sold_by_last_driver.driver_id

  LEFT JOIN (
    SELECT oh.order_id, oh.admin_id
    FROM oc_order_history oh
    JOIN oc_order oo ON oo.order_id = oh.order_id
    JOIN (SELECT order_id, MAX(date_added) AS mx_date FROM oc_order_history WHERE (@order_id IS NULL OR order_id=@order_id) GROUP BY order_id) m1
      ON m1.order_id = oh.order_id AND m1.mx_date = oh.date_added
    JOIN (SELECT order_id, date_added, MAX(order_history_id) AS mx_hist_id
          FROM oc_order_history WHERE (@order_id IS NULL OR order_id=@order_id) GROUP BY order_id, date_added) m2
      ON m2.order_id = oh.order_id AND m2.date_added = oh.date_added AND m2.mx_hist_id = oh.order_history_id
    WHERE (@order_id IS NULL OR oh.order_id=@order_id) AND oo.order_type IN ('PICK_UP','WALK_IN') AND oh.admin_id IS NOT NULL
  ) sold_by_last_admin ON sold_by_last_admin.order_id = base.order_id
  LEFT JOIN oc_customer sold_by_admin ON sold_by_admin.customer_id = sold_by_last_admin.admin_id

  LEFT JOIN (
    SELECT
      pick.order_id,
      pick.receipt_id,
      pick.room_id,
      br.name AS room_name
    FROM
    (
      SELECT
        c.order_id,
        c.receipt_id,
        MIN(c.room_id) AS room_id
      FROM
      (
        SELECT
          soi.order_id,
          soi.order_receipt_payload_id AS receipt_id,
          ipd.room_id,
          COUNT(*) AS cnt
        FROM schedule_order_inventory soi
        JOIN inventory_packs_details ipd ON ipd.id = soi.inventory_pack_id
        WHERE (@order_id IS NULL OR soi.order_id = @order_id)
          AND soi.order_receipt_payload_id IS NOT NULL
          AND (@receipt_id IS NULL OR soi.order_receipt_payload_id = @receipt_id)
        GROUP BY soi.order_id, soi.order_receipt_payload_id, ipd.room_id
      ) c
      JOIN
      (
        SELECT
          c2.order_id,
          c2.receipt_id,
          MAX(c2.cnt) AS max_cnt
        FROM
        (
          SELECT
            soi.order_id,
            soi.order_receipt_payload_id AS receipt_id,
            ipd.room_id,
            COUNT(*) AS cnt
          FROM schedule_order_inventory soi
          JOIN inventory_packs_details ipd ON ipd.id = soi.inventory_pack_id
          WHERE (@order_id IS NULL OR soi.order_id = @order_id)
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
      r.id AS drawer_id,
      (
        SELECT MIN(ral2.created_at)
        FROM register_activity_log ral2
        WHERE ral2.order_id = ral.order_id
          AND ral2.action IN (8,12)
      ) AS checked_in_at_utc
    FROM register_activity_log ral
    JOIN (
      SELECT x.order_id, MAX(x.id) AS mx_id
      FROM register_activity_log x
      JOIN (
        SELECT order_id, MAX(created_at) AS mx_created
        FROM register_activity_log
        WHERE (@order_id IS NULL OR order_id = @order_id)
        GROUP BY order_id
      ) m ON m.order_id = x.order_id AND m.mx_created = x.created_at
      WHERE (@order_id IS NULL OR x.order_id = @order_id)
      GROUP BY x.order_id
    ) pick ON pick.order_id = ral.order_id AND pick.mx_id = ral.id
    JOIN registers r ON r.id = ral.register_id
  ) drawer ON drawer.order_id = base.order_id

    LEFT JOIN (
  SELECT
    z.order_id,
    z.receipt_id,
    ROUND(SUM(CASE WHEN z.is_cannabis = 1 THEN z.post_discount_line_revenue ELSE 0 END), 2) AS cannabis_revenue,
    ROUND(SUM(CASE WHEN z.is_cannabis = 0 THEN z.post_discount_line_revenue ELSE 0 END), 2) AS non_cannabis_revenue
  FROM (
    SELECT
      r2.order_id,
      r2.id AS receipt_id,

      CASE
        WHEN JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1
        ELSE 1
      END AS sign_mult,

      CASE
        WHEN JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx.n, '].isCannabis')) = true THEN 1
        ELSE 0
      END AS is_cannabis,

      (
        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r2.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1
          ELSE 1
        END
        *
        COALESCE(
          CAST(JSON_EXTRACT(r2.payload, CONCAT('$.reporting.products[', idx.n, '].taxes.subtotal')) AS DECIMAL(10,2)),
          0
        )
      ) AS post_discount_line_revenue

    FROM order_receipt_payloads r2
    JOIN (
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
    ) idx
      ON idx.n < JSON_LENGTH(r2.payload,'$.reporting.products')

    WHERE (@order_id IS NULL OR r2.order_id = @order_id)
      AND (@receipt_id IS NULL OR r2.id = @receipt_id)
  ) z
  GROUP BY z.order_id, z.receipt_id
) rev
  ON rev.order_id = base.order_id
 AND rev.receipt_id = base.receipt_id

  /* FULL signed quantity reversal for actual cost */
  LEFT JOIN (
    SELECT
      x.order_id,
      x.receipt_id,
      ROUND(SUM(COALESCE(vp2.amount, 0) * (x.sign_mult * x.qty)), 2) AS order_cost
    FROM (
      SELECT
        r3.order_id,
        r3.id AS receipt_id,
        idx2.n AS reporting_product_index,
        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r3.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1
          ELSE 1
        END AS sign_mult,
        COALESCE(
          CAST(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx2.n, '].quantity'))) AS DECIMAL(10,2)),
          0
        ) AS qty,
        COALESCE(
          CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx2.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED),
          (
            SELECT CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.products[', j.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED)
            FROM (
              SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
              UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
              UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
              UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
              UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
              UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
            ) j
            WHERE j.n < JSON_LENGTH(r3.payload, '$.products')
              AND CAST(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.products[', j.n, '].product_id'))) AS UNSIGNED)
                  = CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))),'0') AS UNSIGNED)
            LIMIT 1
          )
        ) AS vendor_purchase_id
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
      ) idx2 ON idx2.n < JSON_LENGTH(r3.payload, '$.reporting.products')
      WHERE (@order_id IS NULL OR r3.order_id = @order_id)
        AND (@receipt_id IS NULL OR r3.id = @receipt_id)
    ) x
    LEFT JOIN vendor_purchase vp2 ON vp2.id = x.vendor_purchase_id
    GROUP BY x.order_id, x.receipt_id
  ) ocost
    ON ocost.order_id = base.order_id
   AND ocost.receipt_id = base.receipt_id

  /* FULL signed quantity reversal for catalog cost */
  LEFT JOIN (
    SELECT
      x.order_id,
      x.receipt_id,
      ROUND(SUM(COALESCE(p.unit_cost, 0) * (x.sign_mult * x.qty)), 2) AS catalog_cost
    FROM (
      SELECT
        r3.order_id,
        r3.id AS receipt_id,
        idx2.n AS reporting_product_index,
        CASE
          WHEN JSON_UNQUOTE(JSON_EXTRACT(r3.payload,'$.receiptType')) IN ('RETURN_RECEIPT','EXCHANGE_RECEIPT') THEN -1
          ELSE 1
        END AS sign_mult,
        COALESCE(
          CAST(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx2.n, '].quantity'))) AS DECIMAL(10,2)),
          0
        ) AS qty,
        CAST(
          COALESCE(
            NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))), 'null'),
            '0'
          ) AS UNSIGNED
        ) AS product_id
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
      ) idx2 ON idx2.n < JSON_LENGTH(r3.payload, '$.reporting.products')
      WHERE (@order_id IS NULL OR r3.order_id = @order_id)
        AND (@receipt_id IS NULL OR r3.id = @receipt_id)
    ) x
    LEFT JOIN products p ON p.id = x.product_id
    GROUP BY x.order_id, x.receipt_id
  ) ccost
    ON ccost.order_id = base.order_id
   AND ccost.receipt_id = base.receipt_id

  /* Consolidated return inventory counts + unsellable costs */
  LEFT JOIN (
    SELECT
      z.order_id,
      z.receipt_id,
      SUM(z.seal_broken_unit_count) AS seal_broken_unit_count,
      SUM(z.left_store_unit_count) AS left_store_unit_count,
      SUM(z.unsellable_unit_count) AS unsellable_unit_count,
      ROUND(SUM(z.unsellable_cost), 2) AS unsellable_cost,
      ROUND(SUM(z.unsellable_catalog_cost), 2) AS unsellable_catalog_cost
    FROM (
      SELECT
        soi.order_id,
        soi.order_receipt_payload_id AS receipt_id,
        oop.product_id,

        COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 THEN soi.id END) AS seal_broken_unit_count,
        COUNT(DISTINCT CASE WHEN soi.left_store  = 1 THEN soi.id END) AS left_store_unit_count,
        COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 OR soi.left_store = 1 THEN soi.id END) AS unsellable_unit_count,

        COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 OR soi.left_store = 1 THEN soi.id END) * COALESCE(vp.amount, 0) AS unsellable_cost,
        COUNT(DISTINCT CASE WHEN soi.seal_broken = 1 OR soi.left_store = 1 THEN soi.id END) * COALESCE(p.unit_cost, 0) AS unsellable_catalog_cost

      FROM schedule_order_inventory soi
      JOIN oc_order_product oop
        ON oop.order_product_id = soi.order_product_id
       AND oop.order_id = soi.order_id

      LEFT JOIN (
        SELECT
          r3.id AS receipt_id,
          CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))), '0') AS UNSIGNED) AS product_id,
          COALESCE(
            CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx2.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED),
            (
              SELECT CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.products[', j.n, '].vendorPurchaseId'))), 'null') AS UNSIGNED)
              FROM (
                SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
                UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
                UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19
                UNION ALL SELECT 20 UNION ALL SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24
                UNION ALL SELECT 25 UNION ALL SELECT 26 UNION ALL SELECT 27 UNION ALL SELECT 28 UNION ALL SELECT 29
              ) j
              WHERE j.n < JSON_LENGTH(r3.payload, '$.products')
                AND CAST(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.products[', j.n, '].product_id'))) AS UNSIGNED)
                    = CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r3.payload, CONCAT('$.reporting.products[', idx2.n, '].productId'))), '0') AS UNSIGNED)
              LIMIT 1
            )
          ) AS vendor_purchase_id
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
        ) idx2 ON idx2.n < JSON_LENGTH(r3.payload, '$.reporting.products')
        WHERE (@order_id IS NULL OR r3.order_id = @order_id)
          AND (@receipt_id IS NULL OR r3.id = @receipt_id)
      ) rpm
        ON rpm.receipt_id = soi.order_receipt_payload_id
       AND rpm.product_id = oop.product_id

      LEFT JOIN vendor_purchase vp ON vp.id = rpm.vendor_purchase_id
      LEFT JOIN products p ON p.id = oop.product_id

      WHERE (@order_id IS NULL OR soi.order_id = @order_id)
        AND soi.order_receipt_payload_id IS NOT NULL
        AND soi.return_type IN ('RETURN','EXCHANGE')
        AND (@receipt_id IS NULL OR soi.order_receipt_payload_id = @receipt_id)

      GROUP BY
        soi.order_id,
        soi.order_receipt_payload_id,
        oop.product_id,
        vp.amount,
        p.unit_cost
    ) z
    GROUP BY z.order_id, z.receipt_id
  ) rinv
    ON rinv.order_id = base.order_id
   AND rinv.receipt_id = base.receipt_id
) s ON s.order_id = o.order_id

JOIN (
  SELECT
    op.order_id,
    MAX(op.deal) AS deal_flag,
    MAX(op.deal_description) AS deal_description,
    MAX(op.volume_discount) AS volume_discount,
    MAX(op.category_volume_discount) AS category_volume_discount,
    MAX(op.order_bundle_id) AS order_bundle_id,
    MAX(op.product_deal_id) AS product_deal_id
  FROM oc_order_product op
  WHERE op.status = 1
    AND op.order_id = @order_id
  GROUP BY op.order_id
) op_order ON op_order.order_id = o.order_id

LEFT JOIN buy_x_get_y_campaign bxgy ON bxgy.id = op_order.product_deal_id
LEFT JOIN coupon cp ON cp.coupon_id = o.coupon_code_id

LEFT JOIN (
  SELECT
    order_id,
    ROUND(SUM(CASE WHEN is_gift_card_transaction=1 AND type=1 THEN amount ELSE 0 END),2) AS gift_cards_sold,
    ROUND(SUM(CASE WHEN is_gift_card_transaction=1 AND type=3 THEN amount ELSE 0 END),2) AS gift_cards_received
  FROM customer_wallet_logs
  WHERE (@order_id IS NULL OR order_id = @order_id)
  GROUP BY order_id
) wl ON wl.order_id = o.order_id

LEFT JOIN (
  SELECT
    order_id,
    ROUND(SUM(CASE WHEN payment_type=11 THEN amount ELSE 0 END),2) AS aeropay_received,
    ROUND(SUM(CASE WHEN payment_type IN (2,3,4,6,7,10,12,14,15) THEN amount ELSE 0 END),2) AS credit_received,
    ROUND(SUM(CASE WHEN payment_type=9 THEN amount ELSE 0 END),2) AS debit_cash_back,
    ROUND(SUM(CASE WHEN payment_type NOT IN (1,2,3,4,5,6,7,8,9,10,11,12,13,14,15) THEN amount ELSE 0 END),2) AS other_received
  FROM oc_customer_transaction
  WHERE (@order_id IS NULL OR order_id = @order_id)
  GROUP BY order_id
) pay ON pay.order_id = o.order_id

LEFT JOIN (
  SELECT
    t.order_id,

    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.logs, '$.card.last_4')), 'null') AS last_4_of_debit_card,
    ROUND(COALESCE(CAST(JSON_EXTRACT(t.logs, '$.cash_back') AS DECIMAL(12,2)), 0) / 100, 2) AS debit_change_given,
    ROUND(COALESCE(CAST(JSON_EXTRACT(t.logs, '$.fee') AS DECIMAL(12,2)), 0) / 100, 2) AS debit_fee,

    ROUND(
      (
        COALESCE(CAST(JSON_EXTRACT(t.logs, '$.amount') AS DECIMAL(12,2)), 0)
        + COALESCE(CAST(JSON_EXTRACT(t.logs, '$.cash_back') AS DECIMAL(12,2)), 0)
      ) / 100,
      2
    ) AS debit_received_store,

    ROUND(COALESCE(CAST(JSON_EXTRACT(t.logs, '$.tip') AS DECIMAL(12,2)), 0) / 100, 2) AS debit_tip,

    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.logs, '$.card.name')), 'null') AS debit_card_name,
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.logs, '$.card.expires')), 'null') AS debit_card_expiry,

    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.logs, '$.trans_id')), 'null') AS payomi_transaction_id,
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.logs, '$.from_uid')), 'null') AS payomi_from_uid,
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.logs, '$.muid')), 'null') AS payomi_muid,
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.logs, '$.tid')), 'null') AS payomi_tid,

    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(t.logs, '$.state')), 'null') AS payomi_transaction_state,

    CONVERT_TZ(
      FROM_UNIXTIME(
        CAST(JSON_EXTRACT(t.logs, '$.datetime') AS DECIMAL(18,6))
      ),
      'UTC',
      'America/Los_Angeles'
    ) AS debit_transaction_datetime

  FROM payomi_transaction_logs t
  JOIN (
    SELECT order_id, MAX(id) AS max_id
    FROM payomi_transaction_logs
    WHERE (@order_id IS NULL OR order_id = @order_id)
      AND JSON_UNQUOTE(JSON_EXTRACT(logs,'$.state')) = 'approved'
      AND JSON_UNQUOTE(JSON_EXTRACT(logs,'$.command')) = 'payment'
    GROUP BY order_id
  ) m ON m.order_id = t.order_id AND m.max_id = t.id

  WHERE (@order_id IS NULL OR t.order_id = @order_id)
) ptl ON ptl.order_id = o.order_id

WHERE (@order_id IS NULL OR o.order_id = @order_id)
  AND (@receipt_id IS NULL OR s.receipt_id = @receipt_id)

ORDER BY s.receipt_id;

EOSQL;
        return self::$selectSql;
    }

    /**
     * Run the transactions report query for the configured receipt_id (and optional order_id).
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

        $conn->statement("SET SESSION group_concat_max_len = 262144");

        $conn->statement("SET @order_id := ?", [$this->orderId]);
        $conn->statement("SET @receipt_id := ?", [$this->receiptId]);

        $conn->statement(<<<'SQL'
SET @order_id := COALESCE(
  @order_id,
  (SELECT r0.order_id
   FROM order_receipt_payloads r0
   WHERE (@receipt_id IS NOT NULL AND r0.id = @receipt_id)
   LIMIT 1)
)
SQL);

        $results = $conn->select($this->getSelectSql());

        return $results;
    }
}
-- @order_id is supplied by the caller (session / application bind). No default is set in this file.

SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  ca.domain_id,
  vp.amount AS amount,
  vp.private_label_cost AS private_label_cost,
  vp.metric_tag AS metric_tag,
  vp.metrc_package_label,
  vp.excise_tax AS excise_tax,
    CASE when CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          CRC32(
            MD5(
              CONCAT_WS(
                '-',
                COALESCE(oi.inventory_pack_id, c.customer_id),
                o.order_id
              )
            )
          ),
          p.name,
          MD5(CONCAT_WS('', pld.id, p.name))
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS(
            '-',
            COALESCE(oi.inventory_pack_id, 0),
            o.order_id,
            p.name
          )
        )
      )
    ) AS UNSIGNED
  )* c.customer_id is null then (c.customer_id * o.address_id*o.order_id*p.id) ELSE
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          CRC32(
            MD5(
              CONCAT_WS(
                '-',
                COALESCE(oi.inventory_pack_id, c.customer_id),
                o.order_id
              )
            )
          ),
          p.name,
          MD5(CONCAT_WS('', pld.id, p.name))
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS(
            '-',
            COALESCE(oi.inventory_pack_id, 0),
            o.order_id,
            p.name
          )
        )
      )
    ) AS UNSIGNED
  ) *  c.customer_id END AS unique_id ,
  COALESCE(oi.inventory_pack_id, 0) AS inventory_pack_id,
  oi.barcode,
  IFNULL(po.received_date_time, vp.createdAt) AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  st.sales_tax,
  '15' AS excise_tax_rate,
  '5' AS local_cannabis_tax_rate,
  COALESCE(oi.last_updated, o.last_updated) AS last_updated,
  c.customer_id,
  p.id,
  pld.id AS product_location_id,
  p.name AS product_name,
  NULL AS bundle_id,
  NULL AS bundle_name,
  ca.name AS category_name,
  pd.sub_category AS sub_category,
  p.weight,
  p.cannabis_content_weight,
  wc.unit AS weight_unit,
  CASE
    WHEN p.cannabis_content_type = 1 THEN 'Concentrates'
    WHEN p.cannabis_content_type = 2 THEN 'Non-concentrates'
    ELSE 'None'
  END AS cannabis_content_type,
  if(pld.canabis = 1, 'Cannabis', 'Non Cannabis') AS product_type,
  IFNULL(
    (
      SELECT
        name
      FROM
        master_products_effects
      WHERE
        id = p.products_effects_id
      LIMIT
        1
    ),
    '-'
  ) AS product_effect,
  IFNULL(
    (
      SELECT
        b.name
      FROM
        brands AS b
        INNER JOIN brand_products AS bp ON bp.brand_id = b.id
      WHERE
        bp.product_details_id = pd.id
        AND bp.status = 1
        AND b.status = 1
        AND b.domain_id = ca.domain_id
      LIMIT
        1
    ),
    ''
  ) AS brand_name,
  IFNULL(
    (
      SELECT
        TRIM(GROUP_CONCAT(CONCAT(' ', (fsc.name))))
      FROM
        full_shop_category AS fsc
        INNER JOIN full_shop_product AS fsp ON fsc.id = fsp.full_shop_category_id
      WHERE
        fsp.product_details_id = pd.id
        AND fsp.status = 1
        AND fsc.status = 1
        AND fsc.domain_id = ca.domain_id
    ),
    ''
  ) AS secondary_categories,
  IFNULL(
    (
      SELECT
        pst.name
      FROM
        product_strain_type AS pst
      WHERE
        pst.id = p.product_strain_type_id
    ),
    ''
  ) AS strain_type,
  IFNULL(
    (
      SELECT
        pdv.name
      FROM
        product_strain_type AS pdv
      WHERE
        pdv.id = p.product_device_id
    ),
    ''
  ) AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  ROUND(odp.quantity, 2) AS quantity,
  ROUND(odp.price, 2) AS price,
  ROUND(odp.actual_product_price, 2) AS unit_price,
  ROUND((odp.price * odp.quantity), 2) AS total_price,
  CASE
    WHEN o.invoice_version = 2 THEN CASE
      WHEN (odp.category_sale_price_id IS NOT NULL) THEN IFNULL(
        (
          ROUND(
            (
              SELECT
                SUM((op.price - special_selling_price))
              FROM
                oc_order_product op
                INNER JOIN category_sale_price csp ON op.category_sale_price_id = csp.id
              WHERE
                op.order_id = o.order_id
                AND op.category_sale_price_id IS NOT NULL
                AND op.status = 1
            ),
            2
          )
        ),
        0
      )
      ELSE (
        ROUND(odp.actual_product_price, 2) - ROUND(odp.price, 2)
      )
    END
    ELSE CASE
      WHEN (odp.category_sale_price_id IS NOT NULL) THEN (
        ROUND(odp.total, 2) - ROUND(odp.total_after_discounts, 2)
      )
      ELSE (
        ROUND(odp.actual_product_price, 2) - ROUND(odp.price, 2)
      )
    END
  END AS discount_amount,
  IF(
    odp.pre_deal = 1,
    'Pre Purchase Deal',
    IF(
      deal = 1,
      IF(
        odp.deal_description IS NULL
        OR odp.deal_description = '',
        'STIIIZY Funded Deal',
        odp.deal_description
      ),
      ''
    )
  ) AS deal_type,
  odp.terms,
  volume_discount,
  category_volume_discount,
  category_sale_price_id,
  NULL AS order_bundle_id,
  CASE
    WHEN o.invoice_version = 2 THEN ROUND(
      IF(
        o.discount_amount != 0
        AND odp.is_free <> 1
        AND o.discount_percentage = 0,
        (odp.max_dollar_discount_amount / odp.quantity),
        IF(
          o.discount_amount != 0
          AND odp.is_free <> 1
          AND o.discount_percentage != 0,
          (odp.max_percentage_discount_amount / odp.quantity),
          0
        )
      ),
      2
    )
    ELSE ROUND(
      IF(
        o.discount_amount != 0,
        (
          (
            SELECT
              (
                oc_order_product.total - oc_order_product.total_after_discounts
              )
            FROM
              oc_order_product
            WHERE
              oc_order_product.product_location_details_id = pld.id
              AND o.order_id = oc_order_product.order_id
              AND oc_order_product.status = 1
              AND oc_order_product.is_free <> 1
          ) / odp.quantity
        ),
        0
      ),
      2
    )
  END AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  CASE
    WHEN o.invoice_version = 2 THEN ROUND(
      IF(
        o.referral_discount_amt != 0
        AND odp.is_free <> 1
        AND if(
          (
            SELECT
              count(id)
            FROM
              oc_order_product_discount_details
            WHERE
              order_id = o.order_id
              AND applied_discount_type = 8
              AND status = 1
              AND applied_discount_amount > 0
            LIMIT
              1
          ),
          2,
          1
        ) <> 2,
        (odp.max_dollar_discount_amount / odp.quantity),
        IF(
          o.referral_discount_amt != 0
          AND odp.is_free <> 1
          AND if(
            (
              SELECT
                count(id)
              FROM
                oc_order_product_discount_details
              WHERE
                order_id = o.order_id
                AND applied_discount_type = 8
                AND status = 1
                AND applied_discount_amount > 0
              LIMIT
                1
            ),
            2,
            1
          ) = 2,
          (odp.max_percentage_discount_amount / odp.quantity),
          0
        )
      ),
      2
    )
    ELSE ROUND(
      IF(
        o.referral_discount_amt != 0,
        (
          (
            SELECT
              (
                oc_order_product.total - oc_order_product.total_after_discounts
              )
            FROM
              oc_order_product
            WHERE
              oc_order_product.product_location_details_id = pld.id
              AND o.order_id = oc_order_product.order_id
              AND oc_order_product.status = 1
              AND oc_order_product.is_free <> 1
          ) / odp.quantity
        ),
        0
      ),
      2
    )
  END AS referral_discount_amount,
  CASE
    WHEN o.invoice_version = 2 THEN ROUND(
      IF(
        o.next_order_discount_amt != 0
        AND odp.is_free <> 1
        AND o.next_order_discount_percentage = 0,
        (odp.max_dollar_discount_amount / odp.quantity),
        IF(
          o.next_order_discount_amt != 0
          AND odp.is_free <> 1
          AND o.next_order_discount_percentage != 0,
          (odp.max_percentage_discount_amount / odp.quantity),
          0
        )
      ),
      2
    )
    ELSE ROUND(
      IF(
        o.next_order_discount_amt != 0,
        (
          (
            SELECT
              (
                oc_order_product.total - oc_order_product.total_after_discounts
              )
            FROM
              oc_order_product
            WHERE
              oc_order_product.product_location_details_id = pld.id
              AND o.order_id = oc_order_product.order_id
              AND oc_order_product.status = 1
              AND oc_order_product.is_free <> 1
          ) / odp.quantity
        ),
        0
      ),
      2
    )
  END AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  CASE
    WHEN o.invoice_version = 2 THEN ROUND(
      IF(
        o.coupon_discount_amt != 0
        AND odp.is_free <> 1
        AND cou.type <> 2,
        (odp.max_dollar_discount_amount / odp.quantity),
        IF(
          o.coupon_discount_amt != 0
          AND odp.is_free <> 1
          AND cou.type = 2,
          (odp.max_percentage_discount_amount / odp.quantity),
          0
        )
      ),
      2
    )
    ELSE ROUND(
      IF(
        o.coupon_discount_amt != 0,
        (
          (
            SELECT
              (
                oc_order_product.total - oc_order_product.total_after_discounts
              )
            FROM
              oc_order_product
            WHERE
              oc_order_product.product_location_details_id = pld.id
              AND o.order_id = oc_order_product.order_id
              AND oc_order_product.status = 1
              AND oc_order_product.is_free <> 1
          ) / odp.quantity
        ),
        0
      ),
      2
    )
  END AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS state_canabis_tax,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS state_canabis_tax_discount,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS local_canabis_tax,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS local_canabis_tax_discount,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS local_sales_tax,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS local_sales_tax_discount,
  ROUND(
    IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ) + IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ) + IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ),
    2
  ) AS total_tax_due,
  ROUND(
    IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ) + IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ) + IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ),
    2
  ) AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  odp.pre_deal,
  odp.deal,
  domains.name AS buyer_domain_name,
  (
    CASE
      WHEN odp.master_price != 0 THEN (
        SELECT
          domains.name
        FROM
          products_purchased_by_dtc_clients AS ppbdc
          INNER JOIN domains AS d ON ppbdc.seller_domain_id = d.id
        WHERE
          ppbdc.product_id = odp.product_id
          AND ppbdc.buyer_domain_id = o.domain_id
        LIMIT
          1
      )
      ELSE '-'
    END
  ) AS seller_domain_name,
  (
    CASE
      WHEN ppbdtc.id IS NULL THEN '0'
      ELSE '1'
    END
  ) AS purchased_by_dtc,
  (
    CASE
      WHEN ppbdtc.id IS NULL THEN NULL
      ELSE ppbdtc.list_price
    END
  ) AS wholesale_cost,
  oi.vendor_purchase_id AS vendor_purchase_id,
  ROUND(
    IF(
      o.schedule_order_discount != 0
      AND odp.is_free <> 1,
      (
        (
          SELECT
            applied_discount_amount
          FROM
            oc_order_product_discount_details
          WHERE
            applied_discount_type = 13
            AND status = 1
            AND order_id = o.order_id
            AND order_product_id = odp.order_product_id
        ) / odp.quantity
      ),
      0
    ),
    2
  ) AS schedule_order_discount,
  ROUND((odp.wallet_discount / odp.quantity), 2) AS wallet_discount,
  ROUND((odp.giftcard_wallet_discount / odp.quantity), 2) AS giftcard_wallet_discount,
  o.invoice_version,
  odp.max_percentage_discount_amount,
  odp.max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN oc_order_product AS odp ON odp.order_id = o.order_id
  AND odp.status = 1
  AND o.order_status_id = 4
  AND odp.order_bundle_id IS NULL
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN product_location_details AS pld ON pld.id = odp.product_location_details_id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN product_details AS pd ON pld.product_details_id = pd.id
  INNER JOIN categories AS ca ON pd.cat_id = ca.id
  INNER JOIN products AS p ON pd.product_id = p.id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  INNER JOIN oc_weight_class_description AS wc ON wc.weight_class_id = p.weight_class_id
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
  LEFT JOIN (
    SELECT
      oi.order_id,
      oi.inventory_pack_id,
      oi.vendor_purchase_id,
      ip.product_id,
      oi.order_product_id,
      mp.barcode,
      ip.last_updated
    FROM
      order_inventory oi
      LEFT JOIN inventory_packs_details ip ON ip.id = oi.inventory_pack_id
      AND oi.status = 1
      AND oi.order_bundle_id IS NULL
      LEFT JOIN master_pack_labels mp ON ip.master_pack_labels_id = mp.id
    WHERE
      oi.order_id IN (
        SELECT
          o.order_id
        FROM
          oc_order AS o
        WHERE
          o.order_id = @order_id
          AND o.delivered_datetime >= '2025-11-07 08:01:01'
          AND o.order_status_id = 4
          AND (
            o.domain_id = 2
            OR o.domain_id IN (
              SELECT id
              FROM domains
              WHERE parent_domain_id = 2
            )
          )
      )
    UNION
    SELECT
      oi.order_id,
      oi.inventory_pack_id,
      oi.vendor_purchase_id,
      ip.product_id,
      oi.order_product_id,
      mp.barcode,
      ip.last_updated
    FROM
      schedule_order_inventory oi
      LEFT JOIN inventory_packs_details ip ON ip.id = oi.inventory_pack_id
      AND oi.status = 1
      AND oi.order_bundle_id IS NULL
      LEFT JOIN master_pack_labels mp ON ip.master_pack_labels_id = mp.id
    WHERE
      oi.order_id IN (
        SELECT
          o.order_id
        FROM
          oc_order AS o
        WHERE
          o.order_id = @order_id
          AND o.delivered_datetime >= '2025-11-07 08:01:01'
          AND o.order_status_id = 4
          AND (
            o.domain_id = 2
            OR o.domain_id IN (
              SELECT id
              FROM domains
              WHERE parent_domain_id = 2
            )
          )
      )
  ) AS oi ON oi.order_id = o.order_id
  AND oi.product_id IS NOT NULL
  AND oi.order_product_id = odp.order_product_id
  LEFT JOIN vendor_purchase vp ON vp.id = oi.vendor_purchase_id
  AND p.id = vp.product_id
  LEFT JOIN vendor_batch_details vbd ON vp.vendor_batch_detail_id = vbd.id
  LEFT JOIN purchase_order po ON vbd.purchase_order_id = po.id
  LEFT JOIN products_purchased_by_dtc_clients ppbdtc ON odp.product_id = ppbdtc.product_id
  AND ppbdtc.buyer_domain_id = ca.domain_id
  AND ppbdtc.buyer_location_id = o.location_id
  AND ppbdtc.status = 1
  AND (
    ppbdtc.end_date IS NULL
    OR (
      o.date_added >= ppbdtc.start_date
      AND o.date_added <= ppbdtc.end_date
    )
  )
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  ca.domain_id,
  vp.amount AS amount,
  vp.private_label_cost AS private_label_cost,
  vp.metric_tag AS metric_tag,
  vp.metrc_package_label,
  vp.excise_tax AS excise_tax,
  CASE when CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          CRC32(
            MD5(
              CONCAT_WS(
                '-',
                COALESCE(oi.inventory_pack_id, c.customer_id),
                o.order_id
              )
            )
          ),
          p.name,
          MD5(CONCAT_WS('', pld.id, p.name))
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS(
            '-',
            COALESCE(oi.inventory_pack_id, 0),
            o.order_id,
            p.name
          )
        )
      )
    ) AS UNSIGNED
  )* c.customer_id is null then (c.customer_id * o.address_id*o.order_id*p.id) ELSE
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          CRC32(
            MD5(
              CONCAT_WS(
                '-',
                COALESCE(oi.inventory_pack_id, c.customer_id),
                o.order_id
              )
            )
          ),
          p.name,
          MD5(CONCAT_WS('', pld.id, p.name))
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS(
            '-',
            COALESCE(oi.inventory_pack_id, 0),
            o.order_id,
            p.name
          )
        )
      )
    ) AS UNSIGNED
  ) *  c.customer_id END AS unique_id,
  oi.inventory_pack_id AS inventory_pack_id,
  oi.barcode,
  ifnull(po.received_date_time, vp.createdAt) AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  st.sales_tax,
  '15' AS excise_tax_rate,
  '5' AS local_cannabis_tax_rate,
  COALESCE(oi.last_updated, o.last_updated) AS last_updated,
  c.customer_id,
  p.id,
  pld.id AS product_location_id,
  p.name AS product_name,
  bun.id AS bundle_id,
  bun.name AS bundle_name,
  ca.name AS category_name,
  pd.sub_category AS sub_category,
  p.weight,
  p.cannabis_content_weight,
  wc.unit AS weight_unit,
  CASE
    WHEN p.cannabis_content_type = 1 THEN 'Concentrates'
    WHEN p.cannabis_content_type = 2 THEN 'Non-concentrates'
    ELSE 'None'
  END AS cannabis_content_type,
  if(pld.canabis = 1, 'Cannabis', 'Non Cannabis') AS product_type,
  ifnull(
    (
      SELECT
        name
      FROM
        master_products_effects
      WHERE
        id = p.products_effects_id
      LIMIT
        1
    ),
    '-'
  ) AS product_effect,
  ifnull(
    (
      SELECT
        b.name
      FROM
        brands AS b
        INNER JOIN brand_products AS bp ON bp.brand_id = b.id
      WHERE
        bp.product_details_id = pd.id
        AND bp.status = 1
        AND b.status = 1
        AND b.domain_id = ca.domain_id
      LIMIT
        1
    ),
    ''
  ) AS brand_name,
  ifnull(
    (
      SELECT
        TRIM(GROUP_CONCAT(CONCAT(' ', (fsc.name))))
      FROM
        full_shop_category AS fsc
        INNER JOIN full_shop_product AS fsp ON fsc.id = fsp.full_shop_category_id
      WHERE
        fsp.product_details_id = pd.id
        AND fsp.status = 1
        AND fsc.status = 1
        AND fsc.domain_id = ca.domain_id
    ),
    ''
  ) AS secondary_categories,
  ifnull(
    (
      SELECT
        pst.name
      FROM
        product_strain_type AS pst
      WHERE
        pst.id = p.product_strain_type_id
    ),
    ''
  ) AS strain_type,
  ifnull(
    (
      SELECT
        pdv.name
      FROM
        product_strain_type AS pdv
      WHERE
        pdv.id = p.product_device_id
    ),
    ''
  ) AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  (odp.quantity * order_bundle_products.no_of_units) AS quantity,
  ROUND(odp.price, 2) AS price,
  ROUND(order_bundle_products.product_price, 2) AS unit_price,
  ROUND((order_bundle_products.total_selling_price), 2) AS total_price,
  ROUND(
    (
      order_bundle_products.product_total_price - order_bundle_products.total_selling_price
    ) / order_bundle_products.no_of_units,
    2
  ) AS discount_amount,
  'Bundle Discount' AS deal_type,
  NULL AS terms,
  volume_discount,
  category_volume_discount,
  category_sale_price_id,
  odp.order_bundle_id,
  CASE
    WHEN o.invoice_version = 2 THEN ROUND(
      IF(
        o.discount_amount != 0
        AND odp.is_free <> 1
        AND o.discount_percentage = 0,
        (odp.max_dollar_discount_amount / odp.quantity),
        IF(
          o.discount_amount != 0
          AND odp.is_free <> 1
          AND o.discount_percentage != 0,
          (
            (
              SELECT
                applied_discount_amount
              FROM
                oc_order_bundle_product_discount_details
              WHERE
                applied_discount_type = 7
                AND status = 1
                AND order_id = o.order_id
                AND order_product_id = odp.order_product_id
                AND order_bundle_products_id = order_bundle_products.id
            ) / (odp.quantity * order_bundle_products.no_of_units)
          ),
          0
        )
      ),
      2
    )
    ELSE ROUND(
      IF(
        o.discount_amount != 0,
        (
          (
            SELECT
              (
                oc_order_product.total - oc_order_product.total_after_discounts
              )
            FROM
              oc_order_product
            WHERE
              oc_order_product.order_bundle_id = order_bundle.id
              AND o.order_id = oc_order_product.order_id
              AND oc_order_product.status = 1
              AND oc_order_product.is_free <> 1
          ) / odp.quantity
        ),
        0
      ),
      2
    )
  END AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  CASE
    WHEN o.invoice_version = 2 THEN ROUND(
      IF(
        o.referral_discount_amt != 0
        AND odp.is_free <> 1
        AND if(
          (
            SELECT
              count(id)
            FROM
              oc_order_product_discount_details
            WHERE
              order_id = o.order_id
              AND applied_discount_type = 8
              AND status = 1
              AND applied_discount_amount > 0
            LIMIT
              1
          ),
          2,
          1
        ) <> 2,
        (
          (
            SELECT
              applied_discount_amount
            FROM
              oc_order_bundle_product_discount_details
            WHERE
              applied_discount_type = 11
              AND status = 1
              AND order_id = o.order_id
              AND order_product_id = odp.order_product_id
              AND order_bundle_products_id = order_bundle_products.id
          ) / (odp.quantity * order_bundle_products.no_of_units)
        ),
        IF(
          o.referral_discount_amt != 0
          AND odp.is_free <> 1
          AND if(
            (
              SELECT
                count(id)
              FROM
                oc_order_product_discount_details
              WHERE
                order_id = o.order_id
                AND applied_discount_type = 8
                AND status = 1
                AND applied_discount_amount > 0
              LIMIT
                1
            ),
            2,
            1
          ) = 2,
          (
            (
              SELECT
                applied_discount_amount
              FROM
                oc_order_bundle_product_discount_details
              WHERE
                applied_discount_type = 8
                AND status = 1
                AND order_id = o.order_id
                AND order_product_id = odp.order_product_id
                AND order_bundle_products_id = order_bundle_products.id
            ) / (odp.quantity * order_bundle_products.no_of_units)
          ),
          0
        )
      ),
      2
    )
    ELSE ROUND(
      IF(
        o.referral_discount_amt != 0,
        (
          (
            SELECT
              (
                oc_order_product.total - oc_order_product.total_after_discounts
              )
            FROM
              oc_order_product
            WHERE
              oc_order_product.order_bundle_id = order_bundle.id
              AND o.order_id = oc_order_product.order_id
              AND oc_order_product.status = 1
              AND oc_order_product.is_free <> 1
          ) / odp.quantity
        ),
        0
      ),
      2
    )
  END AS referral_discount_amount,
  CASE
    WHEN o.invoice_version = 2 THEN ROUND(
      IF(
        o.next_order_discount_amt != 0
        AND odp.is_free <> 1
        AND o.next_order_discount_percentage = 0,
        (odp.max_dollar_discount_amount / odp.quantity),
        IF(
          o.next_order_discount_amt != 0
          AND odp.is_free <> 1
          AND o.next_order_discount_percentage != 0,
          (
            (
              SELECT
                applied_discount_amount
              FROM
                oc_order_bundle_product_discount_details
              WHERE
                applied_discount_type = 10
                AND status = 1
                AND order_id = o.order_id
                AND order_product_id = odp.order_product_id
                AND order_bundle_products_id = order_bundle_products.id
            ) / (odp.quantity * order_bundle_products.no_of_units)
          ),
          0
        )
      ),
      2
    )
    ELSE ROUND(
      IF(
        o.next_order_discount_amt != 0,
        (
          (
            SELECT
              (
                oc_order_product.total - oc_order_product.total_after_discounts
              )
            FROM
              oc_order_product
            WHERE
              oc_order_product.order_bundle_id = order_bundle.id
              AND o.order_id = oc_order_product.order_id
              AND oc_order_product.status = 1
              AND oc_order_product.is_free <> 1
          ) / odp.quantity
        ),
        0
      ),
      2
    )
  END AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  CASE
    WHEN o.invoice_version = 2 THEN ROUND(
      IF(
        o.coupon_discount_amt != 0
        AND odp.is_free <> 1
        AND cou.type <> 2,
        (
          (
            SELECT
              applied_discount_amount
            FROM
              oc_order_bundle_product_discount_details
            WHERE
              applied_discount_type = 12
              AND status = 1
              AND order_id = o.order_id
              AND order_product_id = odp.order_product_id
              AND order_bundle_products_id = order_bundle_products.id
          ) / (odp.quantity * order_bundle_products.no_of_units)
        ),
        IF(
          o.coupon_discount_amt != 0
          AND odp.is_free <> 1
          AND cou.type = 2,
          (
            (
              SELECT
                applied_discount_amount
              FROM
                oc_order_bundle_product_discount_details
              WHERE
                applied_discount_type = 9
                AND status = 1
                AND order_id = o.order_id
                AND order_product_id = odp.order_product_id
                AND order_bundle_products_id = order_bundle_products.id
            ) / (odp.quantity * order_bundle_products.no_of_units)
          ),
          0
        )
      ),
      2
    )
    ELSE ROUND(
      IF(
        o.coupon_discount_amt != 0,
        (
          (
            SELECT
              (
                oc_order_product.total - oc_order_product.total_after_discounts
              )
            FROM
              oc_order_product
            WHERE
              oc_order_product.order_bundle_id = order_bundle.id
              AND o.order_id = oc_order_product.order_id
              AND oc_order_product.status = 1
              AND oc_order_product.is_free <> 1
          ) / odp.quantity
        ),
        0
      ),
      2
    )
  END AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS state_canabis_tax,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS state_canabis_tax_discount,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS local_canabis_tax,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS local_canabis_tax_discount,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  st.tax_amount
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS local_sales_tax,
  IFNULL(
    ROUND(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  (st.tax_amount - st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      2
    ),
    0
  ) AS local_sales_tax_discount,
  ROUND(
    IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ) + IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ) + IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ),
    2
  ) AS total_tax_due,
  ROUND(
    IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 1
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ) + IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 2
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ) + IFNULL(
      (
        SELECT
          IFNULL(
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN taxes t ON t.id = st.master_tax_id
                  INNER JOIN tax_description AS td ON t.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            ),
            (
              (
                SELECT
                  SUM(st.applied_tax_amount)
                FROM
                  sales_taxes AS st
                  INNER JOIN product_taxes AS pt ON st.product_tax_id = pt.id
                  INNER JOIN tax_description AS td ON pt.tax_description_id = td.id
                WHERE
                  st.order_product_id = odp.order_product_id
                  AND td.type = 3
                  AND st.order_bundle_products_id = order_bundle_products.id
                ORDER BY
                  st.id DESC
                LIMIT
                  1
              )
            )
          ) AS t
      ),
      0
    ),
    2
  ) AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  odp.pre_deal,
  odp.deal,
  domains.name AS buyer_domain_name,
  (
    CASE
      WHEN order_bundle_products.master_price != 0 THEN (
        SELECT
          domains.name
        FROM
          products_purchased_by_dtc_clients AS ppbdc
          INNER JOIN domains AS d ON ppbdc.seller_domain_id = d.id
        WHERE
          ppbdc.product_id = pd.id
          AND ppbdc.buyer_domain_id = o.domain_id
        LIMIT
          1
      )
      ELSE '-'
    END
  ) AS seller_domain_name,
  (
    CASE
      WHEN ppbdtc.id IS NULL THEN '0'
      ELSE '1'
    END
  ) AS purchased_by_dtc,
  (
    CASE
      WHEN ppbdtc.id IS NULL THEN NULL
      ELSE ppbdtc.list_price
    END
  ) AS wholesale_cost,
  oi.vendor_purchase_id AS vendor_purchase_id,
  ROUND(
    IF(
      o.schedule_order_discount != 0
      AND odp.is_free <> 1,
      (
        (
          SELECT
            applied_discount_amount
          FROM
            oc_order_bundle_product_discount_details
          WHERE
            applied_discount_type = 13
            AND status = 1
            AND order_id = o.order_id
            AND order_product_id = odp.order_product_id
            AND order_bundle_products_id = order_bundle_products.id
        ) / (odp.quantity * order_bundle_products.no_of_units)
      ),
      0
    ),
    2
  ) AS schedule_order_discount,
  ROUND(
    IF(
      odp.wallet_discount != 0,
      (
        (
          SELECT
            applied_discount_amount
          FROM
            oc_order_bundle_product_discount_details
          WHERE
            applied_discount_type = 14
            AND status = 1
            AND order_id = o.order_id
            AND order_product_id = odp.order_product_id
            AND order_bundle_products_id = order_bundle_products.id
        ) / (odp.quantity * order_bundle_products.no_of_units)
      ),
      0
    ),
    2
  ) AS wallet_discount,
  ROUND(
    IF(
      odp.giftcard_wallet_discount != 0,
      (
        (
          SELECT
            applied_discount_amount
          FROM
            oc_order_bundle_product_discount_details
          WHERE
            applied_discount_type = 15
            AND status = 1
            AND order_id = o.order_id
            AND order_product_id = odp.order_product_id
            AND order_bundle_products_id = order_bundle_products.id
        ) / (odp.quantity * order_bundle_products.no_of_units)
      ),
      0
    ),
    2
  ) AS giftcard_wallet_discount,
  o.invoice_version,
  odp.max_percentage_discount_amount,
  odp.max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN oc_order_product AS odp ON odp.order_id = o.order_id
  AND odp.status = 1
  AND o.order_status_id = 4
  AND odp.order_bundle_id IS NOT NULL
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN order_bundle ON order_bundle.id = odp.order_bundle_id
  INNER JOIN bundle AS bun ON bun.id = order_bundle.bundle_id
  INNER JOIN order_bundle_products ON order_bundle_products.order_bundle_id = order_bundle.id
  INNER JOIN product_location_details AS pld ON pld.id = order_bundle_products.product_location_details_id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN product_details AS pd ON pld.product_details_id = pd.id
  INNER JOIN categories AS ca ON pd.cat_id = ca.id
  INNER JOIN products AS p ON pd.product_id = p.id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  INNER JOIN oc_weight_class_description AS wc ON wc.weight_class_id = p.weight_class_id
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
  LEFT JOIN (
    SELECT
      oi.order_id,
      oi.inventory_pack_id,
      oi.vendor_purchase_id,
      ip.product_id,
      oi.order_product_id,
      mp.barcode,
      ip.last_updated
    FROM
      order_inventory oi
      LEFT JOIN inventory_packs_details ip ON ip.id = oi.inventory_pack_id
      AND oi.status = 1
      LEFT JOIN master_pack_labels mp ON ip.master_pack_labels_id = mp.id
    WHERE
      oi.order_bundle_id IS NOT NULL
      AND oi.order_id IN (
        SELECT
          o.order_id
        FROM
          oc_order AS o
        WHERE
          o.order_id = @order_id
          AND o.delivered_datetime >= '2025-11-07 08:01:01'
          AND o.order_status_id = 4
          AND (
            o.domain_id = 2
            OR o.domain_id IN (
              SELECT id
              FROM domains
              WHERE parent_domain_id = 2
            )
          )
      )
    UNION
    SELECT
      oi.order_id,
      oi.inventory_pack_id,
      oi.vendor_purchase_id,
      ip.product_id,
      oi.order_product_id,
      mp.barcode,
      ip.last_updated
    FROM
      schedule_order_inventory oi
      LEFT JOIN inventory_packs_details ip ON ip.id = oi.inventory_pack_id
      AND oi.status = 1
      LEFT JOIN master_pack_labels mp ON ip.master_pack_labels_id = mp.id
    WHERE
      oi.order_bundle_id IS NOT NULL
      AND oi.order_id IN (
        SELECT
          o.order_id
        FROM
          oc_order AS o
        WHERE
          o.order_id = @order_id
          AND o.delivered_datetime >= '2025-11-07 08:01:01'
          AND o.order_status_id = 4
          AND (
            o.domain_id = 2
            OR o.domain_id IN (
              SELECT id
              FROM domains
              WHERE parent_domain_id = 2
            )
          )
      )
  ) AS oi ON oi.order_id = o.order_id
  AND oi.product_id = pd.product_id
  AND oi.product_id IS NOT NULL
  AND oi.order_product_id = odp.order_product_id
  LEFT JOIN vendor_purchase vp ON vp.id = oi.vendor_purchase_id
  AND oi.product_id = vp.product_id
  LEFT JOIN vendor_batch_details vbd ON vp.vendor_batch_detail_id = vbd.id
  LEFT JOIN purchase_order po ON vbd.purchase_order_id = po.id
  LEFT JOIN products_purchased_by_dtc_clients ppbdtc ON p.id = ppbdtc.product_id
  AND ppbdtc.buyer_domain_id = ca.domain_id
  AND ppbdtc.buyer_location_id = o.location_id
  AND ppbdtc.status = 1
  AND (
    ppbdtc.end_date IS NULL
    OR (
      o.date_added >= ppbdtc.start_date
      AND o.date_added <= ppbdtc.end_date
    )
  )
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          '',
          '0',
          o.order_id,
          'Admin Credit',
          MD5(CONCAT_WS('Admin', '123', o.last_updated))
        )
      ),
      CRC32(MD5(CONCAT_WS('Admin331', '331', o.last_updated)))
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Admin Credit' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  (
    (
      IFNULL(
        (
          SELECT
            ROUND(oc_customer_transaction.amount, 2)
          FROM
            oc_customer_transaction
          WHERE
            order_id = o.order_id
            AND payment_type = 9
        ),
        0
      ) + IFNULL(
        (
          SELECT
            ROUND(customer_wallet_logs.amount, 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND TYPE = 20
          ORDER BY
            customer_wallet_logs.id DESC
          LIMIT
            1
        ),
        0
      )
    ) + IFNULL(
      (
        SELECT
          ROUND(customer_wallet_logs.amount, 2)
        FROM
          customer_wallet_logs
        WHERE
          order_id = o.order_id
          AND TYPE = 6
        ORDER BY
          customer_wallet_logs.id DESC
        LIMIT
          1
      ),
      0
    )
  ) * -1 AS price,
  (
    (
      IFNULL(
        (
          SELECT
            ROUND(oc_customer_transaction.amount, 2)
          FROM
            oc_customer_transaction
          WHERE
            order_id = o.order_id
            AND payment_type = 9
        ),
        0
      ) + IFNULL(
        (
          SELECT
            ROUND(customer_wallet_logs.amount, 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND TYPE = 20
          ORDER BY
            customer_wallet_logs.id DESC
          LIMIT
            1
        ),
        0
      )
    ) + IFNULL(
      (
        SELECT
          ROUND(customer_wallet_logs.amount, 2)
        FROM
          customer_wallet_logs
        WHERE
          order_id = o.order_id
          AND TYPE = 6
        ORDER BY
          customer_wallet_logs.id DESC
        LIMIT
          1
      ),
      0
    )
  ) * -1 AS unit_price,
  (
    (
      IFNULL(
        (
          SELECT
            ROUND(oc_customer_transaction.amount, 2)
          FROM
            oc_customer_transaction
          WHERE
            order_id = o.order_id
            AND payment_type = 9
        ),
        0
      ) + IFNULL(
        (
          SELECT
            ROUND(customer_wallet_logs.amount, 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND TYPE = 20
          ORDER BY
            customer_wallet_logs.id DESC
          LIMIT
            1
        ),
        0
      )
    ) + IFNULL(
      (
        SELECT
          ROUND(customer_wallet_logs.amount, 2)
        FROM
          customer_wallet_logs
        WHERE
          order_id = o.order_id
          AND TYPE = 6
        ORDER BY
          customer_wallet_logs.id DESC
        LIMIT
          1
      ),
      0
    )
  ) * -1 AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  0 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          'UCAN',
          '0',
          o.order_id,
          'Coupon Discount',
          MD5(CONCAT_WS('Admin', '1', o.last_updated))
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS('Coupon Discount', '1jku', o.last_updated)
        )
      )
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Coupon Discount' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  CASE
    WHEN (
      cou.type IN (1, 2, 3)
      AND cou.is_cashback = 0
    ) THEN o.coupon_discount_amt
    ELSE 0
  END * -1 AS price,
  CASE
    WHEN (
      cou.type IN (1, 2, 3)
      AND cou.is_cashback = 0
    ) THEN o.coupon_discount_amt
    ELSE 0
  END * -1 AS unit_price,
  CASE
    WHEN (
      cou.type IN (1, 2, 3)
      AND cou.is_cashback = 0
    ) THEN o.coupon_discount_amt
    ELSE 0
  END * -1 AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  0 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          '!1u',
          '0',
          o.order_id,
          'Referral Discount Amount',
          MD5(
            CONCAT_WS('Referral Discount Amount', '1', o.last_updated)
          )
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS('Coupon Discount', '1FRE', o.last_updated)
        )
      )
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Referral Discount Amount' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  o.referral_discount_amt * -1 AS price,
  o.referral_discount_amt * -1 AS unit_price,
  o.referral_discount_amt * -1 AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  1 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          'Card Charges',
          '0',
          o.order_id,
          'Card Charges',
          MD5(
            CONCAT_WS('Referral Discount Amountwe', '1', o.last_updated)
          )
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS('Coupon Discountwe', '1PO|', o.last_updated)
        )
      )
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Card Charges' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  o.card_charges AS price,
  o.card_charges AS unit_price,
  o.card_charges AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  1 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.card_charges > 0
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          'Card Charges',
          '0',
          o.order_id,
          'Tips Amount',
          MD5(CONCAT_WS('Tips 22 Amount', '1', o.last_updated))
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS('Coupon Discount', '1PP,IK', o.last_updated)
        )
      )
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Tips Amount' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  o.tips_amount AS price,
  o.tips_amount AS unit_price,
  o.tips_amount AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  1 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.tips_amount > 0
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          '-SD',
          '0',
          o.order_id,
          'Delivery Charges',
          MD5(
            CONCAT_WS('Delivery Charges4', '1', o.last_updated)
          )
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS('Coupon Discount', '|IK1PP', o.last_updated)
        )
      )
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Delivery Charges' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  o.delivery_charges AS price,
  o.delivery_charges AS unit_price,
  o.delivery_charges AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  1 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.delivery_charges > 0
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          'JK',
          '0',
          o.order_id,
          'Fuel Charges',
          MD5(
            CONCAT_WS('Delivery Charges', '1', o.last_updated)
          )
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS('Coupon Discount WO', '0|S', o.last_updated)
        )
      )
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Fuel Charges' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  o.fuel_charges AS price,
  o.fuel_charges AS unit_price,
  o.fuel_charges AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  1 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.fuel_charges != 0
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          'JKOP',
          '0',
          o.order_id,
          'Fuel Charges',
          MD5(
            CONCAT_WS('Schedule Order Discount', '1', o.last_updated)
          )
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS('Schedule Order Discount', '0|SP', o.last_updated)
        )
      )
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Schedule Order Discount' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  o.schedule_order_discount AS price,
  o.schedule_order_discount AS unit_price,
  o.schedule_order_discount AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  1 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.schedule_order_discount > 0
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          'Priority Delivery Fee',
          '0',
          o.order_id,
          'Fuel Charges',
          MD5(
            CONCAT_WS('Priority Delivery Fee', '1', o.last_updated)
          )
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS(
            'Schedule Order Discount0',
            '0|SQWER',
            o.last_updated
          )
        )
      )
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Priority Delivery Fee' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  (
    IFNULL(
      (
        SELECT
          delivery_fee
        FROM
          priority_delivery_config
        WHERE
          id = o.priority_delivery_config_id
      ),
      0
    )
  ) AS price,
  (
    IFNULL(
      (
        SELECT
          delivery_fee
        FROM
          priority_delivery_config
        WHERE
          id = o.priority_delivery_config_id
      ),
      0
    )
  ) AS unit_price,
  (
    IFNULL(
      (
        SELECT
          delivery_fee
        FROM
          priority_delivery_config
        WHERE
          id = o.priority_delivery_config_id
      ),
      0
    )
  ) AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  1 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )
UNION
SELECT
  STRAIGHT_JOIN o.location_id,
  loc.name AS loc_name,
  o.domain_id,
  0 AS amount,
  0 AS private_label_cost,
  '0' AS metric_tag,
  '0' AS metrc_package_label,
  0 AS excise_tax,
  CAST(
    CONCAT_WS(
      CRC32(
        CONCAT_WS(
          'Priority Delivery Fee',
          '0',
          o.order_id,
          'Wallet and Loyalty Used',
          MD5(
            CONCAT_WS('Priority Delivery Fee', 'LL', o.last_updated)
          )
        )
      ),
      CRC32(
        MD5(
          CONCAT_WS(
            'Wallet and Loyalty 11',
            '0|SQWERJK',
            o.last_updated
          )
        )
      )
    ) AS UNSIGNED
  )*c.customer_id AS unique_id,
  0 AS inventory_pack_id,
  0 AS barcode,
  o.delivered_datetime AS purchase_order_received_date,
  1 AS inventory_pack_qty,
  o.delivered_datetime AS delivered_date,
  CONVERT_TZ(o.delivered_datetime, 'UTC', 'US/Pacific') AS delivered_date_pst,
  o.date_added AS order_date,
  o.order_id,
  o.address_id,
  0 AS sales_tax,
  0 AS excise_tax_rate,
  0 AS local_cannabis_tax_rate,
  o.last_updated,
  c.customer_id,
  0 AS id,
  0 AS product_location_id,
  'Wallet and Loyalty Used' AS product_name,
  '' AS bundle_id,
  '' AS bundle_name,
  '' AS category_name,
  '' AS sub_category,
  0 AS weight,
  0 AS cannabis_content_weight,
  'EA' AS weight_unit,
  '' AS cannabis_content_type,
  '' AS product_type,
  '' AS product_effect,
  '' AS brand_name,
  '' AS secondary_categories,
  '' AS strain_type,
  '' AS device_type,
  (
    SELECT
      TRIM(
        GROUP_CONCAT(CONCAT(' ', (master_payment_types.payment_type)))
      )
    FROM
      master_payment_types
    WHERE
      id IN (
        SELECT
          payment_type
        FROM
          oc_customer_transaction
        WHERE
          order_id = o.order_id
          AND amount > 0
      )
  ) AS payment_method,
  1 AS quantity,
  (
    (
      IFNULL(
        (
          SELECT
            ROUND(SUM(customer_wallet_logs.amount), 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND TYPE = 3
        ),
        0
      ) - IFNULL(
        (
          SELECT
            ROUND(customer_wallet_logs.amount, 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND TYPE = 20
          ORDER BY
            customer_wallet_logs.id DESC
          LIMIT
            1
        ),
        0
      )
    ) + o.discount_amount + (
      IFNULL(
        (
          SELECT
            ROUND(SUM(customer_wallet_logs.amount), 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND is_gift_card_transaction = 1
            AND TYPE = 3
        ),
        0
      )
    )
  ) * -1 AS price,
  (
    (
      IFNULL(
        (
          SELECT
            ROUND(SUM(customer_wallet_logs.amount), 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND TYPE = 3
        ),
        0
      ) - IFNULL(
        (
          SELECT
            ROUND(customer_wallet_logs.amount, 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND TYPE = 20
          ORDER BY
            customer_wallet_logs.id DESC
          LIMIT
            1
        ),
        0
      )
    ) + o.discount_amount + (
      IFNULL(
        (
          SELECT
            ROUND(SUM(customer_wallet_logs.amount), 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND is_gift_card_transaction = 1
            AND TYPE = 3
        ),
        0
      )
    )
  ) * -1 AS unit_price,
  (
    (
      IFNULL(
        (
          SELECT
            ROUND(SUM(customer_wallet_logs.amount), 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND TYPE = 3
        ),
        0
      ) - IFNULL(
        (
          SELECT
            ROUND(customer_wallet_logs.amount, 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND TYPE = 20
          ORDER BY
            customer_wallet_logs.id DESC
          LIMIT
            1
        ),
        0
      )
    ) + o.discount_amount + (
      IFNULL(
        (
          SELECT
            ROUND(SUM(customer_wallet_logs.amount), 2)
          FROM
            customer_wallet_logs
          WHERE
            order_id = o.order_id
            AND is_gift_card_transaction = 1
            AND TYPE = 3
        ),
        0
      )
    )
  ) * -1 AS total_price,
  0 AS discount_amount,
  '' AS deal_type,
  NULL AS terms,
  0 AS volume_discount,
  0 AS category_volume_discount,
  0 AS category_sale_price_id,
  0 AS order_bundle_id,
  0 AS loyalty_discount_amount,
  ROUND(o.discount_percentage, 2) AS loyalty_discount_percentage,
  0 AS referral_discount_amount,
  0 AS next_order_discount_amount,
  ROUND(o.next_order_discount_percentage, 2) AS next_order_discount_percentage,
  cou.code AS coupon_code,
  0 AS coupon_discount_amount,
  ROUND(cou.discount, 2) AS coupon_discount_percentage,
  0 AS state_canabis_tax,
  0 AS state_canabis_tax_discount,
  0 AS local_canabis_tax,
  0 AS local_canabis_tax_discount,
  0 AS local_sales_tax,
  0 AS local_sales_tax_discount,
  0 AS total_tax_due,
  0 AS total_tax_collected,
  ROUND(o.delivery_charges, 2) AS delivery_charges,
  ROUND(o.tips_amount, 2) AS tips,
  ROUND(o.total, 2) AS order_total_after_tax,
  IFNULL(
    (
      SELECT
        SUM(ROUND(oc_customer_transaction.amount, 2))
      FROM
        oc_customer_transaction
      WHERE
        order_id = o.order_id
        AND payment_type IN (5, 9)
    ),
    0
  ) AS wallet_driver_credit,
  ROUND(
    (
      o.total + o.tips_amount - (
        IFNULL(
          (
            SELECT
              SUM(ROUND(oc_customer_transaction.amount, 2))
            FROM
              oc_customer_transaction
            WHERE
              order_id = o.order_id
              AND payment_type IN (5, 9)
          ),
          0
        )
      )
    ),
    2
  ) AS total_payable,
  0 AS pre_deal,
  0 AS deal,
  domains.name AS buyer_domain_name,
  domains.name AS seller_domain_name,
  0 AS purchased_by_dtc,
  0 AS wholesale_cost,
  1 AS vendor_purchase_id,
  0 AS schedule_order_discount,
  0 AS wallet_discount,
  0 AS giftcard_wallet_discount,
  o.invoice_version,
  0 AS max_percentage_discount_amount,
  0 AS max_dollar_discount_amount
FROM
  oc_order AS o
  LEFT JOIN oc_address AS os ON os.address_id = o.address_id
  LEFT JOIN (
    SELECT DISTINCT
      zipcode,
      sales_tax * 100 AS sales_tax
    FROM
      h3_service_zipcodes
  ) AS st ON os.zipcode = st.zipcode
  INNER JOIN domains ON o.domain_id = domains.id
  INNER JOIN locations AS loc ON loc.id = o.location_id
  INNER JOIN oc_customer AS c ON c.customer_id = o.customer_id
  AND country_code = 1
  LEFT JOIN coupon cou ON cou.coupon_id = o.coupon_code_id
WHERE
  o.order_id = @order_id
  AND o.delivered_datetime >= '2025-11-07 08:01:01'
  AND o.order_status_id = 4
  AND (
    o.domain_id = 2
    OR o.domain_id IN (
      SELECT id
      FROM domains
      WHERE parent_domain_id = 2
    )
  )

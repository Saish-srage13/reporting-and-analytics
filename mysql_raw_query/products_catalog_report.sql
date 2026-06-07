SELECT 
  SQL_NO_CACHE p.id AS product_id, 
  pd.id AS product_details_id, 

  d_store.id AS store_id,
  d_store.display_name AS store_name,

  p.external_erp_id AS external_erp_id, 
  p.name AS product_name, 
  brands.name AS brand_name, 
  p.sku AS sku, 
  
  TRIM(
    SUBSTRING_INDEX(
      TRIM(pd.dtc_product_title),
      ' - ',
      -1
    )
  ) AS custom_name_parsed_weight,

  TRIM(
    CASE 
      WHEN pd.dtc_product_title LIKE '% - % - %' OR pd.dtc_product_title LIKE '% - %' THEN
        TRIM(
          SUBSTRING_INDEX(
            SUBSTRING_INDEX(pd.dtc_product_title, ' - ', -2),
            ' - ',
            1
          )
        )
      ELSE NULL
    END
  ) AS custom_name_parsed_strain,

  TRIM(
    CASE 
      WHEN UPPER(TRIM(SUBSTRING_INDEX(pd.dtc_product_title, ' - ', 1))) IN ('PROMO','SDU','ZIPS','WVY')
           AND pd.dtc_product_title REGEXP '^[A-Za-z0-9]+[ ]*- [^-]+ - ' THEN
        TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(pd.dtc_product_title, ' - ', 3), ' - ', -1))
      ELSE
        TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(pd.dtc_product_title, ' - ', 2), ' - ', -1))
    END
  ) AS custom_name_parsed_subcategory,

  TRIM(
    CASE 
      WHEN UPPER(TRIM(SUBSTRING_INDEX(pd.dtc_product_title, ' - ', 1))) IN ('PROMO','SDU','ZIPS','WVY')
           AND pd.dtc_product_title REGEXP '^[A-Za-z0-9]+[ ]*- [^-]+ - ' THEN
        TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(pd.dtc_product_title, ' - ', 2), ' - ', -1))
      ELSE
        TRIM(SUBSTRING_INDEX(pd.dtc_product_title, ' - ', 1))
    END
  ) AS custom_name_parsed_brand,

  CASE 
    WHEN UPPER(TRIM(SUBSTRING_INDEX(pd.dtc_product_title, ' - ', 1))) IN ('PROMO','SDU','ZIPS','WVY')
         AND pd.dtc_product_title REGEXP '^[A-Za-z0-9]+[ ]*- ' THEN
      UPPER(TRIM(SUBSTRING_INDEX(pd.dtc_product_title, ' - ', 1)))
    ELSE NULL 
  END AS custom_name_parsed_promo,

  pd.dtc_product_title AS custom_name, 
  p.weight AS product_weight, 
  wc.unit AS weight_unit,
  p.quantity_per_package AS pack_quantity, 
  p.unit_cost AS unit_cost, 
  pst.name AS strain_type, 

  CASE
    WHEN p.cannabis_content_type IN (1, 4) THEN p.cannabis_content_weight
    ELSE 0
  END AS concentrate_content_weight,

  CASE
    WHEN p.cannabis_content_type = 2 THEN p.cannabis_content_weight
    WHEN p.cannabis_content_type = 4 THEN p.non_concentrate_content_weight
    ELSE 0
  END AS nonconcentrate_content_weight,

  CASE
    WHEN p.cannabis_content_type IN (1, 4) THEN p.cannabis_content_unit
    ELSE NULL
  END AS concentrate_content_unit,

  CASE
    WHEN p.cannabis_content_type IN (2, 4) THEN p.cannabis_content_unit
    ELSE NULL
  END AS non_concentrate_content_unit,

  CASE WHEN p.cannabis = 1 THEN 'Cannabis' ELSE 'Non Cannabis' END AS product_type,

  CASE 
    WHEN p.cannabis_content_type = 1 THEN 'Concentrate' 
    WHEN p.cannabis_content_type = 2 THEN 'Non-Concentrate' 
    WHEN p.cannabis_content_type = 3 THEN 'None' 
    WHEN p.cannabis_content_type = 4 THEN 'Infused' 
    ELSE 'Unknown' 
  END AS cannabis_content_type,

  pdv.name AS product_device, 
  fsc.name AS category,
  mpas.attribute_name AS sub_category, 
  GROUP_CONCAT(DISTINCT c.name) AS web_merch_categories,
  GROUP_CONCAT(DISTINCT mpa.name) AS chemical_content,
  GROUP_CONCAT(DISTINCT CASE WHEN pa.type = 1 THEN 'percentage' WHEN pa.type = 2 THEN 'percentage_range' WHEN pa.type = 3 THEN 'milligrams' END) AS chemical_content_measure, 
  GROUP_CONCAT(DISTINCT pa.value) AS chemical_content_value, 
  pd.max_quantity AS max_purchase_quantity, 
  pd.description AS product_description, 
  GROUP_CONCAT(DISTINCT mpe.name) AS reported_effects, 
  GROUP_CONCAT(DISTINCT mpaaf.name) AS flavours_aromas, 
  pw.category_ids AS weedmaps_category_ids, 
  pw.brand AS weedmaps_brand, 
  pw.brand_product AS weedmaps_brand_product, 
  pw.sub_categories AS weedmaps_subcategories, 
  CASE WHEN COALESCE(pd.is_unlisted, 0) = 1 THEN 'enabled' ELSE 'disabled' END AS `is_private`, 
  pd.hide_on_weedmaps AS hide_on_weedmaps, 
  pd.og_title AS og_title, 
  pd.og_description AS og_description, 
  pd.og_image AS og_image, 
  pd.meta_description AS meta_description, 
  pd.meta_title AS meta_title, 
  COALESCE(dsp.name, 'NULL') AS domain_seo_attribute_names, 
  COALESCE(dsp.value, 'NULL') AS domain_seo_attribute_values,
  GROUP_CONCAT(DISTINCT piv.file_name) AS image_filenames, 
  GROUP_CONCAT(DISTINCT p360.file_name) AS image_360_filenames,
  GROUP_CONCAT(DISTINCT piv_video.file_name) AS video_urls, 
  d_primary.name AS primary_domain_name, 

  pld_agg.product_prices,
  pld_agg.promo_tags,
  pld_agg.product_status,
  pld_agg.asap_menu_status,
  pld_agg.scheduled_menu_status,
  pld_agg.asap_sold_out_visibility,
  pld_agg.scheduled_sold_out_visibility,
  pld_agg.search_sold_out_visibility,
  pld_agg.cart_upsell

FROM products AS p

INNER JOIN product_details pd 
        ON p.id = pd.product_id 

INNER JOIN domains d_store
        ON d_store.id = pd.domain_id
       AND (d_store.id = 2 OR d_store.parent_domain_id = 2)

LEFT JOIN brand_products 
       ON brand_products.product_details_id = pd.id 

LEFT JOIN brands 
       ON brands.id = brand_products.brand_id
      AND brands.domain_id IN (
          SELECT id FROM domains WHERE id = 2 OR parent_domain_id = 2
      )

LEFT JOIN oc_weight_class_description wc 
       ON wc.weight_class_id = p.weight_class_id AND wc.language_id = 1 
LEFT JOIN product_strain_type pst ON pst.id = p.product_strain_type_id 
LEFT JOIN product_devices pdv ON pdv.id = p.product_device_id 
LEFT JOIN full_shop_product fsp ON fsp.product_details_id = pd.id AND fsp.status = 1
LEFT JOIN full_shop_category fsc ON fsc.id = fsp.full_shop_category_id AND fsc.status = 1
LEFT JOIN products_attributes_second pas ON pas.product_id = p.id AND pas.status = 1
LEFT JOIN master_products_attributes_second mpas ON mpas.id = pas.master_products_attributes_second_id AND mpas.status = 1
LEFT JOIN product_categories pc ON pc.product_details_id = pd.id AND pc.status = 1
LEFT JOIN categories c ON c.id = pc.cat_id AND c.status = 1
LEFT JOIN product_attributes pa ON pa.product_id = p.id AND pa.status = 1
LEFT JOIN master_product_attributes mpa ON mpa.id = pa.master_properties_id
LEFT JOIN product_multiple_effects pme ON pme.product_id = p.id AND pme.status = 1
LEFT JOIN master_products_effects mpe ON mpe.id = pme.products_effects_id
LEFT JOIN multiple_products_aroma_and_flavor mpaf ON mpaf.product_id = p.id AND mpaf.status = 1
LEFT JOIN master_products_aroma_and_flavor mpaaf ON mpaaf.id = mpaf.products_aroma_and_flavor_id
LEFT JOIN domains d_primary ON d_primary.id = p.primary_domain_id 
LEFT JOIN product_weedmap pw ON pw.product_details_id = pd.id
LEFT JOIN domain_specific_product_attributes dsp ON dsp.product_details_id = pd.id AND dsp.status = 1
LEFT JOIN product_images_videos piv ON piv.product_details_id = pd.id AND piv.status = 1 AND piv.type = 1
LEFT JOIN product_images_videos piv_video ON piv_video.product_details_id = pd.id AND piv_video.status = 1 AND piv_video.type = 2
LEFT JOIN product_360_degree_images p360 ON p360.product_details_id = pd.id AND p360.status = 1

LEFT JOIN (
  SELECT 
    pld.product_details_id,

    JSON_ARRAYAGG(
      JSON_OBJECT('location', l.name, 'price', pld.price)
    ) AS product_prices,

    JSON_ARRAYAGG(
      JSON_OBJECT(
        'location', l.name,
        'promo tag', COALESCE(pld.single_price_promo, pld.multi_price_promo, '')
      )
    ) AS promo_tags,

    JSON_ARRAYAGG(
      JSON_OBJECT(
        'location', l.name,
        'status', CASE WHEN pld.status = 1 THEN 'enabled' ELSE 'disabled' END
      )
    ) AS product_status,

    JSON_ARRAYAGG(
      JSON_OBJECT(
        'location', l.name,
        'status', CASE WHEN pld.asap = 1 THEN 'enabled' ELSE 'disabled' END
      )
    ) AS asap_menu_status,

    JSON_ARRAYAGG(
      JSON_OBJECT(
        'location', l.name,
        'status', CASE WHEN pld.schedule = 1 THEN 'enabled' ELSE 'disabled' END
      )
    ) AS scheduled_menu_status,

    JSON_ARRAYAGG(
      JSON_OBJECT(
        'location', l.name,
        'status', CASE WHEN pld.sold_out_visibility = 1 THEN 'enabled' ELSE 'disabled' END
      )
    ) AS asap_sold_out_visibility,

    JSON_ARRAYAGG(
      JSON_OBJECT(
        'location', l.name,
        'status', CASE WHEN pld.schedule_sold_out_visibility = 1 THEN 'enabled' ELSE 'disabled' END
      )
    ) AS scheduled_sold_out_visibility,

    JSON_ARRAYAGG(
      JSON_OBJECT(
        'location', l.name,
        'status', CASE WHEN COALESCE(pld.schedule_search_if_sold_out, 0) = 1 THEN 'enabled' ELSE 'disabled' END
      )
    ) AS search_sold_out_visibility,

    JSON_ARRAYAGG(
      JSON_OBJECT(
        'location', l.name,
        'status', CASE WHEN pld.upsell = 1 THEN 'enabled' ELSE 'disabled' END
      )
    ) AS cart_upsell

  FROM product_location_details pld
  INNER JOIN locations l ON l.id = pld.location_id
  WHERE pld.status = 1
  GROUP BY pld.product_details_id
) pld_agg 
ON pld_agg.product_details_id = pd.id

GROUP BY p.id, pd.domain_id;

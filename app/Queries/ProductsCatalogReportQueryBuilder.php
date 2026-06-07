<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;

class ProductsCatalogReportQueryBuilder
{
    private ?int $domainId = null;

    /**
     * Exact copy of mysql_raw_query/products_catalog_report_batch.sql.
     * The placeholder {DOMAIN_ID} is replaced with the actual integer at runtime
     * so MySQL sees a literal value and can use indexes in derived tables.
     */
    private const RAW_SQL_TEMPLATE = <<<'EOSQL'
SELECT
  SQL_NO_CACHE
  p.id AS product_id,
  pd.id AS product_details_id,
  d_store.id AS store_id,
  d_store.display_name AS store_name,
  p.external_erp_id AS external_erp_id,
  p.name AS product_name,
  brands_agg.brand_name,
  p.sku AS sku,

  TRIM(SUBSTRING_INDEX(TRIM(pd.dtc_product_title), ' - ', -1)) AS custom_name_parsed_weight,

  TRIM(
    CASE
      WHEN pd.dtc_product_title LIKE '% - % - %' OR pd.dtc_product_title LIKE '% - %' THEN
        TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(pd.dtc_product_title, ' - ', -2), ' - ', 1))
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

  CASE WHEN p.cannabis_content_type IN (1, 4) THEN p.cannabis_content_weight ELSE 0 END AS concentrate_content_weight,
  CASE WHEN p.cannabis_content_type = 2 THEN p.cannabis_content_weight WHEN p.cannabis_content_type = 4 THEN p.non_concentrate_content_weight ELSE 0 END AS nonconcentrate_content_weight,
  CASE WHEN p.cannabis_content_type IN (1, 4) THEN p.cannabis_content_unit ELSE NULL END AS concentrate_content_unit,
  CASE WHEN p.cannabis_content_type IN (2, 4) THEN p.cannabis_content_unit ELSE NULL END AS non_concentrate_content_unit,
  CASE WHEN p.cannabis = 1 THEN 'Cannabis' ELSE 'Non Cannabis' END AS product_type,
  CASE WHEN p.cannabis_content_type = 1 THEN 'Concentrate' WHEN p.cannabis_content_type = 2 THEN 'Non-Concentrate' WHEN p.cannabis_content_type = 3 THEN 'None' WHEN p.cannabis_content_type = 4 THEN 'Infused' ELSE 'Unknown' END AS cannabis_content_type,

  pdv.name AS product_device,
  fsc_cat.category,
  mpas_cat.sub_category,
  agg_cat.web_merch_categories,
  agg_chem.chemical_content,
  agg_chem.chemical_content_measure,
  agg_chem.chemical_content_value,
  pd.max_quantity AS max_purchase_quantity,
  pd.description AS product_description,
  agg_eff.reported_effects,
  agg_aroma.flavours_aromas,

  NULL AS weedmaps_category_ids,
  NULL AS weedmaps_brand,
  NULL AS weedmaps_brand_product,
  NULL AS weedmaps_subcategories,

  CASE WHEN COALESCE(pd.is_unlisted, 0) = 1 THEN 'enabled' ELSE 'disabled' END AS is_private,
  pd.hide_on_weedmaps AS hide_on_weedmaps,
  pd.og_title AS og_title,
  pd.og_description AS og_description,
  pd.og_image AS og_image,
  pd.meta_description AS meta_description,
  pd.meta_title AS meta_title,
  COALESCE(dsp_agg.dsp_name, 'NULL') AS domain_seo_attribute_names,
  COALESCE(dsp_agg.dsp_value, 'NULL') AS domain_seo_attribute_values,
  agg_media.image_filenames,
  agg_360.image_360_filenames,
  agg_media.video_urls,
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

FROM product_details pd
STRAIGHT_JOIN domains d_store
  ON d_store.id = pd.domain_id
  AND (d_store.id = {DOMAIN_ID} OR d_store.parent_domain_id = {DOMAIN_ID})
INNER JOIN products p ON p.id = pd.product_id
LEFT JOIN oc_weight_class_description wc ON wc.weight_class_id = p.weight_class_id AND wc.language_id = 1
LEFT JOIN product_strain_type pst ON pst.id = p.product_strain_type_id
LEFT JOIN product_devices pdv ON pdv.id = p.product_device_id
LEFT JOIN domains d_primary ON d_primary.id = p.primary_domain_id

LEFT JOIN (
  SELECT bp.product_details_id, MAX(b.name) AS brand_name
  FROM brand_products bp
  INNER JOIN product_details pd_f ON pd_f.id = bp.product_details_id AND pd_f.domain_id IN ({DOMAIN_ID})
  INNER JOIN brands b ON b.id = bp.brand_id
    AND b.domain_id IN (SELECT id FROM domains WHERE id = {DOMAIN_ID} OR parent_domain_id = {DOMAIN_ID})
  GROUP BY bp.product_details_id
) brands_agg ON brands_agg.product_details_id = pd.id

LEFT JOIN (
  SELECT fsp.product_details_id, MAX(fsc.name) AS category
  FROM full_shop_product fsp
  INNER JOIN product_details pd_f ON pd_f.id = fsp.product_details_id AND pd_f.domain_id IN ({DOMAIN_ID})
  INNER JOIN full_shop_category fsc ON fsc.id = fsp.full_shop_category_id AND fsc.status = 1
  WHERE fsp.status = 1
  GROUP BY fsp.product_details_id
) fsc_cat ON fsc_cat.product_details_id = pd.id

LEFT JOIN (
  SELECT pas.product_id, MAX(mpas.attribute_name) AS sub_category
  FROM products_attributes_second pas
  INNER JOIN master_products_attributes_second mpas ON mpas.id = pas.master_products_attributes_second_id AND mpas.status = 1
  WHERE pas.status = 1
  GROUP BY pas.product_id
) mpas_cat ON mpas_cat.product_id = p.id

LEFT JOIN (
  SELECT pc.product_details_id, GROUP_CONCAT(DISTINCT c.name) AS web_merch_categories
  FROM product_categories pc
  INNER JOIN product_details pd_f ON pd_f.id = pc.product_details_id AND pd_f.domain_id IN ({DOMAIN_ID})
  INNER JOIN categories c ON c.id = pc.cat_id AND c.status = 1
  WHERE pc.status = 1
  GROUP BY pc.product_details_id
) agg_cat ON agg_cat.product_details_id = pd.id

LEFT JOIN (
  SELECT
    pa.product_id,
    GROUP_CONCAT(DISTINCT mpa.name) AS chemical_content,
    GROUP_CONCAT(DISTINCT CASE WHEN pa.type = 1 THEN 'percentage' WHEN pa.type = 2 THEN 'percentage_range' WHEN pa.type = 3 THEN 'milligrams' END) AS chemical_content_measure,
    GROUP_CONCAT(DISTINCT pa.value) AS chemical_content_value
  FROM product_attributes pa
  INNER JOIN master_product_attributes mpa ON mpa.id = pa.master_properties_id
  WHERE pa.status = 1
  GROUP BY pa.product_id
) agg_chem ON agg_chem.product_id = p.id

LEFT JOIN (
  SELECT pme.product_id, GROUP_CONCAT(DISTINCT mpe.name) AS reported_effects
  FROM product_multiple_effects pme
  INNER JOIN master_products_effects mpe ON mpe.id = pme.products_effects_id
  WHERE pme.status = 1
  GROUP BY pme.product_id
) agg_eff ON agg_eff.product_id = p.id

LEFT JOIN (
  SELECT mpaf.product_id, GROUP_CONCAT(DISTINCT mpaaf.name) AS flavours_aromas
  FROM multiple_products_aroma_and_flavor mpaf
  INNER JOIN master_products_aroma_and_flavor mpaaf ON mpaaf.id = mpaf.products_aroma_and_flavor_id
  WHERE mpaf.status = 1
  GROUP BY mpaf.product_id
) agg_aroma ON agg_aroma.product_id = p.id

LEFT JOIN (
  SELECT dsp_inner.product_details_id, dsp_inner.name AS dsp_name, dsp_inner.value AS dsp_value
  FROM domain_specific_product_attributes dsp_inner
  INNER JOIN (
    SELECT dsp_s.product_details_id, MIN(dsp_s.id) AS min_id
    FROM domain_specific_product_attributes dsp_s
    INNER JOIN product_details pd_f ON pd_f.id = dsp_s.product_details_id AND pd_f.domain_id IN ({DOMAIN_ID})
    WHERE dsp_s.status = 1
    GROUP BY dsp_s.product_details_id
  ) dsp_first ON dsp_first.min_id = dsp_inner.id
) dsp_agg ON dsp_agg.product_details_id = pd.id

LEFT JOIN (
  SELECT
    piv.product_details_id,
    GROUP_CONCAT(DISTINCT CASE WHEN piv.type = 1 THEN piv.file_name END) AS image_filenames,
    GROUP_CONCAT(DISTINCT CASE WHEN piv.type = 2 THEN piv.file_name END) AS video_urls
  FROM product_images_videos piv
  INNER JOIN product_details pd_f ON pd_f.id = piv.product_details_id AND pd_f.domain_id IN ({DOMAIN_ID})
  WHERE piv.status = 1
  GROUP BY piv.product_details_id
) agg_media ON agg_media.product_details_id = pd.id

LEFT JOIN (
  SELECT p360.product_details_id, GROUP_CONCAT(DISTINCT p360.file_name) AS image_360_filenames
  FROM product_360_degree_images p360
  INNER JOIN product_details pd_f ON pd_f.id = p360.product_details_id AND pd_f.domain_id IN ({DOMAIN_ID})
  WHERE p360.status = 1
  GROUP BY p360.product_details_id
) agg_360 ON agg_360.product_details_id = pd.id

LEFT JOIN (
  SELECT
    pld.product_details_id,
    CONCAT('[', IFNULL(GROUP_CONCAT(JSON_OBJECT('location', l.name, 'price', pld.price) SEPARATOR ','), ''), ']') AS product_prices,
    CONCAT('[', IFNULL(GROUP_CONCAT(JSON_OBJECT('location', l.name, 'promo tag', COALESCE(pld.single_price_promo, pld.multi_price_promo, '')) SEPARATOR ','), ''), ']') AS promo_tags,
    CONCAT('[', IFNULL(GROUP_CONCAT(JSON_OBJECT('location', l.name, 'status', CASE WHEN pld.status = 1 THEN 'enabled' ELSE 'disabled' END) SEPARATOR ','), ''), ']') AS product_status,
    CONCAT('[', IFNULL(GROUP_CONCAT(JSON_OBJECT('location', l.name, 'status', CASE WHEN pld.asap = 1 THEN 'enabled' ELSE 'disabled' END) SEPARATOR ','), ''), ']') AS asap_menu_status,
    CONCAT('[', IFNULL(GROUP_CONCAT(JSON_OBJECT('location', l.name, 'status', CASE WHEN pld.schedule = 1 THEN 'enabled' ELSE 'disabled' END) SEPARATOR ','), ''), ']') AS scheduled_menu_status,
    CONCAT('[', IFNULL(GROUP_CONCAT(JSON_OBJECT('location', l.name, 'status', CASE WHEN pld.sold_out_visibility = 1 THEN 'enabled' ELSE 'disabled' END) SEPARATOR ','), ''), ']') AS asap_sold_out_visibility,
    CONCAT('[', IFNULL(GROUP_CONCAT(JSON_OBJECT('location', l.name, 'status', CASE WHEN pld.schedule_sold_out_visibility = 1 THEN 'enabled' ELSE 'disabled' END) SEPARATOR ','), ''), ']') AS scheduled_sold_out_visibility,
    CONCAT('[', IFNULL(GROUP_CONCAT(JSON_OBJECT('location', l.name, 'status', CASE WHEN COALESCE(pld.schedule_search_if_sold_out, 0) = 1 THEN 'enabled' ELSE 'disabled' END) SEPARATOR ','), ''), ']') AS search_sold_out_visibility,
    CONCAT('[', IFNULL(GROUP_CONCAT(JSON_OBJECT('location', l.name, 'status', CASE WHEN pld.upsell = 1 THEN 'enabled' ELSE 'disabled' END) SEPARATOR ','), ''), ']') AS cart_upsell
  FROM product_location_details pld
  INNER JOIN product_details pd_f ON pd_f.id = pld.product_details_id AND pd_f.domain_id IN ({DOMAIN_ID})
  INNER JOIN locations l ON l.id = pld.location_id
  WHERE pld.status = 1
  GROUP BY pld.product_details_id
) pld_agg ON pld_agg.product_details_id = pd.id
WHERE pd.domain_id IN ({DOMAIN_ID})
EOSQL;

    public function setDomainId(int $domainId): self
    {
        $this->domainId = $domainId;
        return $this;
    }

    /**
     * Read-only: only a SET SESSION and a SELECT run on the given connection.
     * No INSERT/UPDATE/DELETE/TRUNCATE ever touches backoffice_db.
     *
     * Domain ID is interpolated as a literal integer (safe — validated as int)
     * so MySQL can use indexes inside derived tables.
     *
     * @param string $connection DB connection name (e.g. backoffice_db)
     * @return array Array of stdClass rows
     */
    public function execute(string $connection = 'backoffice_db'): array
    {
        if ($this->domainId === null) {
            throw new \InvalidArgumentException('domain_id is required');
        }

        $conn = DB::connection($connection);

        $conn->statement('SET SESSION group_concat_max_len = 262144');

        $sql = str_replace('{DOMAIN_ID}', (string) $this->domainId, self::RAW_SQL_TEMPLATE);

        return $conn->select($sql);
    }
}

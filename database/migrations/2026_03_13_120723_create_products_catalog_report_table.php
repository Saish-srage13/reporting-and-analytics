<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Products catalog report: one row per product_details entry.
 * Populated by the products-catalog:generate artisan command using
 * mysql_raw_query/products_catalog_report_batch.sql.
 * Works in tandem with products_catalog_temp for atomic swap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products_catalog', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('product_details_id')->nullable();
            $table->unsignedInteger('store_id')->nullable();
            $table->string('store_name', 255)->nullable();
            $table->string('external_erp_id', 255)->nullable();
            $table->string('product_name', 255)->nullable();
            $table->string('brand_name', 255)->nullable();
            $table->string('sku', 255)->nullable();

            $table->string('custom_name_parsed_weight', 255)->nullable();
            $table->string('custom_name_parsed_strain', 255)->nullable();
            $table->string('custom_name_parsed_subcategory', 255)->nullable();
            $table->string('custom_name_parsed_brand', 255)->nullable();
            $table->string('custom_name_parsed_promo', 255)->nullable();
            $table->string('custom_name', 255)->nullable();

            $table->string('product_weight', 15)->nullable();
            $table->string('weight_unit', 8)->nullable();
            $table->integer('pack_quantity')->nullable();
            $table->decimal('unit_cost', 8, 2)->nullable();
            $table->string('strain_type', 100)->nullable();

            $table->decimal('concentrate_content_weight', 8, 2)->nullable();
            $table->decimal('nonconcentrate_content_weight', 8, 2)->nullable();
            $table->string('concentrate_content_unit', 8)->nullable();
            $table->string('non_concentrate_content_unit', 8)->nullable();
            $table->string('product_type', 32)->nullable();
            $table->string('cannabis_content_type', 32)->nullable();

            $table->string('product_device', 255)->nullable();
            $table->string('category', 255)->nullable();
            $table->string('sub_category', 100)->nullable();
            $table->text('web_merch_categories')->nullable();

            $table->text('chemical_content')->nullable();
            $table->text('chemical_content_measure')->nullable();
            $table->text('chemical_content_value')->nullable();

            $table->integer('max_purchase_quantity')->nullable();
            $table->text('product_description')->nullable();
            $table->text('reported_effects')->nullable();
            $table->text('flavours_aromas')->nullable();

            $table->text('weedmaps_category_ids')->nullable();
            $table->text('weedmaps_brand')->nullable();
            $table->text('weedmaps_brand_product')->nullable();
            $table->text('weedmaps_subcategories')->nullable();

            $table->string('is_private', 16)->nullable();
            $table->tinyInteger('hide_on_weedmaps')->nullable();
            $table->string('og_title', 255)->nullable();
            $table->string('og_description', 255)->nullable();
            $table->string('og_image', 255)->nullable();
            $table->text('meta_description')->nullable();
            $table->text('meta_title')->nullable();

            $table->text('domain_seo_attribute_names')->nullable();
            $table->text('domain_seo_attribute_values')->nullable();

            $table->text('image_filenames')->nullable();
            $table->text('image_360_filenames')->nullable();
            $table->text('video_urls')->nullable();
            $table->string('primary_domain_name', 255)->nullable();

            $table->text('product_prices')->nullable();
            $table->text('promo_tags')->nullable();
            $table->text('product_status')->nullable();
            $table->text('asap_menu_status')->nullable();
            $table->text('scheduled_menu_status')->nullable();
            $table->text('asap_sold_out_visibility')->nullable();
            $table->text('scheduled_sold_out_visibility')->nullable();
            $table->text('search_sold_out_visibility')->nullable();
            $table->text('cart_upsell')->nullable();

            $table->timestamp('created_at_utc')->nullable();

            $table->index('product_details_id');
            $table->index('store_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products_catalog');
    }
};

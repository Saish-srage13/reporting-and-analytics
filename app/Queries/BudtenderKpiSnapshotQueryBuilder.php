<?php

namespace App\Queries;

class BudtenderKpiSnapshotQueryBuilder
{
    /**
     * Array of budtender_kpi_snapshots IDs to filter by.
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
        $query = "SELECT bks.id,
            bks.budtender_id,
            bks.budtender_name,
            bks.store_id,
            bks.store_name,
            bks.snapshot_date,
            bks.total_orders,
            bks.total_transactions,
            bks.total_sales,
            bks.pre_discount_subtotal,
            bks.post_discount_subtotal,
            bks.actual_total_sales,
            bks.total_quantity,
            bks.total_units,
            bks.cash_sales,
            bks.debit_sales,
            bks.gift_card_sales,
            bks.wallet_credits_used,
            bks.wallet_credits_earned,
            bks.total_discount_amount,
            bks.total_coupon_discount,
            bks.total_referral_discount,
            bks.total_deals_amount,
            bks.total_campaign_discount,
            bks.total_loyalty_discount,
            bks.discounted_orders_count,
            bks.deal_usage_count,
            bks.campaign_usage_count,
            bks.coupon_usage_count,
            bks.loyalty_usage_count,
            bks.total_refunds,
            bks.refund_count,
            bks.total_tax,
            bks.total_excise_tax,
            bks.total_sales_tax,
            bks.total_local_tax,
            bks.total_tips,
            bks.cannabis_sales,
            bks.non_cannabis_sales,
            bks.cannabis_quantity,
            bks.non_cannabis_quantity,
            bks.customers_served,
            bks.new_customers_served,
            bks.returning_customers,
            bks.customers_checked_in,
            bks.customers_purchased,
            bks.customers_captured,
            bks.customers_certified,
            bks.customers_certified_irregularly,
            bks.legal_18_plus_count,
            bks.legal_delta_count,
            bks.hourly_transactions,
            bks.hourly_sales,
            bks.category_sales,
            bks.deal_usage_breakdown,
            bks.brand_sales,
            bks.register_ids_used,
            bks.created_at,
            bks.updated_at
        FROM budtender_kpi_snapshots bks";

        if (!empty($this->filterIds)) {
            $idsString = implode(',', $this->filterIds);
            $query .= " WHERE bks.id IN ({$idsString})";
        }

        return $query;
    }
}

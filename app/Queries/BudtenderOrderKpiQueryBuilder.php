<?php

namespace App\Queries;

class BudtenderOrderKpiQueryBuilder
{
    /**
     * Array of budtender_order_kpi IDs to filter by.
     *
     * @var array<int>
     */
    private array $filterIds = [];

    /**
     * Array of order_ids to filter by (for upsert: create/update by order_id).
     *
     * @var array<int>
     */
    private array $filterOrderIds = [];

    /**
     * Set the IDs to filter the query by (budtender_order_kpi.id).
     *
     * @param array<int> $ids
     * @return $this
     */
    public function setFilterIds(array $ids): self
    {
        $this->filterIds = array_filter(array_map('intval', $ids));

        return $this;
    }

    /**
     * Set the order_ids to filter the query by.
     *
     * @param array<int> $orderIds
     * @return $this
     */
    public function setFilterOrderIds(array $orderIds): self
    {
        $this->filterOrderIds = array_filter(array_map('intval', $orderIds));

        return $this;
    }

    public function build()
    {
        $query = "SELECT boki.id,
            boki.order_id,
            boki.budtender_id,
            boki.budtender_name,
            boki.register_id,
            boki.register_name,
            boki.customer_id,
            boki.store_id,
            boki.store_name,
            boki.transaction_date,
            boki.order_total,
            boki.pre_discount_subtotal,
            boki.post_discount_subtotal,
            boki.total_quantity,
            boki.total_units,
            boki.cash_amount,
            boki.debit_amount,
            boki.gift_card_amount,
            boki.wallet_credits_used,
            boki.wallet_credits_earned,
            boki.change_due,
            boki.total_discount,
            boki.coupon_discount,
            boki.referral_discount,
            boki.deal_discount,
            boki.campaign_discount,
            boki.loyalty_discount,
            boki.has_discount,
            boki.total_tax,
            boki.excise_tax,
            boki.sales_tax,
            boki.local_tax,
            boki.tips_amount,
            boki.cannabis_sales,
            boki.non_cannabis_sales,
            boki.cannabis_quantity,
            boki.non_cannabis_quantity,
            boki.is_new_customer,
            boki.is_returning_customer,
            boki.is_customer_captured,
            boki.is_customer_certified,
            boki.is_customer_certified_irregularly,
            boki.is_legal_18_plus,
            boki.was_checked_in,
            boki.receipt_type,
            boki.transaction_type,
            boki.products,
            boki.deal_usage,
            boki.category_sales,
            boki.brand_sales,
            boki.is_voided,
            boki.refund_amount,
            boki.created_at,
            boki.updated_at
        FROM budtender_order_kpi boki";

        if (!empty($this->filterOrderIds)) {
            $idsString = implode(',', $this->filterOrderIds);
            $query .= " WHERE boki.order_id IN ({$idsString})";
        } elseif (!empty($this->filterIds)) {
            $idsString = implode(',', $this->filterIds);
            $query .= " WHERE boki.id IN ({$idsString})";
        }

        return $query;
    }
}

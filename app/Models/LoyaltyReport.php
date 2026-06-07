<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyReport extends Model
{
    protected $table = 'customer_loyalty_report';

    protected $guarded = [];

    protected $primaryKey = 'wallet_transaction_id';

    public $incrementing = false;

    public $timestamps = false; // Using custom timestamps: report_created_at, report_updated_at
}

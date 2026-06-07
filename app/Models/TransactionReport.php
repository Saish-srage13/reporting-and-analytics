<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransactionReport extends Model
{
    protected $table = 'transactions_report';

    protected $guarded = [];

    /** No single-column primary key; table uses composite (order_id, receipt_id) */
    protected $primaryKey = 'receipt_id';

    public $incrementing = false;

    public $timestamps = false;
}

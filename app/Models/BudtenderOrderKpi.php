<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BudtenderOrderKpi extends Model
{
    protected $table = 'budtender_order_kpi';

    protected $guarded = [];

    protected $primaryKey = 'id';

    protected $connection = 'mysql';

    public $incrementing = false;
}

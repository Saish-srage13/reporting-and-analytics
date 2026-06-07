<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BudtenderKpiSnapshot extends Model
{
    protected $table = 'budtender_kpi_snapshots';

    protected $guarded = [];

    protected $primaryKey = 'id';

    protected $connection = 'mysql';

    public $incrementing = false;
}

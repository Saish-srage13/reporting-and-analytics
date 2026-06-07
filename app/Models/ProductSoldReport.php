<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductSoldReport extends Model
{
    protected $table = 'products_sold_report';

    protected $guarded = [];

    public $timestamps = false;
}

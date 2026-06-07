<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerActivity extends Model
{
    protected $table = 'customer_activity';

    protected $guarded = [];

    protected $primaryKey = 'id';

    public $incrementing = false;
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Passport\Client as BaseClient;

class PassportClient extends BaseClient
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

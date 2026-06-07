<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'status',
    ];

    public function oauthClients(): HasMany
    {
        return $this->hasMany(PassportClient::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}

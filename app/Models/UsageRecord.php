<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsageRecord extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pricing_snapshot' => 'array', 'cost' => 'decimal:8'];
    }
}

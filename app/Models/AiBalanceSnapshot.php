<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiBalanceSnapshot extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['balance' => 'float', 'created_at' => 'datetime'];
}

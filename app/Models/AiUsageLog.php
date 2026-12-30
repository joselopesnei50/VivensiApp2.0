<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Consumo de IA, uma linha por chamada. Visto só pelo super admin. */
class AiUsageLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['peak' => 'boolean', 'cost_usd' => 'float', 'created_at' => 'datetime'];
}

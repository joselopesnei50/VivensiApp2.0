<?php

namespace App\Models\Sdr;

use Illuminate\Database\Eloquent\Model;

/** Plano semanal de prospecção proposto pelo agente SDR. */
class SdrPlan extends Model
{
    protected $table = 'sdr_plans';

    protected $fillable = ['week_start', 'status', 'summary', 'content', 'feedback', 'approved_by', 'approved_at'];

    protected $casts = [
        'week_start'  => 'date',
        'content'     => 'array',
        'approved_at' => 'datetime',
    ];

    public static function current(): ?self
    {
        // o mais novo (um plano refeito com ajuste aparece na hora)
        return static::whereIn('status', ['aprovado', 'proposto'])->orderByDesc('id')->first();
    }

    public static function approved(): ?self
    {
        return static::where('status', 'aprovado')->orderByDesc('week_start')->orderByDesc('id')->first();
    }
}

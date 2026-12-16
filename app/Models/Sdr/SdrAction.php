<?php

namespace App\Models\Sdr;

use Illuminate\Database\Eloquent\Model;

/** Registro do que o agente SDR fez (para a tela e os relatórios). */
class SdrAction extends Model
{
    protected $table = 'sdr_actions';

    protected $fillable = ['type', 'target_id', 'summary', 'meta'];

    protected $casts = ['meta' => 'array'];

    public static function log(string $type, string $summary, ?int $targetId = null, array $meta = []): self
    {
        return static::create(['type' => $type, 'summary' => mb_substr($summary, 0, 2000), 'target_id' => $targetId, 'meta' => $meta ?: null]);
    }
}

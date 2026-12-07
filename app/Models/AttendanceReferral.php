<?php

namespace App\Models;

use App\Support\AtendimentoCatalogo;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Encaminhamento dado numa evolução (CRAS, CREAS, Saúde...). O retorno é
 * registrado uma vez (data, observação e quem registrou) e não muda depois.
 */
class AttendanceReferral extends Model
{
    use \App\Traits\Auditable;
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'beneficiary_id',
        'attendance_id',
        'destino',
        'detalhe',
    ];

    protected $casts = [
        'retorno_em' => 'datetime',
    ];

    public function attendance()
    {
        return $this->belongsTo(Attendance::class);
    }

    public function retornoUser()
    {
        return $this->belongsTo(User::class, 'retorno_user_id');
    }

    public function label(): string
    {
        return AtendimentoCatalogo::encaminhamentoLabel($this->destino);
    }

    /** "Saúde (UBS Vila Xavier)" ou só "Saúde". "Outros" mostra só o detalhe. */
    public function fullLabel(): string
    {
        if ($this->detalhe && ($this->destino === 'outros' || mb_stripos($this->detalhe, $this->label()) === 0)) {
            // "Outros" ou detalhe que já começa pelo nome ("CRAS Vale Verde")
            return $this->detalhe;
        }
        return $this->label() . ($this->detalhe ? ' (' . $this->detalhe . ')' : '');
    }

    public function aguardandoRetorno(): bool
    {
        return $this->retorno_em === null;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;

class Attendance extends Model
{
    use \App\Traits\Auditable;
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'beneficiary_id',
        'user_id',
        'date',
        'type',
        'description',
        'gratuito',
        'tipificacao_suas',
    ];

    protected $casts = [
        'date'     => 'date',
        'gratuito' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function referrals()
    {
        return $this->hasMany(AttendanceReferral::class)->orderBy('id');
    }

    public function complements()
    {
        return $this->hasMany(AttendanceComplement::class)->orderBy('id');
    }

    public function tipificacaoLabel(): ?string
    {
        return \App\Support\AtendimentoCatalogo::tipificacaoLabel($this->tipificacao_suas);
    }
}

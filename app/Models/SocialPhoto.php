<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Foto do banco da organização, usada nas artes dos posts automáticos.
 * Arquivo no disco privado ("local"); a tela mostra pela rota autenticada.
 */
class SocialPhoto extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'user_id', 'path', 'width', 'height', 'label',
        'consent_at', 'consent_by', 'use_count', 'last_used_at',
    ];

    protected $hidden = ['path'];

    protected $casts = [
        'consent_at'   => 'datetime',
        'last_used_at' => 'datetime',
    ];
}

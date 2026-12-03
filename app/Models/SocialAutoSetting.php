<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuração dos posts automáticos de uma organização (painel do cliente).
 * Sem escopo global de tenant: o agendador lê de todas as organizações;
 * quem acessa pela tela sempre filtra pelo tenant do usuário.
 */
class SocialAutoSetting extends Model
{
    protected $fillable = ['tenant_id', 'enabled', 'settings'];

    protected $casts = [
        'enabled'  => 'boolean',
        'settings' => 'array',
    ];
}

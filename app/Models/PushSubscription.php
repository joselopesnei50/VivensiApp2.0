<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um aparelho (navegador ou app instalado) que recebe avisos no celular.
 * Sem escopo de tenant: o dono é o usuário; um aparelho pertence a uma pessoa só.
 */
class PushSubscription extends Model
{
    protected $fillable = ['user_id', 'tenant_id', 'endpoint_hash', 'endpoint', 'public_key', 'auth_token', 'content_encoding', 'device', 'last_sent_at'];

    protected $hidden = ['endpoint', 'public_key', 'auth_token'];

    protected $casts = ['last_sent_at' => 'datetime'];

    public static function hashEndpoint(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Um clique em "compartilhar" num post do blog, por rede. */
class PostShare extends Model
{
    public const UPDATED_AT = null;

    public const NETWORKS = [
        'whatsapp' => 'WhatsApp',
        'facebook' => 'Facebook',
        'linkedin' => 'LinkedIn',
        'x'        => 'X (Twitter)',
        'email'    => 'E-mail',
        'copy'     => 'Link copiado',
        'native'   => 'Compartilhar do celular',
    ];

    protected $fillable = ['post_id', 'network'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aparelho cadastrado para entrar com digital ou rosto. */
class WebauthnCredential extends Model
{
    protected $fillable = ['user_id', 'credential_id', 'public_key', 'sign_count', 'name', 'last_used_at'];

    protected $hidden = ['public_key'];

    protected $casts = ['last_used_at' => 'datetime', 'sign_count' => 'integer'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

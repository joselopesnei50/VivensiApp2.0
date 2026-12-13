<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Orientação da Noêmia para um caso (pedida por alguém da equipe). */
class BeneficiaryCaseReview extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'beneficiary_id', 'user_id', 'orientacao', 'passos', 'atencao'];

    protected $casts = ['passos' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Complemento de uma evolução. A evolução original não é editada: o que
 * faltou ou mudou entra aqui, com autor e data, e também não é editado.
 */
class AttendanceComplement extends Model
{
    use \App\Traits\Auditable;
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'attendance_id',
        'user_id',
        'text',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comentário de leitor no blog público. Entra como pendente e só aparece
 * depois de aprovado no Super Admin. O e-mail nunca é exibido.
 */
class BlogComment extends Model
{
    public const STATUS_PENDING  = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'post_id', 'name', 'email', 'organization', 'body', 'status',
        'admin_reply', 'admin_replied_at', 'approved_at', 'ip_hash', 'user_agent',
    ];

    protected $hidden = ['email', 'ip_hash', 'user_agent'];

    protected $casts = [
        'approved_at'      => 'datetime',
        'admin_replied_at' => 'datetime',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_APPROVED);
    }

    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_PENDING);
    }

    /** Iniciais para o avatar (ex.: "Maria Silva" → "MS"). */
    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '?', 0, 1);
        $last  = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
        return mb_strtoupper($first . $last);
    }
}

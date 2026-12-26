<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;

class Notification extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'title',
        'category',
        'message',
        'type',
        'link',
        'read_at'
    ];

    /**
     * Cria o aviso no sininho (e no celular) para cada pessoa. Nunca derruba quem chamou.
     *
     * @param  iterable<int>  $userIds
     */
    public static function toUsers(iterable $userIds, string $title, string $message, ?string $link = null, string $type = 'info', ?int $tenantId = null, ?string $category = null): int
    {
        $n = 0;
        foreach (collect($userIds)->filter()->unique() as $uid) {
            try {
                static::withoutGlobalScopes()->create([
                    'user_id' => (int) $uid, 'tenant_id' => $tenantId, 'title' => mb_substr($title, 0, 190),
                    'message' => $message, 'type' => $type, 'link' => $link, 'category' => $category,
                ]);
                $n++;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Aviso do sininho não criado', ['user_id' => $uid, 'title' => $title, 'error' => $e->getMessage()]);
            }
        }

        return $n;
    }

    /** IDs dos Super Admins (avisos da equipe Vivensi). */
    public static function superAdminIds(): array
    {
        return User::withoutGlobalScopes()->where('role', 'super_admin')->pluck('id')->all();
    }

    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        static::created(function ($notification) {
            broadcast(new \App\Events\NotificationCreated($notification))->toOthers();

            // o mesmo aviso vai para o celular de quem tem os avisos ligados
            if ($notification->user_id && \App\Services\Push\PushService::configured()
                && \App\Models\PushSubscription::where('user_id', $notification->user_id)->exists()
                && ($u = User::withoutGlobalScopes()->find($notification->user_id))
                && \App\Services\Push\PushCategories::allowed($u, $notification->category)) {
                \App\Jobs\SendPushNotificationJob::dispatch($notification->id)->afterCommit();
            }
        });
    }
}

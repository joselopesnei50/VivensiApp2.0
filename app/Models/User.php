<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use App\Services\BrevoService;
use Illuminate\Support\Facades\Log;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    // Conectando à tabela existente do sistema atual
    protected $table = 'users';

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'password',
        'role',
        'locale',
        'department',
        'is_platform_team',
        'supervisor_id',
        'status',
        'last_seen_at',
        'last_login_at',
        'phone',
        'onboarding_steps',
        'onboarding_completed_at',
        'terms_accepted_at',
        'terms_ip',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'welcome_dismissed_at',
        'phone_bidx',
        'default_project_id',
        'agent_availability',
        'availability_changed_at',
        'last_auto_assigned_at',
    ];

    /** Estados aceitos em agent_availability (P2 WhatsApp 2026-08-05). */
    public const AVAILABILITY_AVAILABLE = 'available';
    public const AVAILABILITY_AWAY      = 'away';
    public const AVAILABILITY_OFFLINE   = 'offline';
    public const AVAILABILITIES = [
        self::AVAILABILITY_AVAILABLE,
        self::AVAILABILITY_AWAY,
        self::AVAILABILITY_OFFLINE,
    ];

    public function isCredenciado(): bool
    {
        return $this->role === 'credenciado';
    }

    public function defaultProject()
    {
        return $this->belongsTo(Project::class, 'default_project_id');
    }

    public function projectMemberships()
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function projects()
    {
        return $this->belongsToMany(Project::class, 'project_members')->withPivot('access_level');
    }

    public function hasTwoFactorEnabled(): bool
    {
        return !is_null($this->two_factor_confirmed_at);
    }

    // ── Encryption at-rest (LGPD C4) ─────────────────────────────────────────
    // Phone cifrado com AES-256-CBC. Blind index HMAC-SHA256 permite busca.
    // Plaintext legado (pre-backfill) e aceito no getter via fallback catch.

    public function getPhoneAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') return $value;
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value; // Plaintext legacy
        }
    }

    public function setPhoneAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['phone']      = $value;
            $this->attributes['phone_bidx'] = null;
            return;
        }
        $this->attributes['phone']      = Crypt::encryptString($value);
        $this->attributes['phone_bidx'] = hash_hmac('sha256', $value, config('app.key'));
    }

    public function supervisor()
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function subordinates()
    {
        return $this->hasMany(User::class, 'supervisor_id');
    }


    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'push_prefs'                 => 'array',
        'bot_access'                 => 'boolean',
        'must_change_password'       => 'boolean',
        'email_verified_at'          => 'datetime',
        'last_login_at'              => 'datetime',
        'last_seen_at'               => 'datetime',
        'two_factor_confirmed_at'    => 'datetime',
        'two_factor_secret'          => 'encrypted',
        'two_factor_recovery_codes'  => 'encrypted:array',
        'onboarding_completed_at'    => 'datetime',
        'terms_accepted_at'          => 'datetime',
        'onboarding_steps'           => 'array',
        'welcome_dismissed_at'       => 'datetime',
        'availability_changed_at'    => 'datetime',
        'last_auto_assigned_at'      => 'datetime',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class, 'assigned_to');
    }


    public function projectMembers()
    {
        return $this->hasMany(ProjectMember::class, 'user_id');
    }

    /**
     * O número do bot incluso no plano vai para o primeiro administrador da
     * organização (cadastro novo). `bot_access` fica fora do $fillable: só
     * muda pela tela de adicionais (AddonService).
     */
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if ($user->bot_access !== null || !$user->tenant_id) {
                return;
            }
            try {
                $tenantType = \Illuminate\Support\Facades\DB::table('tenants')->where('id', $user->tenant_id)->value('type');
                $isAdmin = in_array($user->role, ['ngo', 'common'], true)
                    || ($user->role === 'manager' && $tenantType !== 'ngo');
                if ($isAdmin && !static::where('tenant_id', $user->tenant_id)->where('bot_access', true)->exists()) {
                    $user->bot_access = true;
                }
            } catch (\Throwable $e) {
                // Coluna ainda não migrada: o cadastro segue sem o acesso ao bot.
                unset($user->bot_access);
            }
        });
    }

    // ── Helpers de role (compatíveis com coluna role + spatie) ────────────────

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isNgo(): bool
    {
        if ($this->role === 'ngo') return true;
        // Só carrega o relacionamento se tenant_id existir (evita query em modelos não persistidos)
        if (!$this->tenant_id) return false;
        return optional($this->tenant)->type === 'ngo';
    }

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    /**
     * Usa o painel "common" — pequeno negocio (MEI, autonomo, PJ Simples, outros).
     * NAO significa que o usuario e MEI de fato — pra isso, ver tenant.business_type.
     */
    public function hasCommonPanel(): bool
    {
        return $this->role === 'common';
    }

    /**
     * Password reset notification using Brevo transactional API.
     * This avoids dependency on SMTP configuration.
     */
    public function sendPasswordResetNotification($token)
    {
        try {
            $resetUrl = route('password.reset', ['token' => $token, 'email' => $this->email]);
            $expire = (int) config('auth.passwords.users.expire', 60);

            $subject = 'Redefinir senha - Vivensi';
            $content = "<p>Olá, <strong>{$this->name}</strong>.</p>"
                . "<p>Recebemos uma solicitação para redefinir sua senha.</p>"
                . "<p>Este link expira em <strong>{$expire} minutos</strong>.</p>"
                . "<p>Se você não solicitou isso, pode ignorar este e-mail com segurança.</p>";

            $html = "<!doctype html><html lang=\"pt-br\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>{$subject}</title></head><body style=\"margin:0;padding:0;background:#f8fafc;font-family:Inter,Segoe UI,Roboto,Arial,sans-serif;color:#0f172a;\"><div style=\"max-width:640px;margin:0 auto;padding:28px;\"><div style=\"background:#fff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;box-shadow:0 10px 25px rgba(15,23,42,.06);\"><div style=\"padding:22px 22px;background:linear-gradient(135deg,#4f46e5,#3730a3);color:#fff;\"><div style=\"font-weight:800;font-size:18px;\">Vivensi</div></div><div style=\"padding:22px;\"><h2 style=\"margin:0 0 12px 0;font-size:18px;\">Redefinição de senha</h2><div style=\"color:#334155;font-size:14px;line-height:1.6;\">{$content}</div><p style=\"margin:24px 0 0 0;\"><a href=\"{$resetUrl}\" style=\"background:#4f46e5;color:#fff;padding:12px 18px;border-radius:10px;text-decoration:none;font-weight:700;display:inline-block;\">Redefinir senha</a></p></div><div style=\"padding:16px 22px;background:#f1f5f9;color:#64748b;font-size:12px;border-top:1px solid #e2e8f0;\">Mensagem automática. Não responda.</div></div></div></body></html>";

            app(BrevoService::class)->sendEmail($this->email, $this->name, $subject, $html, $this->tenant_id);
        } catch (\Throwable $e) {
            // Fail-safe: if email fails, keep the reset flow stable.
            $masked = $this->email ? preg_replace('/(^.).*(@.*$)/', '$1***$2', $this->email) : null;
            Log::warning('Password reset email failed', [
                'user_id' => $this->id,
                'tenant_id' => $this->tenant_id,
                'email' => $masked,
                'error' => $e->getMessage(),
            ]);
        }
    }
}


<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'razao_social',
        'document',
        'endereco',
        'numero_endereco',
        'complemento',
        'bairro',
        'cidade',
        'estado',
        'cep',
        'contract_signed_at',
        'type',
        'business_type',
        'asaas_customer_id',
        'plan_id',
        'subscription_status',
        'daily_email_quota',
        'trial_ends_at',
        'billing_cycle', // monthly, yearly
        'cancel_requested_at',
        'cancel_reason',
        'access_until',
        'canceled_at',
        // F7 — White-Label
        'brand_logo',
        'brand_color',
        'brand_name',
        // F8 — Relatório Semanal
        'weekly_report_enabled',
        'report_email',
        'strategy_ata_emails',
        'strategy_monthly_enabled',
        'strategy_monthly_agenda',
        'pix_key',
        'pix_key_type',
        'openpix_app_id',
        'whatsapp_support',
        // Conformidade
        'cnae_principal',
        'data_fundacao',
        'area_atuacao_cebas',
        'cnas_numero',
        'cnas_validade',
        'cmas_numero',
        'cmas_validade',
        'cneas_codigo',
        'receita_bruta_anual_ref',
        'radar_ibge_code',
        'radar_areas',
        'radar_digest_channel',
        'radar_min_score',
        'radar_last_digest_at',
        // Landing page custom domain add-on (Fase 1 — 2026-08-31)
        'custom_domain_addon_active',
    ];

    protected $hidden = [
        'pix_key',
        'pix_key_type',
        'openpix_app_id',
    ];

    protected static function booted(): void
    {
        // Pagou de novo depois de cancelar (ou de pedir o cancelamento): a conta volta
        // ao normal e as faturas recorrentes voltam a ser geradas.
        static::saving(function (Tenant $t) {
            if ($t->isDirty('subscription_status') && $t->subscription_status === 'active'
                && $t->getOriginal('subscription_status') !== 'active') {
                $t->cancel_requested_at = null;
                $t->cancel_reason = null;
                $t->access_until = null;
                $t->canceled_at = null;
            }
        });
    }

    public function hasScheduledCancellation(): bool
    {
        return $this->cancel_requested_at !== null && $this->subscription_status === 'active';
    }

    protected $casts = [
        'trial_ends_at'           => 'date',
        'cancel_requested_at'     => 'datetime',
        'access_until'            => 'date',
        'canceled_at'             => 'datetime',
        'contract_signed_at'      => 'datetime',
        'weekly_report_enabled'   => 'boolean',
        'pix_key'                 => 'encrypted',
        'pix_key_type'            => 'encrypted',
        'openpix_app_id'          => 'encrypted',
        'data_fundacao'           => 'date',
        'cnas_validade'           => 'date',
        'cmas_validade'           => 'date',
        'receita_bruta_anual_ref' => 'decimal:2',
        'radar_areas'             => 'array',
        'radar_min_score'         => 'integer',
        'radar_last_digest_at'    => 'datetime',
        'custom_domain_addon_active' => 'boolean',
        'strategy_ata_emails'        => 'array',
        'strategy_monthly_enabled'   => 'boolean',
    ];

    /**
     * Nome que vai nos documentos emitidos (DRE, termo de inventário,
     * certificados, folha): nome de marca, senão o nome da organização.
     */
    public function documentName(): string
    {
        $name = trim((string) ($this->brand_name ?: $this->name));
        return $name !== '' ? $name : 'ORGANIZAÇÃO SOCIAL';
    }

    /**
     * Documento para páginas públicas (recibo): CNPJ formatado; CPF de pessoa
     * física aparece mascarado, como na LGPD. Devolve [rótulo, valor].
     */
    public function publicDocument(): array
    {
        return self::publicDocumentFor($this->document);
    }

    public static function publicDocumentFor(?string $document): array
    {
        $d = preg_replace('/\D+/', '', (string) $document);
        if (strlen($d) === 14) {
            return ['CNPJ', preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d)];
        }
        if (strlen($d) === 11) {
            return ['CPF', '***.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-**'];
        }
        return ['DOCUMENTO', $d !== '' ? (string) $document : 'RESTRITO'];
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    /**
     * Confere se o plano deste tenant libera uma capability técnica.
     * Se o tenant não tem plano vinculado (edge case), libera por default
     * pra não quebrar operação — o admin resolve via UI.
     */
    public function hasCapability(string $key): bool
    {
        return $this->plan?->hasCapability($key) ?? true;
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function whatsappBlacklists()
    {
        return $this->hasMany(WhatsappBlacklist::class);
    }

    public function operationalProfile()
    {
        return $this->hasOne(TenantOperationalProfile::class);
    }

    public function isMei(): bool
    {
        return $this->business_type === 'mei';
    }

    /** @return string StrategyRoomMode::Institucional|Negocio */
    public function strategyRoomMode(): string
    {
        // Fallback institucional pra type desconhecido/null: preserva o
        // comportamento original da Sala (gestores type=business inclusos —
        // eles usam Chamada e editais, então NAO são modo negocio).
        return in_array($this->type, ['common', 'personal'], true)
            ? \App\Enums\StrategyRoomMode::Negocio
            : \App\Enums\StrategyRoomMode::Institucional;
    }
}

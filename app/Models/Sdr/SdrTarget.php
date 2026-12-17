<?php

namespace App\Models\Sdr;

use Illuminate\Database\Eloquent\Model;

/** Organização encontrada pelo agente SDR (ONG, órgão público ou lead que chegou). */
class SdrTarget extends Model
{
    protected $table = 'sdr_targets';

    public const KINDS = ['ong' => 'ONG / OSC', 'orgao' => 'Órgão público', 'lead' => 'Contato novo'];
    public const STATUSES = [
        'novo' => 'Encontrada', 'preparado' => 'Aguardando aprovação', 'aprovado' => 'Aprovada',
        'enviado' => 'Abordada', 'respondeu' => 'Respondeu', 'descartado' => 'Descartada',
    ];

    protected $fillable = [
        'plan_id', 'kind', 'name', 'dedupe_key', 'cnpj', 'city', 'uf', 'website', 'email', 'phone',
        'snippet', 'areas', 'score', 'score_reasons', 'diagnosis', 'approach_channel', 'approach_subject',
        'approach_body', 'status', 'discard_reason', 'source', 'sales_lead_id', 'approved_by', 'approved_at', 'sent_at',
        'followups', 'last_followup_at',
    ];

    protected $casts = [
        'areas'         => 'array',
        'score_reasons' => 'array',
        'diagnosis'     => 'array',
        'approved_at'   => 'datetime',
        'sent_at'       => 'datetime',
        'last_followup_at' => 'datetime',
        'followups'     => 'integer',
    ];

    /** Chave para não abordar a mesma organização duas vezes (domínio do site, CNPJ ou nome). */
    public static function keyFor(?string $website, ?string $cnpj, string $name): string
    {
        $cnpj = preg_replace('/\D/', '', (string) $cnpj);
        if (strlen($cnpj) === 14) return 'cnpj:' . $cnpj;
        $host = $website ? strtolower((string) parse_url($website, PHP_URL_HOST)) : '';
        $host = preg_replace('/^www\./', '', $host);
        if ($host !== '') return 'site:' . $host;
        $n = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
        return 'nome:' . mb_substr($n, 0, 180);
    }
}

<?php

namespace App\Services\StrategyRoom;

use App\Services\Beneficiaries\CaseAlertService;
use App\Support\AtendimentoCatalogo;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ferramentas da Noêmia (Atendimentos).
 *
 * Regra dura de LGPD: daqui sai só contagem, rótulo de tipificação e de
 * encaminhamento, faixa etária e o código do beneficiário (B-00042). Nunca
 * nome, CPF, NIS, endereço, telefone, a descrição da evolução, o texto dos
 * complementos nem o detalhe/observação dos encaminhamentos. Os alertas são
 * calculados aqui, em PHP — o modelo só explica e propõe.
 */
class AttendanceAgentTools
{
    public const DIAS_SEM_ATENDIMENTO = CaseAlertService::DIAS_SEM_ATENDIMENTO;

    public const DIAS_SEM_RETORNO = CaseAlertService::DIAS_SEM_RETORNO;

    public const DIAS_JANELA_VIOLACAO = CaseAlertService::DIAS_JANELA_VIOLACAO;

    /** Máximo de códigos por alerta (o resto vai só na contagem). */
    public const MAX_CODIGOS = 5;

    public static function definitions(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'panorama_atendimentos',
                    'description' => 'Atendimentos do periodo por tipificacao (CNAS 109/2009), por tipo, por faixa etaria e por mes; beneficiarios ativos sem atendimento; encaminhamentos por destino (CRAS, CREAS, Saude, Conselho Tutelar...) com taxa de retorno. So contagens.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'periodo_dias' => ['type' => 'integer', 'description' => 'Ultimos N dias. Default 90.'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'alertas_de_acompanhamento',
                    'description' => 'Alertas calculados pelo sistema: beneficiarios ativos sem atendimento ha mais de 60 dias, encaminhamentos sem retorno ha mais de 30 dias e criancas/adolescentes com atendimento de violacao de direitos sem encaminhamento ao Conselho Tutelar. Traz a contagem e ate 5 codigos de beneficiario (B-00000) por alerta, sem nome.',
                    'parameters' => ['type' => 'object', 'properties' => (object) []],
                ],
            ],
        ];
    }

    public static function execute(string $name, array $args, int $tenantId): array
    {
        Log::info('StrategyRoom/Atendimentos: tool executada', ['name' => $name, 'tenant_id' => $tenantId]);

        return match ($name) {
            'panorama_atendimentos'     => self::panorama($args, $tenantId),
            'alertas_de_acompanhamento' => self::alertas($tenantId),
            default                     => ['error' => "Ferramenta desconhecida: {$name}"],
        };
    }

    /** O tenant usa o módulo? (Noêmia não fala na reunião sem atendimentos recentes.) */
    public static function temAtendimentos(int $tenantId, int $dias = 180): bool
    {
        return DB::table('attendances')
            ->where('tenant_id', $tenantId)
            ->where('date', '>=', now()->subDays($dias)->toDateString())
            ->exists();
    }

    public static function faixaEtaria($birthDate, ?Carbon $em = null): string
    {
        return CaseAlertService::faixaEtaria($birthDate, $em);
    }

    private static function panorama(array $args, int $tenantId): array
    {
        $dias  = isset($args['periodo_dias']) ? max(30, min(365, (int) $args['periodo_dias'])) : 90;
        $desde = now()->subDays($dias)->toDateString();

        $atend = DB::table('attendances as a')
            ->join('beneficiaries as b', 'b.id', '=', 'a.beneficiary_id')
            ->where('a.tenant_id', $tenantId)
            ->where('b.tenant_id', $tenantId)
            ->where('a.date', '>=', $desde)
            ->get(['a.id', 'a.beneficiary_id', 'a.date', 'a.type', 'a.tipificacao_suas', 'a.gratuito', 'b.birth_date']);

        $total = $atend->count();

        // Só rótulos de chave conhecida: texto antigo digitado no campo nunca sai.
        $porTipificacao = $atend->groupBy(fn ($a) => CaseAlertService::tipificacao($a->tipificacao_suas))
            ->map->count()->sortDesc()->all();

        $porTipo = $atend->groupBy(fn ($a) => CaseAlertService::tipo($a->type))->map->count()->sortDesc()->all();

        $faixas = $atend->unique('beneficiary_id')
            ->groupBy(fn ($a) => self::faixaEtaria($a->birth_date))
            ->map->count()->all();

        $porMes = $atend->groupBy(fn ($a) => Carbon::parse($a->date)->format('m/Y'))->map->count()->all();

        $ativos = DB::table('beneficiaries')->where('tenant_id', $tenantId)->where('status', 'active');
        $ativosTotal = (clone $ativos)->count();
        $ativosAtendidos = (clone $ativos)->whereIn('id', $atend->pluck('beneficiary_id')->unique()->all())->count();

        $enc = DB::table('attendance_referrals')
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', now()->subDays($dias))
            ->get(['destino', 'retorno_em']);

        $porDestino = $enc->groupBy('destino')->map(fn ($g, $destino) => [
            'destino'      => AtendimentoCatalogo::encaminhamentoLabel((string) $destino),
            'total'        => $g->count(),
            'com_retorno'  => $g->whereNotNull('retorno_em')->count(),
            'aguardando'   => $g->whereNull('retorno_em')->count(),
        ])->sortByDesc('total')->values()->all();

        $complementos = DB::table('attendance_complements')
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', now()->subDays($dias))
            ->count();

        return [
            'success'                 => true,
            'periodo_dias'            => $dias,
            'atendimentos'            => $total,
            'beneficiarios_atendidos' => $atend->pluck('beneficiary_id')->unique()->count(),
            'beneficiarios_ativos'    => $ativosTotal,
            'ativos_sem_atendimento_no_periodo' => max(0, $ativosTotal - $ativosAtendidos),
            'por_tipificacao'         => $porTipificacao,
            'sem_tipificacao_pct'     => $total > 0 ? round(($porTipificacao['Sem tipificação'] ?? 0) / $total * 100, 1) : null,
            'por_tipo'                => $porTipo,
            'faixa_etaria_atendidos'  => $faixas,
            'por_mes'                 => $porMes,
            'gratuitos_pct'           => $total > 0 ? round($atend->where('gratuito', 1)->count() / $total * 100, 1) : null,
            'encaminhamentos'         => [
                'total'           => $enc->count(),
                'taxa_retorno_pct' => $enc->count() > 0 ? round($enc->whereNotNull('retorno_em')->count() / $enc->count() * 100, 1) : null,
                'por_destino'     => $porDestino,
            ],
            'complementos_registrados' => $complementos,
            'instrucao_llm' => 'Tipificacao segue a Resolucao CNAS 109/2009. Muito atendimento "Sem tipificacao" atrapalha relatorio ao CMAS/CMDCA e prestacao de contas: aponte se for relevante. Retorno de encaminhamento e o que fecha o fluxo da rede (referencia e contrarreferencia).',
        ];
    }

    private static function alertas(int $tenantId): array
    {
        $svc = app(CaseAlertService::class);
        $parados    = $svc->semAtendimento($tenantId);
        $semRetorno = $svc->encaminhamentosSemRetorno($tenantId);
        $semCt      = $svc->violacaoSemConselho($tenantId);

        return [
            'success' => true,
            'sem_atendimento_ha_mais_de_60_dias' => [
                'total'   => $parados->count(),
                'nunca_atendidos' => $parados->where('nunca_atendido', true)->count(),
                'codigos' => $parados->take(self::MAX_CODIGOS)->map(fn ($p) => $p['codigo'] . ' (' . $p['dias'] . ' dias)')->all(),
            ],
            'encaminhamento_sem_retorno_ha_mais_de_30_dias' => [
                'total'       => $semRetorno->count(),
                'por_destino' => $semRetorno->groupBy('destino_label')->map->count()->all(),
                'codigos'     => $semRetorno->take(self::MAX_CODIGOS)->map(fn ($r) => $r['codigo'] . ' → ' . $r['destino_label'] . ' (' . $r['dias'] . ' dias)')->all(),
            ],
            'crianca_ou_adolescente_violacao_sem_conselho_tutelar' => [
                'total'   => $semCt->count(),
                'codigos' => $semCt->take(self::MAX_CODIGOS)->map(fn ($c) => $c['codigo'] . ' · ' . $c['faixa'] . ' · ' . $c['tipificacao_label'])->all(),
                'criterio' => 'Atendimento de PAEFI, abordagem social ou acolhimento de crianca/adolescente nos ultimos 180 dias, sem nenhum encaminhamento ao Conselho Tutelar registrado nesse periodo.',
            ],
            'base_legal' => [
                'ECA art. 13: suspeita ou confirmacao de castigo fisico, tratamento cruel ou degradante e maus-tratos contra crianca ou adolescente deve ser obrigatoriamente comunicada ao Conselho Tutelar.',
                'Tipificacao Nacional (Res. CNAS 109/2009): PAEFI atende familias e individuos com direitos violados; o acompanhamento pede articulacao com a rede (referencia e contrarreferencia).',
            ],
            'instrucao_llm' => 'Os alertas sao indicios calculados pelo sistema, nao conclusoes. Para o alerta do Conselho Tutelar, oriente VERIFICAR se o caso ja chegou pelo Conselho ou ja e acompanhado por ele; se nao, comunicar (ECA art. 13). Cite no maximo 3 codigos na fala. Nunca peca nem tente deduzir o nome de alguem.',
        ];
    }
}

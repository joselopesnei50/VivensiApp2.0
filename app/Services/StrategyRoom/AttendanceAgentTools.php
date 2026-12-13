<?php

namespace App\Services\StrategyRoom;

use App\Models\Beneficiary;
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
    /** Atendimento sem retorno há mais que isto = acompanhamento parado. */
    public const DIAS_SEM_ATENDIMENTO = 60;

    /** Encaminhamento sem retorno registrado há mais que isto. */
    public const DIAS_SEM_RETORNO = 30;

    /** Janela em que se procura indício de violação de direitos. */
    public const DIAS_JANELA_VIOLACAO = 180;

    /** Máximo de códigos por alerta (o resto vai só na contagem). */
    public const MAX_CODIGOS = 5;

    /**
     * Tipificações que indicam violação de direitos ou rompimento de
     * vínculos: PAEFI (CREAS), abordagem social e acolhimento de crianças e
     * adolescentes. É indício, não confirmação — por isso o alerta pede para
     * verificar se o Conselho Tutelar já acompanha.
     */
    public const TIPIFICACOES_VIOLACAO = ['paefi', 'abordagem_social', 'acolhimento_institucional', 'familia_acolhedora'];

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
        if (!$birthDate) {
            return 'sem data de nascimento';
        }
        try {
            $idade = Carbon::parse($birthDate)->diffInYears($em ?? now());
        } catch (\Throwable) {
            return 'sem data de nascimento';
        }

        return match (true) {
            $idade < 12 => 'criança',
            $idade < 18 => 'adolescente',
            $idade < 60 => 'adulto',
            default     => 'pessoa idosa',
        };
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

        $porTipificacao = $atend->groupBy(fn ($a) => $a->tipificacao_suas
                ? (AtendimentoCatalogo::tipificacaoLabel($a->tipificacao_suas) ?? 'Outra')
                : 'Sem tipificação')
            ->map->count()->sortDesc()->all();

        $porTipo = $atend->groupBy(fn ($a) => $a->type ?: 'Sem tipo')->map->count()->sortDesc()->all();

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
        $hoje = now()->startOfDay();

        // Último atendimento de cada beneficiário ativo.
        $ativos = DB::table('beneficiaries as b')
            ->leftJoin('attendances as a', function ($j) {
                $j->on('a.beneficiary_id', '=', 'b.id')->on('a.tenant_id', '=', 'b.tenant_id');
            })
            ->where('b.tenant_id', $tenantId)
            ->where('b.status', 'active')
            ->groupBy('b.id', 'b.codigo_seq', 'b.created_at')
            ->select('b.id', 'b.codigo_seq', 'b.created_at', DB::raw('MAX(a.date) as ultimo'))
            ->get();

        $parados = $ativos->map(function ($r) use ($hoje) {
            $ref = $r->ultimo ? Carbon::parse($r->ultimo) : ($r->created_at ? Carbon::parse($r->created_at) : null);
            return $ref ? ['codigo' => Beneficiary::formatCodigo($r->codigo_seq), 'dias' => (int) $ref->startOfDay()->diffInDays($hoje), 'nunca_atendido' => !$r->ultimo] : null;
        })->filter(fn ($x) => $x && $x['dias'] > self::DIAS_SEM_ATENDIMENTO)->sortByDesc('dias')->values();

        // Encaminhamentos sem retorno (só o destino; nunca o detalhe digitado).
        $semRetorno = DB::table('attendance_referrals as r')
            ->join('beneficiaries as b', 'b.id', '=', 'r.beneficiary_id')
            ->where('r.tenant_id', $tenantId)
            ->where('b.tenant_id', $tenantId)
            ->whereNull('r.retorno_em')
            ->where('r.created_at', '<', $hoje->copy()->subDays(self::DIAS_SEM_RETORNO))
            ->orderBy('r.created_at')
            ->get(['b.codigo_seq', 'r.destino', 'r.created_at']);

        $semRetornoPorDestino = $semRetorno->groupBy('destino')
            ->mapWithKeys(fn ($g, $d) => [AtendimentoCatalogo::encaminhamentoLabel((string) $d) => $g->count()])->all();

        // Criança/adolescente com atendimento de violação de direitos e sem
        // encaminhamento ao Conselho Tutelar registrado na janela.
        $desde = $hoje->copy()->subDays(self::DIAS_JANELA_VIOLACAO)->toDateString();
        $casos = DB::table('attendances as a')
            ->join('beneficiaries as b', 'b.id', '=', 'a.beneficiary_id')
            ->where('a.tenant_id', $tenantId)
            ->where('b.tenant_id', $tenantId)
            ->whereIn('a.tipificacao_suas', self::TIPIFICACOES_VIOLACAO)
            ->where('a.date', '>=', $desde)
            ->whereNotNull('b.birth_date')
            ->groupBy('b.id', 'b.codigo_seq', 'b.birth_date')
            ->select('b.id', 'b.codigo_seq', 'b.birth_date', DB::raw('MIN(a.date) as primeiro'), DB::raw('MAX(a.tipificacao_suas) as tipificacao'))
            ->get()
            ->filter(fn ($c) => in_array(self::faixaEtaria($c->birth_date), ['criança', 'adolescente'], true));

        // Qualquer encaminhamento ao Conselho Tutelar na janela já conta como
        // comunicado (o caso pode até ter chegado pelo próprio Conselho).
        $comCt = $casos->isEmpty() ? [] : DB::table('attendance_referrals as r')
            ->join('attendances as a', 'a.id', '=', 'r.attendance_id')
            ->where('r.tenant_id', $tenantId)
            ->where('r.destino', 'conselho_tutelar')
            ->whereIn('r.beneficiary_id', $casos->pluck('id')->all())
            ->where('a.date', '>=', $desde)
            ->distinct()
            ->pluck('r.beneficiary_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $semCt = $casos->reject(fn ($c) => in_array((int) $c->id, $comCt, true))
            ->sortBy('primeiro')->values();

        return [
            'success' => true,
            'sem_atendimento_ha_mais_de_60_dias' => [
                'total'   => $parados->count(),
                'nunca_atendidos' => $parados->where('nunca_atendido', true)->count(),
                'codigos' => $parados->take(self::MAX_CODIGOS)->map(fn ($p) => $p['codigo'] . ' (' . $p['dias'] . ' dias)')->all(),
            ],
            'encaminhamento_sem_retorno_ha_mais_de_30_dias' => [
                'total'       => $semRetorno->count(),
                'por_destino' => $semRetornoPorDestino,
                'codigos'     => $semRetorno->take(self::MAX_CODIGOS)->map(fn ($r) => Beneficiary::formatCodigo($r->codigo_seq) . ' → '
                    . AtendimentoCatalogo::encaminhamentoLabel((string) $r->destino) . ' (' . (int) Carbon::parse($r->created_at)->startOfDay()->diffInDays($hoje) . ' dias)')->all(),
            ],
            'crianca_ou_adolescente_violacao_sem_conselho_tutelar' => [
                'total'   => $semCt->count(),
                'codigos' => $semCt->take(self::MAX_CODIGOS)->map(fn ($c) => Beneficiary::formatCodigo($c->codigo_seq) . ' · ' . self::faixaEtaria($c->birth_date)
                    . ' · ' . AtendimentoCatalogo::tipificacaoLabel($c->tipificacao))->all(),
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

<?php

namespace App\Services\StrategyRoom;

use App\Models\AiSocialPost;
use App\Models\Campaign;
use App\Models\LandingPage;
use App\Models\NgoDonor;
use App\Models\Raffle;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ferramentas da Cristiane (Marketing e Captação).
 *
 * Olha as ferramentas de captação do Vivensi (vaquinhas, rifas, páginas,
 * posts) e o comportamento dos doadores. Tudo agregado: nenhum nome,
 * e-mail, telefone ou documento de doador ou comprador sai daqui. Título de
 * vaquinha, rifa e página é conteúdo público da própria organização.
 */
class MarketingAgentTools
{
    public static function definitions(): array
    {
        $semParametros = ['type' => 'object', 'properties' => (object) []];

        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'vitrine_de_captacao',
                    'description' => 'Vaquinhas (meta x arrecadado), rifas (bilhetes pagos, receita, dias para o sorteio, visitas) e paginas de captacao (leads em 30/90 dias). So numeros e titulos publicos.',
                    'parameters' => $semParametros,
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'doadores_e_recorrencia',
                    'description' => 'Doacoes vinculadas a doadores nos ultimos 90 dias x 90 dias anteriores (quantidade, valor, ticket medio), doadores recorrentes, doadores esfriando e base cadastrada. Sem nome de doador.',
                    'parameters' => $semParametros,
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'conteudo_e_redes',
                    'description' => 'Posts nas redes pelo Vivensi: publicados, com falha, agendados, aguardando aprovacao, dias desde o ultimo post, posts criados com IA e contas conectadas.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'periodo_dias' => ['type' => 'integer', 'description' => 'Ultimos N dias. Default 30.'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'calendario_de_captacao',
                    'description' => 'Datas de mobilizacao e captacao do terceiro setor nos proximos dias (Dia de Doar, Natal, prazo de doacao aos Fundos da Infancia e do Idoso, Dia das Criancas etc.), com quantos dias faltam.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'dias' => ['type' => 'integer', 'description' => 'Janela em dias a partir de hoje. Default 75.'],
                        ],
                    ],
                ],
            ],
        ];
    }

    public static function execute(string $name, array $args, int $tenantId): array
    {
        Log::info('StrategyRoom/Marketing: tool executada', ['name' => $name, 'tenant_id' => $tenantId]);

        return match ($name) {
            'vitrine_de_captacao'    => self::vitrine($tenantId),
            'doadores_e_recorrencia' => self::doadores($tenantId),
            'conteudo_e_redes'       => self::conteudo($args, $tenantId),
            'calendario_de_captacao' => self::calendario($args),
            default                  => ['error' => "Ferramenta desconhecida: {$name}"],
        };
    }

    private static function titulo(?string $t): string
    {
        $t = trim((string) $t);
        return mb_strlen($t) > 60 ? mb_substr($t, 0, 60) . '…' : $t;
    }

    private static function vitrine(int $tenantId): array
    {
        $campanhas = Campaign::withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->get(['id', 'title', 'target_amount', 'current_amount', 'status', 'created_at']);

        $ativas = $campanhas->where('status', 'active')->sortByDesc('created_at')->take(5)->map(fn ($c) => [
            'titulo'        => self::titulo($c->title),
            'meta'          => round((float) $c->target_amount, 2),
            'arrecadado'    => round((float) $c->current_amount, 2),
            'pct_meta'      => (float) $c->target_amount > 0 ? round((float) $c->current_amount / (float) $c->target_amount * 100, 1) : null,
            'dias_no_ar'    => $c->created_at ? (int) $c->created_at->diffInDays(now()) : null,
        ])->values()->all();

        $rifas = Raffle::withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->get(['id', 'title', 'ticket_price', 'total_tickets', 'draw_date', 'status']);
        $rifaIds = $rifas->pluck('id')->all();
        $pagos = $rifaIds
            ? DB::table('raffle_tickets')->whereIn('raffle_id', $rifaIds)->where('status', 'paid')
                ->select('raffle_id', DB::raw('COUNT(*) as n'))->groupBy('raffle_id')->pluck('n', 'raffle_id')
            : collect();
        $visitas = $rifaIds
            ? DB::table('raffle_visits')->whereIn('raffle_id', $rifaIds)->where('created_at', '>=', now()->subDays(30))
                ->select('raffle_id', DB::raw('COUNT(*) as n'))->groupBy('raffle_id')->pluck('n', 'raffle_id')
            : collect();

        $rifasAtivas = $rifas->where('status', 'active')->take(5)->map(function ($r) use ($pagos, $visitas) {
            $vendidos = (int) ($pagos[$r->id] ?? 0);
            $draw     = $r->draw_date ? Carbon::parse($r->draw_date) : null;
            return [
                'titulo'             => self::titulo($r->title),
                'bilhetes_pagos'     => $vendidos,
                'bilhetes_total'     => (int) $r->total_tickets,
                'pct_vendido'        => (int) $r->total_tickets > 0 ? round($vendidos / (int) $r->total_tickets * 100, 1) : null,
                'receita'            => round($vendidos * (float) $r->ticket_price, 2),
                'dias_para_sorteio'  => $draw ? (int) now()->startOfDay()->diffInDays($draw->startOfDay(), false) : null,
                'visitas_30d'        => (int) ($visitas[$r->id] ?? 0),
            ];
        })->values()->all();

        $paginas = LandingPage::withoutGlobalScopes()->where('tenant_id', $tenantId)->get(['id', 'title', 'status']);
        $pageIds = $paginas->pluck('id')->all();
        $leads90 = $pageIds
            ? DB::table('landing_page_leads')->whereIn('landing_page_id', $pageIds)->where('created_at', '>=', now()->subDays(90))
                ->selectRaw('landing_page_id, COUNT(*) as n, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as n30', [now()->subDays(30)->toDateTimeString()])
                ->groupBy('landing_page_id')->get()->keyBy('landing_page_id')
            : collect();

        $topPaginas = $paginas->map(fn ($p) => [
            'titulo'   => self::titulo($p->title),
            'status'   => $p->status === 'published' ? 'publicada' : 'rascunho',
            'leads_90d' => (int) ($leads90[$p->id]->n ?? 0),
        ])->sortByDesc('leads_90d')->take(3)->values()->all();

        return [
            'success' => true,
            'vaquinhas' => [
                'ativas'      => $campanhas->where('status', 'active')->count(),
                'rascunhos'   => $campanhas->where('status', 'draft')->count(),
                'encerradas'  => $campanhas->where('status', 'closed')->count(),
                'ativas_detalhe' => $ativas,
                'obs' => 'O valor arrecadado da vaquinha e o que a organizacao informa na pagina.',
            ],
            'rifas' => [
                'ativas'    => $rifas->where('status', 'active')->count(),
                'pausadas'  => $rifas->where('status', 'paused')->count(),
                'encerradas' => $rifas->where('status', 'finished')->count(),
                'ativas_detalhe' => $rifasAtivas,
            ],
            'paginas' => [
                'publicadas' => $paginas->where('status', 'published')->count(),
                'rascunhos'  => $paginas->where('status', '!=', 'published')->count(),
                'leads_30d'  => (int) $leads90->sum('n30'),
                'leads_90d'  => (int) $leads90->sum('n'),
                'top'        => $topPaginas,
            ],
            'instrucao_llm' => 'Use estes numeros para dizer o que esta funcionando e o que esta parado. Vaquinha, rifa ou pagina sem movimento e sinal de divulgacao fraca.',
        ];
    }

    private static function doadores(int $tenantId): array
    {
        $base = fn () => Transaction::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('type', 'income')
            ->where('status', 'paid')
            ->whereNotNull('ngo_donor_id');

        $hoje   = now()->startOfDay();
        $ini90  = $hoje->copy()->subDays(90)->toDateString();
        $ini180 = $hoje->copy()->subDays(180)->toDateString();
        $ini365 = $hoje->copy()->subDays(365)->toDateString();

        $janela = function (string $de, ?string $ate) use ($base) {
            $q = $base()->where('date', '>=', $de);
            if ($ate) $q->where('date', '<', $ate);
            $row = $q->selectRaw('COUNT(*) as n, COUNT(DISTINCT ngo_donor_id) as doadores, COALESCE(SUM(amount),0) as total')->first();
            $n = (int) ($row->n ?? 0);
            return [
                'doacoes'      => $n,
                'doadores'     => (int) ($row->doadores ?? 0),
                'valor_total'  => round((float) ($row->total ?? 0), 2),
                'ticket_medio' => $n > 0 ? round((float) $row->total / $n, 2) : null,
            ];
        };

        $atual    = $janela($ini90, null);
        $anterior = $janela($ini180, $ini90);

        // Recorrentes: doaram em 3 ou mais meses diferentes nos últimos 6 meses.
        $porMes = $base()->where('date', '>=', $ini180)->get(['ngo_donor_id', 'date'])
            ->groupBy('ngo_donor_id')
            ->map(fn ($g) => $g->map(fn ($t) => Carbon::parse($t->date)->format('Y-m'))->unique()->count());
        $recorrentes = $porMes->filter(fn ($meses) => $meses >= 3)->count();

        // Esfriando: doaram entre 91 e 365 dias atrás e não doaram mais.
        $recentes = $base()->where('date', '>=', $ini90)->distinct()->pluck('ngo_donor_id');
        $esfriando = $base()->where('date', '>=', $ini365)->where('date', '<', $ini90)
            ->whereNotIn('ngo_donor_id', $recentes)->distinct()->count('ngo_donor_id');

        $cadastrados = NgoDonor::withoutGlobalScopes()->where('tenant_id', $tenantId)->count();
        $novos90     = NgoDonor::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('created_at', '>=', $hoje->copy()->subDays(90))->count();
        $comDoacao   = $base()->distinct()->count('ngo_donor_id');

        $variacao = $anterior['valor_total'] > 0
            ? round(($atual['valor_total'] - $anterior['valor_total']) / $anterior['valor_total'] * 100, 1)
            : null;

        return [
            'success' => true,
            'ultimos_90_dias'   => $atual,
            '90_dias_anteriores' => $anterior,
            'variacao_valor_pct' => $variacao,
            'doadores_recorrentes_6m' => $recorrentes,
            'doadores_esfriando' => $esfriando,
            'base' => [
                'doadores_cadastrados'   => $cadastrados,
                'novos_cadastros_90d'    => $novos90,
                'nunca_doaram_vinculado' => max(0, $cadastrados - $comDoacao),
            ],
            'instrucao_llm' => 'So conta doacao lancada no financeiro e vinculada a um doador (status pago). "Esfriando" = doou entre 3 e 12 meses atras e nao doou mais. Se tudo vier zero, a organizacao provavelmente nao vincula doacoes a doadores: diga isso e proponha comecar.',
        ];
    }

    private static function conteudo(array $args, int $tenantId): array
    {
        $dias  = isset($args['periodo_dias']) ? max(7, min(180, (int) $args['periodo_dias'])) : 30;
        $desde = now()->subDays($dias);

        $posts = ScheduledPost::withoutGlobalScopes()->where('tenant_id', $tenantId);

        $porStatus = (clone $posts)->where('created_at', '>=', $desde)
            ->select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status');

        $publicadosPeriodo = (clone $posts)->where('status', 'published')
            ->where('scheduled_at', '>=', $desde)->count();
        $ultimo = (clone $posts)->where('status', 'published')->max('scheduled_at');
        $futuros = (clone $posts)->where('status', 'scheduled')->where('scheduled_at', '>', now())->count();
        $porPlataforma = (clone $posts)->where('status', 'published')->where('scheduled_at', '>=', $desde)
            ->select('platform', DB::raw('COUNT(*) as n'))->groupBy('platform')->pluck('n', 'platform');

        return [
            'success'                 => true,
            'periodo_dias'            => $dias,
            'publicados_no_periodo'   => $publicadosPeriodo,
            'por_plataforma'          => $porPlataforma,
            'agendados_futuros'       => $futuros,
            'aguardando_aprovacao'    => (int) ($porStatus['pending_approval'] ?? 0),
            'falharam_no_periodo'     => (int) ($porStatus['failed'] ?? 0),
            'dias_desde_ultimo_post'  => $ultimo ? (int) Carbon::parse($ultimo)->diffInDays(now()) : null,
            'posts_criados_com_ia'    => AiSocialPost::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('created_at', '>=', $desde)->count(),
            'contas_conectadas'       => SocialAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('is_active', true)->count(),
            'instrucao_llm'           => 'Conta so posts feitos pelo Vivensi; a organizacao pode postar por fora. Sem conta conectada, os posts nao saem pelo Vivensi.',
        ];
    }

    /**
     * Datas de mobilização. Fixas, com regra (Dia das Mães, Dia de Doar) ou
     * móveis (Páscoa). Fonte: calendário oficial e campanhas nacionais.
     */
    public static function calendario(array $args, ?Carbon $hoje = null): array
    {
        $janela = isset($args['dias']) ? max(14, min(180, (int) $args['dias'])) : 75;
        $hoje   = ($hoje ?? now())->copy()->startOfDay();
        $fim    = $hoje->copy()->addDays($janela);

        $datas = [];
        foreach ([$hoje->year, $hoje->year + 1] as $ano) {
            foreach (self::datasDoAno($ano) as [$data, $nome, $gancho]) {
                if ($data->betweenIncluded($hoje, $fim)) {
                    $datas[] = [
                        'data'        => $data->format('d/m/Y'),
                        'faltam_dias' => (int) $hoje->diffInDays($data),
                        'data_marco'  => $nome,
                        'gancho'      => $gancho,
                    ];
                }
            }
        }
        usort($datas, fn ($a, $b) => $a['faltam_dias'] <=> $b['faltam_dias']);

        return [
            'success'       => true,
            'hoje'          => $hoje->format('d/m/Y'),
            'janela_dias'   => $janela,
            'datas'         => $datas,
            'instrucao_llm' => 'Proponha campanha so para data que combine com a causa da organizacao. Campanha boa comeca de 3 a 4 semanas antes da data.',
        ];
    }

    /** @return array<int, array{0: Carbon, 1: string, 2: string}> */
    private static function datasDoAno(int $ano): array
    {
        $d = fn (int $m, int $dia) => Carbon::create($ano, $m, $dia)->startOfDay();
        // n-ésimo dia da semana do mês (0 = domingo).
        $nth = function (int $m, int $dow, int $n) use ($ano) {
            $c = Carbon::create($ano, $m, 1)->startOfDay();
            while ($c->dayOfWeek !== $dow) $c->addDay();
            return $c->addWeeks($n - 1);
        };

        // Dia de Doar (Giving Tuesday): terça depois da 4ª quinta de novembro.
        $diaDeDoar = $nth(11, Carbon::THURSDAY, 4)->addDays(5);

        return [
            [self::pascoa($ano), 'Páscoa', 'campanhas de alimentos e chocolates'],
            [$d(3, 8), 'Dia Internacional da Mulher', 'causas de mulheres e meninas'],
            [$nth(5, Carbon::SUNDAY, 2), 'Dia das Mães', 'campanhas afetivas e de família'],
            [$d(5, 18), 'Dia Nacional de Combate ao Abuso e à Exploração Sexual de Crianças e Adolescentes', 'proteção da infância'],
            [$d(6, 5), 'Dia Mundial do Meio Ambiente', 'causas ambientais'],
            [$d(6, 12), 'Dia Mundial contra o Trabalho Infantil', 'proteção da infância'],
            [$d(7, 13), 'Aniversário do ECA', 'direitos da criança e do adolescente'],
            [$nth(8, Carbon::SUNDAY, 2), 'Dia dos Pais', 'campanhas afetivas e de família'],
            [$d(8, 28), 'Dia Nacional do Voluntariado', 'recrutar voluntários e agradecer'],
            [$d(9, 5), 'Dia Internacional da Caridade', 'campanha de doação geral'],
            [$d(9, 21), 'Dia Nacional de Luta da Pessoa com Deficiência', 'inclusão e acessibilidade'],
            [$d(10, 1), 'Dia Internacional da Pessoa Idosa', 'causas da pessoa idosa'],
            [$d(10, 12), 'Dia das Crianças', 'arrecadação de brinquedos e apadrinhamento'],
            [$d(11, 20), 'Dia da Consciência Negra', 'equidade racial'],
            [$diaDeDoar, 'Dia de Doar (Giving Tuesday)', 'maior dia de doação do ano no terceiro setor'],
            [$d(12, 25), 'Natal', 'campanhas de fim de ano, cestas e presentes'],
            [$d(12, 31), 'Prazo para doar aos Fundos da Infância e do Idoso com dedução no IR', 'pessoas físicas podem destinar parte do IR devido'],
        ];
    }

    /** Domingo de Páscoa (algoritmo de Meeus/Jones/Butcher, calendário gregoriano). */
    public static function pascoa(int $ano): Carbon
    {
        $a = $ano % 19;
        $b = intdiv($ano, 100);
        $c = $ano % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($ano, $mes, $dia)->startOfDay();
    }
}

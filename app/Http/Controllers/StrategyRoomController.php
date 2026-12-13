<?php

namespace App\Http\Controllers;

use App\Enums\StrategyRoomMode;
use App\Jobs\AnswerStrategyQuestionJob;
use App\Jobs\FinishStrategyDebateJob;
use App\Jobs\SendStrategyMinutesJob;
use App\Services\StrategyRoom\StrategyMinutesService;
use App\Jobs\RunStrategyDebateJob;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Services\KanbanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sala de Estrategia — Fase 2. UI premium.
 *
 * Rotas:
 *   GET  /strategy-room                     → index (diretoria + sessoes)
 *   GET  /strategy-room/{session}           → detalhe (timeline das falas)
 *   GET  /strategy-room/{session}/status    → JSON pra polling AJAX
 *   POST /strategy-room                     → dispara novo debate em queue (com pauta opcional)
 *   POST /strategy-room/{session}/ask       → pergunta do gestor a um membro da diretoria
 *   POST /strategy-room/{session}/actions/{i} → aprova (vira card) ou descarta uma ação proposta
 *
 * Feature flag: config('strategy_room.enabled'). Se off, 404.
 */
class StrategyRoomController extends Controller
{
    private function ensureEnabled(): void
    {
        if (!config('strategy_room.enabled')) {
            abort(404);
        }
    }

    /**
     * Casting da diretoria virtual. Metadata visual + narrativa dos 5 agentes.
     * Nomes aprovados pelo usuario:
     *   Bruce (Estrategista-Chefe · CEO)
     *   Olga (Financeira · CFO)
     *   Maria (Inteligencia · Pesquisadora)
     *   Time Vibra (Mobilizacao · CMO — o "time")
     *   Sofia (Programas · COO — Fase 4)
     *
     * No modo Negocio (MEI/autonomo/PJ) mesmas personas, papeis adaptados:
     * Maria vira mapa de mercado (clientes/recibos/prospeccao) e Sofia vira
     * diretora de operacoes (teto MEI/NFS-e/tarefas).
     */
    public static function agentsMeta(string $mode = StrategyRoomMode::Institucional): array
    {
        $meta = [
            'estrategista_chefe' => [
                'name'      => 'Bruce',
                'role'      => 'Estrategista-Chefe',
                'sub_role'  => 'CEO · Moderador',
                'bio'       => 'Responde à sua pauta, propõe até três ações com prazo e conversa com você. Nunca recebe dado bruto — só as falas da equipe.',
                'icon'      => 'fa-chess-king',
                // Identidade BruceIA: laranja da marca e o ícone oficial.
                'color'     => '#ea580c',
                'from'      => '#FF7A1A',
                'to'        => '#ea580c',
                'initials'  => 'B',
                'img'       => '/img/bruce/bruceia-icone-256.png',
                'ordem'     => 5,
            ],
            'financeiro' => [
                'name'      => 'Olga',
                'role'      => 'Guardiã do Caixa',
                'sub_role'  => 'CFO',
                'bio'       => 'Analisa saldo, receita, despesa e score por projeto. Nunca projeta cenário com número que não veio do painel.',
                'icon'      => 'fa-coins',
                'color'     => '#10b981',
                'from'      => '#34d399',
                'to'        => '#059669',
                'initials'  => 'O',
                'ordem'     => 1,
            ],
            'inteligencia' => [
                'name'      => 'Maria',
                'role'      => 'Pesquisadora',
                'sub_role'  => 'Mapa de Oportunidades',
                'bio'       => 'Cruza pipeline de projetos com editais cadastrados. Nunca cita edital que não veio do sistema.',
                'icon'      => 'fa-magnifying-glass-chart',
                'color'     => '#3b82f6',
                'from'      => '#60a5fa',
                'to'        => '#2563eb',
                'initials'  => 'M',
                'ordem'     => 2,
            ],
            'mobilizacao' => [
                'name'      => 'Time Vibra',
                'role'      => 'Canais e Mobilização',
                'sub_role'  => 'CMO',
                'bio'       => 'Mede uso dos canais (WhatsApp, e-mail) e saúde da base de contatos. Sempre agregado, nunca PII individual.',
                'icon'      => 'fa-bullhorn',
                'color'     => '#f59e0b',
                'from'      => '#fbbf24',
                'to'        => '#d97706',
                'initials'  => 'V',
                'ordem'     => 3,
            ],
            'programas' => [
                'name'      => 'Sofia',
                'role'      => 'Diretora de Programas',
                'sub_role'  => 'COO',
                'bio'       => 'Acompanha frequência, risco de evasão dos beneficiários e execução de tarefas. Só contagens agregadas, nunca nome de beneficiário.',
                'icon'      => 'fa-hands-holding-child',
                'color'     => '#ec4899',
                'from'      => '#f472b6',
                'to'        => '#db2777',
                'initials'  => 'S',
                'ordem'     => 4,
            ],
            'marketing' => [
                'name'      => 'Cristiane',
                'role'      => 'Marketing e Captação',
                'sub_role'  => 'Campanhas',
                'bio'       => 'Desenha a próxima campanha de arrecadação com vaquinha, rifa, página e posts do Vivensi, olhando doadores e o calendário. Nunca vê nome de doador.',
                'icon'      => 'fa-wand-magic-sparkles',
                'color'     => '#8b5cf6',
                'from'      => '#a78bfa',
                'to'        => '#7c3aed',
                'initials'  => 'C',
                'ordem'     => 6,
            ],
            'atendimentos' => [
                'name'      => 'Noêmia',
                'role'      => 'Atendimentos',
                'sub_role'  => 'SUAS · SUS · ECA',
                'bio'       => 'Lê tipificação, encaminhamentos e retornos dos atendimentos e aponta o próximo passo por caso. Só vê o código do beneficiário, nunca o nome.',
                'icon'      => 'fa-hand-holding-heart',
                'color'     => '#0d9488',
                'from'      => '#2dd4bf',
                'to'        => '#0f766e',
                'initials'  => 'N',
                'ordem'     => 7,
            ],
        ];

        if ($mode === StrategyRoomMode::Negocio) {
            // Cristiane e Noêmia só sentam à mesa no modo institucional.
            $meta = array_intersect_key($meta, array_flip(array_merge(\App\Services\StrategyRoom\StrategyLabels::team($mode), ['estrategista_chefe'])));

            $meta['financeiro']['bio'] = 'Analisa saldo, faturamento e despesas do negócio. Nunca projeta cenário com número que não veio do painel.';

            $meta['inteligencia']['sub_role'] = 'Mapa de Mercado';
            $meta['inteligencia']['bio']      = 'Cruza carteira de clientes, recibos emitidos e prospecção. Nunca cita cliente ou lead que não veio do sistema.';

            $meta['mobilizacao']['bio'] = 'Mede uso dos canais (WhatsApp, e-mail) e saúde da base de clientes e contatos. Sempre agregado, nunca PII individual.';

            $meta['programas']['role'] = 'Diretora de Operações';
            $meta['programas']['bio']  = 'Acompanha o teto anual do MEI, notas fiscais pendentes e execução de tarefas. Só números agregados do painel.';
            $meta['programas']['icon'] = 'fa-gauge-high';
        }

        return $meta;
    }

    public function index(Request $request)
    {
        $this->ensureEnabled();

        StrategySession::healStaleForTenant((int) auth()->user()->tenant_id);

        $sessions = StrategySession::where('tenant_id', auth()->user()->tenant_id)
            ->withCount('messages')
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        $mode   = auth()->user()->tenant?->strategyRoomMode() ?? StrategyRoomMode::Institucional;
        $agents = collect(self::agentsMeta($mode))->sortBy('ordem')->values()->all();

        $tenantModel = Tenant::find((int) auth()->user()->tenant_id);
        $ataPara     = $tenantModel ? app(StrategyMinutesService::class)->recipients($tenantModel) : [];
        $canConfig   = in_array(auth()->user()->role, ['ngo', 'manager', 'super_admin'], true);

        // Resumo de cada reunião para a lista e os cartões do topo.
        $rows = $sessions->map(function (StrategySession $s) {
            $acoes = is_array($s->proposed_action['acoes'] ?? null) ? $s->proposed_action['acoes'] : [];
            if (!$acoes && !empty($s->proposed_action['titulo'])) {
                $acoes = [['status' => $s->kanban_card_id ? 'aprovada' : 'proposta']];
            }
            $st = collect($acoes)->countBy(fn ($a) => $a['status'] ?? 'proposta');
            $pend = (int) ($st['proposta'] ?? 0);

            $badge = match (true) {
                $s->status === 'em_andamento'                 => 'andamento',
                $pend > 0                                     => 'decidir',
                !$acoes && $s->messages_count > 0             => 'sem_sintese',
                default                                       => 'concluida',
            };

            return [
                'session'    => $s,
                'titulo'     => $s->agenda ?: match ($s->trigger_type) {
                    'auto_health_drop'   => 'Queda na nota de um projeto',
                    'auto_donor_decline' => 'Doadores em declínio',
                    'mensal'             => 'Reunião mensal',
                    default              => 'Diagnóstico geral',
                },
                'origem'     => match ($s->trigger_type) {
                    'manual_ui'                               => 'Painel',
                    'mensal'                                  => 'Mensal',
                    'auto_health_drop', 'auto_donor_decline'  => 'Automática',
                    default                                   => 'Sistema',
                },
                'automatica' => in_array($s->trigger_type, ['mensal', 'auto_health_drop', 'auto_donor_decline'], true),
                'acoes'      => count($acoes),
                'aprovadas'  => (int) ($st['aprovada'] ?? 0),
                'descartadas'=> (int) ($st['descartada'] ?? 0),
                'pendentes'  => $pend,
                'badge'      => $badge,
            ];
        });

        $pendentesTotal = $rows->sum('pendentes');
        $pendenteRow    = $rows->firstWhere('pendentes', '>', 0);
        $ultimaAta      = $sessions->whereNotNull('ata_sent_at')->sortByDesc('ata_sent_at')->first();
        $proximaMensal  = ($tenantModel && $tenantModel->strategy_monthly_enabled) ? self::nextMonthlyDate((int) $tenantModel->id) : null;

        return view('strategy-room.index', compact(
            'sessions', 'agents', 'mode', 'tenantModel', 'ataPara', 'canConfig',
            'rows', 'pendentesTotal', 'pendenteRow', 'ultimaAta', 'proximaMensal'
        ));
    }

    /**
     * Próxima reunião mensal: 1ª segunda-feira deste mês se ainda não
     * aconteceu; senão, a do mês que vem.
     */
    public static function nextMonthlyDate(int $tenantId): \Carbon\Carbon
    {
        $primeira = fn (\Carbon\Carbon $mes) => $mes->copy()->startOfMonth()->modify('first monday of this month')->startOfDay();

        $deste = $primeira(now());
        $jaTeve = StrategySession::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('trigger_type', 'mensal')
            ->where('created_at', '>=', now()->startOfMonth())
            ->exists();

        // Hoje é a 1ª segunda? Só conta se o agendador (07:53) ainda não passou.
        $aindaVem = $deste->gt(today()) || ($deste->isToday() && now()->format('H:i') < self::MONTHLY_TIME);
        if ($aindaVem && !$jaTeve) {
            return $deste;
        }

        return $primeira(now()->addMonthNoOverflow()->startOfMonth());
    }

    public function show(Request $request, StrategySession $session)
    {
        $this->ensureEnabled();

        // Isolamento manual (paranoia) — BelongsToTenant ja aplica global scope,
        // mas confirma explicitamente.
        if ((int) $session->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(403);
        }

        $session->healIfStale();

        $messages = StrategyMessage::where('strategy_session_id', $session->id)
            ->orderBy('created_at', 'asc')
            ->get();

        $mode   = auth()->user()->tenant?->strategyRoomMode() ?? StrategyRoomMode::Institucional;
        $agents = self::agentsMeta($mode);

        return view('strategy-room.show', compact('session', 'messages', 'agents'));
    }

    /**
     * Endpoint JSON pra polling AJAX. Substitui o antigo <meta http-equiv=refresh>
     * que reloadava a pagina inteira (efeito colateral: menu piscava a cada 5s).
     */
    public function status(Request $request, StrategySession $session): JsonResponse
    {
        $this->ensureEnabled();

        if ((int) $session->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(403);
        }

        $session->healIfStale();

        return response()->json([
            'session_id'     => $session->id,
            'status'         => $session->status,
            'messages_count' => $session->messages()->count(),
            'is_running'     => $session->status === 'em_andamento',
        ]);
    }

    /** Horário da reunião mensal automática (igual ao agendador em Console\\Kernel). */
    public const MONTHLY_TIME = '07:53';

    /** Máximo de perguntas do gestor por reunião (custo de IA). */
    public const MAX_QUESTIONS_PER_SESSION = 10;

    /** Quem pode receber pergunta do gestor. */
    public const ASKABLE = ['financeiro', 'inteligencia', 'mobilizacao', 'programas', 'marketing', 'atendimentos', 'estrategista_chefe'];

    public function store(Request $request)
    {
        $this->ensureEnabled();

        $tenantId = (int) auth()->user()->tenant_id;
        if (!$tenantId) abort(403);

        $data = $request->validate([
            'agenda' => ['nullable', 'string', 'max:500'],
        ], [
            'agenda.max' => 'A pauta pode ter até 500 caracteres.',
        ]);
        $agenda = trim((string) ($data['agenda'] ?? ''));

        // Cota diaria por tenant (Fase 3) — protege custo de API.
        $quota = (int) config('strategy_room.daily_quota', 10);
        if ($quota > 0) {
            $hoje = StrategySession::where('tenant_id', $tenantId)
                ->whereDate('created_at', today())
                ->count();
            if ($hoje >= $quota) {
                return redirect()
                    ->route('strategy-room.index')
                    ->with('error', "Cota diária de reuniões atingida ({$quota}/dia). A diretoria volta amanhã — ou revise as reuniões de hoje abaixo.");
            }
        }

        // Cria a sessao vazia agora pra ter o ID pra redirecionar.
        $session = StrategySession::create([
            'tenant_id'    => $tenantId,
            'trigger_type' => 'manual_ui',
            'agenda'       => $agenda !== '' ? $agenda : null,
            'status'       => 'em_andamento',
        ]);

        RunStrategyDebateJob::dispatch($tenantId, $session->id);

        return redirect()
            ->route('strategy-room.show', $session->id)
            ->with('success', 'Reunião estratégica iniciada. A página atualiza sozinha assim que a diretoria concluir (leva alguns minutos).');
    }

    /**
     * Pergunta do gestor a um membro da diretoria, depois da reunião.
     * Grava a pergunta como fala do "gestor" e responde em fila; a tela faz
     * polling igual ao da reunião.
     */
    public function ask(Request $request, StrategySession $session)
    {
        $this->ensureEnabled();

        if ((int) $session->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(403);
        }

        $data = $request->validate([
            'agent'    => ['required', 'in:' . implode(',', array_intersect(self::ASKABLE, array_keys(self::agentsMeta(
                auth()->user()->tenant?->strategyRoomMode() ?? StrategyRoomMode::Institucional
            ))))],
            'question' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'question.required' => 'Escreva a sua pergunta.',
            'question.max'      => 'A pergunta pode ter até 500 caracteres.',
        ]);

        $session->healIfStale();
        if ($session->status !== 'concluida') {
            return back()->with('error', 'A diretoria ainda está falando. Espere terminar para perguntar.');
        }

        $feitas = StrategyMessage::where('strategy_session_id', $session->id)
            ->where('agent', 'gestor')->count();
        if ($feitas >= self::MAX_QUESTIONS_PER_SESSION) {
            return back()->with('error', 'Esta reunião já recebeu ' . self::MAX_QUESTIONS_PER_SESSION . ' perguntas. Convoque uma nova reunião com essa pauta.');
        }

        StrategyMessage::create([
            'tenant_id'           => (int) $session->tenant_id,
            'strategy_session_id' => $session->id,
            'agent'               => 'gestor',
            'content'             => trim($data['question']),
            'facts_used'          => ['para:' . $data['agent']],
            'confidence'          => 'alta',
        ]);

        $session->update(['status' => 'em_andamento']);

        AnswerStrategyQuestionJob::dispatch((int) $session->tenant_id, $session->id, $data['agent'], trim($data['question']));

        return redirect()->to(route('strategy-room.show', $session->id) . '#sr-fim');
    }

    /** Baixa a ata da reunião em PDF. */
    public function minutesPdf(StrategySession $session, StrategyMinutesService $minutes)
    {
        $this->ensureEnabled();
        if ((int) $session->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(403);
        }

        return response($minutes->pdf($session), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . StrategyMinutesService::filename($session) . '"',
        ]);
    }

    /** Envia (de novo) a ata por e-mail, já com as decisões tomadas. */
    public function sendMinutes(StrategySession $session, StrategyMinutesService $minutes)
    {
        $this->ensureEnabled();
        if ((int) $session->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(403);
        }

        $temSintese = StrategyMessage::where('strategy_session_id', $session->id)
            ->where('agent', 'estrategista_chefe')->exists();
        if (!$temSintese) {
            return back()->with('error', 'A ata só pode ser enviada depois da síntese do Bruce.');
        }

        $to = $minutes->recipients(Tenant::findOrFail((int) $session->tenant_id));
        if (!$to) {
            return back()->with('error', 'Cadastre ao menos um e-mail para receber as atas, na Sala de Estratégia.');
        }

        SendStrategyMinutesJob::dispatch($session->id);

        return back()->with('success', 'Ata enviada para ' . implode(', ', $to) . '.');
    }

    /** Destinatários das atas e reunião mensal automática. */
    public function saveSettings(Request $request)
    {
        $this->ensureEnabled();

        // Só quem administra a organização muda destinatários e agenda.
        if (!in_array(auth()->user()->role, ['ngo', 'manager', 'super_admin'], true)) {
            abort(403);
        }

        $tenant = Tenant::findOrFail((int) auth()->user()->tenant_id);

        $data = $request->validate([
            'ata_emails'      => ['nullable', 'string', 'max:2000'],
            'monthly_enabled' => ['nullable', 'boolean'],
            'monthly_agenda'  => ['nullable', 'string', 'max:500'],
        ]);

        $brutos  = preg_split('/[\s,;]+/u', (string) ($data['ata_emails'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $validos = StrategyMinutesService::cleanEmails($brutos);
        $invalidos = collect($brutos)->map(fn ($e) => mb_strtolower(trim($e)))
            ->reject(fn ($e) => in_array($e, $validos, true))->values();

        $tenant->update([
            'strategy_ata_emails'      => $validos ?: null,
            'strategy_monthly_enabled' => (bool) ($data['monthly_enabled'] ?? false),
            'strategy_monthly_agenda'  => trim((string) ($data['monthly_agenda'] ?? '')) ?: null,
        ]);

        $msg = 'Configurações da Sala salvas.';
        if ($invalidos->isNotEmpty()) {
            $msg .= ' Ignoramos: ' . $invalidos->take(5)->implode(', ') . ' (e-mail inválido ou acima do limite de ' . StrategyMinutesService::MAX_RECIPIENTS . ').';
        }

        return redirect()->to(route('strategy-room.index') . '#sr-config')->with('success', $msg);
    }

    /**
     * "Pedir a síntese de novo": quando a reunião terminou com as falas mas
     * sem a síntese do Bruce (falha ou tempo esgotado na IA).
     */
    public function resynthesize(StrategySession $session)
    {
        $this->ensureEnabled();

        if ((int) $session->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(403);
        }

        $session->healIfStale();
        if ($session->status !== 'concluida') {
            return back()->with('error', 'A diretoria ainda está em reunião. Aguarde terminar.');
        }

        $msgs = StrategyMessage::where('strategy_session_id', $session->id)->get(['agent', 'facts_used']);
        if ($msgs->contains('agent', 'estrategista_chefe')) {
            return back()->with('success', 'O Bruce já fez a síntese desta reunião.');
        }
        $falaram = $msgs->whereIn('agent', \App\Services\StrategyRoom\StrategyLabels::TEAM)
            ->pluck('agent')->unique()->values()->all();
        if (!$falaram) {
            return back()->with('error', 'Esta reunião não tem falas para resumir. Convoque uma nova.');
        }

        // Se o debate já aconteceu, não repete: só a síntese.
        $jaDebateu = $msgs->contains(fn ($m) => collect((array) $m->facts_used)
            ->contains(fn ($f) => is_string($f) && str_starts_with($f, 'reacao:')));

        $session->update(['status' => 'em_andamento']);
        FinishStrategyDebateJob::dispatch((int) $session->tenant_id, $session->id, $falaram, !$jaDebateu);

        return redirect()->route('strategy-room.show', $session->id)
            ->with('success', 'Pedimos a síntese ao Bruce de novo. A página atualiza sozinha.');
    }

    /**
     * Decisão do gestor sobre uma das ações propostas pelo Bruce:
     * aprovar (com título e prazo ajustáveis → card no Kanban) ou descartar.
     */
    public function decideAction(Request $request, StrategySession $session, int $index, KanbanService $kanban)
    {
        $this->ensureEnabled();

        if ((int) $session->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(403);
        }

        $data = $request->validate([
            'decision'   => ['required', 'in:aprovar,descartar'],
            'titulo'     => ['nullable', 'string', 'max:120'],
            'prazo_dias' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $proposed = is_array($session->proposed_action) ? $session->proposed_action : [];
        $acoes    = is_array($proposed['acoes'] ?? null) ? $proposed['acoes'] : [];
        if (!isset($acoes[$index]) || !is_array($acoes[$index])) {
            abort(404);
        }

        $acao = $acoes[$index];
        if (($acao['status'] ?? 'proposta') !== 'proposta') {
            return back()->with('success', 'Essa ação já foi decidida.');
        }

        if ($data['decision'] === 'descartar') {
            $acoes[$index]['status'] = 'descartada';
            $proposed['acoes'] = $acoes;
            $session->update(['proposed_action' => $proposed]);

            return redirect()->to(route('strategy-room.show', $session->id) . '#sr-decisao')
                ->with('success', 'Ação descartada.');
        }

        $titulo = trim((string) ($data['titulo'] ?? '')) ?: (string) $acao['titulo'];
        $prazo  = (int) ($data['prazo_dias'] ?? 0) ?: (int) ($acao['prazo_dias'] ?? 14);

        $tenant = Tenant::findOrFail((int) $session->tenant_id);
        $board  = $kanban->ensureDefaultBoard($tenant, auth()->user());
        $column = $board->columns()->orderBy('position')->firstOrFail();

        $descricao = trim((string) ($acao['descricao'] ?? ''));
        $descricao .= ($descricao !== '' ? "\n\n" : '')
            . "— Decisão da Sala de Estratégia (reunião #{$session->id}): "
            . route('strategy-room.show', $session->id);

        $card = $kanban->createCard($column, [
            'title'       => mb_substr($titulo, 0, 120),
            'description' => mb_substr($descricao, 0, 2000),
            'due_date'    => now()->addDays($prazo)->toDateString(),
            'meta'        => [
                'source'              => 'strategy_room',
                'strategy_session_id' => $session->id,
                'strategy_action'     => $index,
            ],
        ], auth()->user());

        $acoes[$index] = array_merge($acao, [
            'titulo'     => mb_substr($titulo, 0, 120),
            'prazo_dias' => $prazo,
            'status'     => 'aprovada',
            'card_id'    => $card->id,
        ]);
        $proposed['acoes'] = $acoes;

        $update = ['proposed_action' => $proposed];
        if (!$session->kanban_card_id) {
            $update['kanban_card_id'] = $card->id;
        }
        $session->update($update);

        return redirect()->to(route('strategy-room.show', $session->id) . '#sr-decisao')
            ->with('success', "Ação aprovada: \"{$card->title}\" está no Kanban com prazo de {$prazo} dias.");
    }

    /**
     * Fase 3 — transforma a decisao do Chefe em card no Kanban Geral.
     * 1 card por sessao: se ja existe, so redireciona pro board.
     */
    public function createTask(Request $request, StrategySession $session, KanbanService $kanban)
    {
        $this->ensureEnabled();

        if ((int) $session->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(403);
        }

        if ($session->status !== 'concluida') {
            return back()->with('error', 'A reunião ainda não terminou — aguarde a síntese do Bruce.');
        }

        if ($session->kanban_card_id && $session->kanbanCard) {
            return redirect()
                ->route('manager.kanban.index')
                ->with('success', "A tarefa da reunião #{$session->id} já está no Kanban.");
        }

        $action = is_array($session->proposed_action) ? $session->proposed_action : [];
        $titulo = trim((string) ($action['titulo'] ?? ''));

        // Fallback pra sessoes anteriores a Fase 3 (sem proposed_action):
        // usa a primeira frase da fala do Chefe.
        if ($titulo === '') {
            $chefe = $session->messages()->where('agent', 'estrategista_chefe')->latest()->first();
            if (!$chefe) {
                return back()->with('error', 'Esta reunião não tem síntese do Bruce — não há decisão pra virar tarefa.');
            }
            $titulo = mb_substr(preg_split('/(?<=[.!?])\s+/u', $chefe->content, 2)[0] ?? $chefe->content, 0, 120);
            $action['descricao'] = $chefe->content;
        }

        $tenant = Tenant::findOrFail((int) $session->tenant_id);
        $board  = $kanban->ensureDefaultBoard($tenant, auth()->user());
        $column = $board->columns()->orderBy('position')->firstOrFail();

        $descricao = trim((string) ($action['descricao'] ?? ''));
        $descricao .= ($descricao !== '' ? "\n\n" : '')
            . "— Decisão da Sala de Estratégia (reunião #{$session->id}): "
            . route('strategy-room.show', $session->id);

        $card = $kanban->createCard($column, [
            'title'       => $titulo,
            'description' => mb_substr($descricao, 0, 2000),
            'meta'        => [
                'source'              => 'strategy_room',
                'strategy_session_id' => $session->id,
            ],
        ], auth()->user());

        $session->update(['kanban_card_id' => $card->id]);

        return redirect()
            ->route('manager.kanban.index')
            ->with('success', "Tarefa criada no Kanban a partir da reunião #{$session->id}.");
    }
}

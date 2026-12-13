@extends('layouts.app')

@section('content')
@php
    $inProgress = $session->status === 'em_andamento';

    // Pergunta do gestor aguardando resposta: última fala é dele e a sessão
    // voltou para "em andamento".
    $lastMsg    = $messages->last();
    $pendingFor = null;
    if ($inProgress && $lastMsg && $lastMsg->agent === 'gestor') {
        foreach ((array) $lastMsg->facts_used as $f) {
            if (is_string($f) && str_starts_with($f, 'para:')) { $pendingFor = substr($f, 5); }
        }
    }
    $questionsAsked = $messages->where('agent', 'gestor')->count();

    // Seletor de "para quem" começa em quem recebeu a última pergunta.
    $lastAsked = 'estrategista_chefe';
    foreach ($messages->where('agent', 'gestor') as $gq) {
        foreach ((array) $gq->facts_used as $f) {
            if (is_string($f) && str_starts_with($f, 'para:')) { $lastAsked = substr($f, 5); }
        }
    }

    // Reunião (falas até a primeira pergunta) x conversa depois dela.
    $firstQ = $messages->firstWhere('agent', 'gestor');
    $debateMessages = $firstQ ? $messages->filter(fn ($m) => $m->id < $firstQ->id)->values() : $messages;
    $chatMessages   = $firstQ ? $messages->filter(fn ($m) => $m->id >= $firstQ->id)->values() : collect();

    // Metadata dos agentes vem do controller. Adiciona fallback pra chaves
    // desconhecidas (ex: se algum agente novo aparecer no futuro).
    $agentFallback = [
        'name' => 'Agente', 'role' => 'Diretoria', 'sub_role' => '',
        'bio' => '', 'icon' => 'fa-comment', 'color' => '#64748b',
        'from' => '#94a3b8', 'to' => '#475569', 'initials' => '?',
    ];

    $confMeta = [
        'alta'  => ['label' => 'Confiança alta',  'bg' => '#ecfdf5', 'fg' => '#065f46', 'border' => '#a7f3d0', 'icon' => 'fa-circle-check'],
        'media' => ['label' => 'Confiança média', 'bg' => '#fffbeb', 'fg' => '#92400e', 'border' => '#fde68a', 'icon' => 'fa-circle-exclamation'],
        'baixa' => ['label' => 'Confiança baixa', 'bg' => '#fef2f2', 'fg' => '#991b1b', 'border' => '#fecaca', 'icon' => 'fa-triangle-exclamation'],
    ];

    // Ordem esperada de aparecimento — pra render em fila mesmo se as mensagens
    // chegarem fora de ordem por qualquer motivo.
    // Só quem senta à mesa neste modo (Cristiane e Noêmia não existem no modo negócio).
    $agentOrder = [];
    foreach (array_merge(\App\Services\StrategyRoom\StrategyLabels::TEAM, ['estrategista_chefe']) as $i => $k) {
        if (isset($agents[$k])) $agentOrder[$k] = $i + 1;
    }
@endphp

<style>
    .sr-codigo { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; color: #0f766e; text-decoration: underline dotted; }
    .sr-show-hero {
        position: relative;
        background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%);
        border-radius: 24px;
        padding: 32px 36px;
        color: white;
        overflow: hidden;
        margin-bottom: 32px;
        box-shadow: 0 24px 60px rgba(15,23,42,0.25);
    }
    .sr-show-hero::before {
        content: ""; position: absolute; top: -80px; right: -60px;
        width: 260px; height: 260px; border-radius: 50%;
        background: rgba(99,102,241,0.28); filter: blur(70px); z-index: 1;
    }
    .sr-show-hero-inner { position: relative; z-index: 2; }

    .sr-back-link {
        color: rgba(255,255,255,0.65);
        font-size: 0.82rem;
        text-decoration: none;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: color 0.15s ease;
    }
    .sr-back-link:hover { color: white; }

    .sr-progress-bar {
        display: flex; gap: 6px; margin-top: 24px;
    }
    .sr-progress-dot {
        flex: 1;
        height: 6px;
        border-radius: 99px;
        background: rgba(255,255,255,0.12);
        overflow: hidden;
        position: relative;
        transition: background 0.4s ease;
    }
    .sr-progress-dot.done  { background: rgba(255,255,255,0.9); }
    .sr-progress-dot.active {
        background: rgba(255,255,255,0.28);
    }
    .sr-progress-dot.active::after {
        content: ""; position: absolute; inset: 0;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,0.9), transparent);
        animation: sr-shimmer 1.6s infinite;
    }
    @keyframes sr-shimmer {
        0%   { transform: translateX(-100%); }
        100% { transform: translateX(100%); }
    }

    .sr-message-card {
        background: white;
        border-radius: 22px;
        padding: 26px 28px;
        border: 1px solid #f1f5f9;
        box-shadow: 0 10px 40px rgba(15,23,42,0.04);
        display: flex;
        gap: 22px;
        align-items: flex-start;
        opacity: 0;
        transform: translateY(8px);
        animation: sr-fade-in 0.35s ease-out forwards;
    }
    @keyframes sr-fade-in {
        to { opacity: 1; transform: translateY(0); }
    }

    .sr-avatar-big {
        width: 60px; height: 60px;
        border-radius: 18px;
        display: flex; align-items: center; justify-content: center;
        color: white; font-weight: 900; font-size: 1.3rem;
        position: relative;
        flex-shrink: 0;
        box-shadow: 0 10px 24px rgba(0,0,0,0.14);
    }
    .sr-avatar-big .sr-avatar-icon {
        position: absolute; right: -6px; bottom: -6px;
        width: 26px; height: 26px; border-radius: 9px;
        background: white;
        display: flex; align-items: center; justify-content: center;
        font-size: 0.72rem;
        box-shadow: 0 4px 12px rgba(0,0,0,0.14);
    }

    .sr-conf-badge {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 6px 14px;
        border-radius: 99px;
        font-size: 0.72rem;
        font-weight: 800;
    }

    .sr-fact-pill {
        padding: 5px 12px;
        border-radius: 99px;
        font-size: 0.74rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border: 1px solid;
        white-space: nowrap;
    }
    .sr-fact-pill a { text-decoration: none; color: inherit; }
    .sr-fact-pill:hover { transform: translateY(-1px); }

    .sr-skeleton-card {
        background: white;
        border-radius: 22px;
        padding: 26px 28px;
        border: 1px dashed #e2e8f0;
        display: flex;
        gap: 22px;
        align-items: center;
        opacity: 0.7;
    }
    .sr-skeleton-avatar {
        width: 60px; height: 60px;
        border-radius: 18px;
        background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
        display: flex; align-items: center; justify-content: center;
        color: #94a3b8;
        flex-shrink: 0;
    }
    .sr-pulse { animation: sr-pulse 1.4s ease-in-out infinite; }
    @keyframes sr-pulse {
        0%, 100% { opacity: 0.5; }
        50%      { opacity: 1; }
    }

    @media (max-width: 576px) { .sr-reaction { margin-left: 0 !important; } }

    .sr-ask-chip {
        display: inline-flex; align-items: center; gap: 8px; cursor: pointer;
        border: 1px solid #e2e8f0; border-radius: 99px; padding: 6px 12px 6px 8px;
        font-size: 0.84rem; font-weight: 700; color: #334155; background: white;
        transition: border-color .15s ease, background .15s ease;
    }
    .sr-ask-chip:hover { border-color: #c7d2fe; }
    .sr-ask-chip:has(input:checked) { border-color: #4f46e5; background: #eef2ff; box-shadow: 0 0 0 2px rgba(79,70,229,0.15); }
    .sr-ask-chip input { accent-color: #4f46e5; }

    @media (max-width: 576px) {
        .sr-show-hero { padding: 24px 20px; }
        .sr-message-card, .sr-skeleton-card { flex-direction: column; padding: 20px; }
        .sr-avatar-big { width: 48px; height: 48px; font-size: 1.05rem; }
    }
</style>

<div class="sr-show-hero">
    <div class="sr-show-hero-inner">
        <a href="{{ route('strategy-room.index') }}" class="sr-back-link">
            <i class="fas fa-arrow-left"></i> Voltar à Sala de Estratégia
        </a>

        <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-top: 20px; gap: 20px; flex-wrap: wrap;">
            <div>
                <h1 style="margin: 0 0 6px 0; color: white; font-weight: 950; font-size: 2rem; letter-spacing: -1px;">
                    Reunião #{{ $session->id }}
                </h1>
                <div style="color: rgba(255,255,255,0.6); font-size: 0.9rem; font-weight: 500;">
                    @php
                        $gatilho = match($session->trigger_type){
                            'manual_ui'        => 'Painel',
                            'manual_debate'    => 'CLI (debate)',
                            'manual_test'      => 'CLI (teste)',
                            'auto_health_drop' => 'Automático · queda de score',
                            'auto_donor_decline' => 'Automático · doadores em declínio',
                            'mensal'           => 'Reunião mensal automática',
                            default            => $session->trigger_type,
                        };
                    @endphp
                    Convocada {{ $session->created_at->diffForHumans() }} · Gatilho: <span style="color: white;">{{ $gatilho }}</span>
                </div>
                @if($session->agenda)
                    <div style="margin-top: 14px; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18); border-radius: 14px; padding: 12px 16px; max-width: 720px;">
                        <div style="color: rgba(255,255,255,0.55); font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.8px; margin-bottom: 4px;">Pauta</div>
                        <div style="color: white; font-size: 1rem; font-weight: 700; line-height: 1.45;">{{ $session->agenda }}</div>
                    </div>
                @endif
            </div>

            <div id="sr-status-badge" style="background: {{ $inProgress ? 'rgba(251,191,36,0.15)' : 'rgba(16,185,129,0.15)' }}; color: {{ $inProgress ? '#fbbf24' : '#34d399' }}; border: 1px solid {{ $inProgress ? 'rgba(251,191,36,0.35)' : 'rgba(16,185,129,0.35)' }}; padding: 10px 18px; border-radius: 99px; font-size: 0.82rem; font-weight: 800; display: inline-flex; align-items: center; gap: 10px;">
                @if($inProgress)
                    <span style="width: 10px; height: 10px; border-radius: 50%; background: #fbbf24; animation: sr-pulse 1.4s infinite;"></span>
                    <span>Diretoria em reunião</span>
                @else
                    <i class="fas fa-check-circle"></i> <span>Reunião concluída</span>
                @endif
            </div>
        </div>

        {{-- Progress dots — 5 slots, um por agente na ordem esperada --}}
        <div class="sr-progress-bar" id="sr-progress-bar">
            @foreach($agentOrder as $agentKey => $ordem)
                @php
                    $spoke = $messages->contains(fn ($m) => $m->agent === $agentKey);
                    $cls   = $spoke ? 'done' : ($inProgress ? 'active' : '');
                @endphp
                <div class="sr-progress-dot {{ $cls }}" data-agent="{{ $agentKey }}"></div>
            @endforeach
        </div>
    </div>
</div>

{{-- Timeline das falas --}}
<div id="sr-messages" style="display: flex; flex-direction: column; gap: 20px; margin-bottom: 32px;">
    @php $debateLabelShown = false; @endphp
    @foreach($debateMessages as $m)
        @if(!$debateLabelShown && \App\Services\StrategyRoom\DebateReactionService::isReaction($m))
            @php $debateLabelShown = true; @endphp
            <div style="display: flex; align-items: center; gap: 12px; margin: 4px 0;">
                <span style="flex: 1; height: 1px; background: rgba(148,163,184,0.35);"></span>
                <span style="color: #94a3b8; font-size: 0.75rem; font-weight: 900; text-transform: uppercase; letter-spacing: 1px;"><i class="fas fa-comments me-1"></i> Debate</span>
                <span style="flex: 1; height: 1px; background: rgba(148,163,184,0.35);"></span>
            </div>
        @endif
        @include('strategy-room.partials.message')
    @endforeach

    {{-- Skeletons pros agentes que ainda não falaram (apenas em em_andamento) --}}
    @if($inProgress && !$pendingFor)
        @foreach($agentOrder as $agentKey => $ordem)
            @php
                $a = $agents[$agentKey] ?? $agentFallback;
                $spoke = $messages->contains(fn ($m) => $m->agent === $agentKey);
            @endphp
            @if(!$spoke)
                <div class="sr-skeleton-card" data-skeleton-for="{{ $agentKey }}">
                    <div class="sr-skeleton-avatar sr-pulse">
                        <i class="fas {{ $a['icon'] }}"></i>
                    </div>
                    <div style="flex: 1;">
                        <div style="font-weight: 800; color: #64748b; margin-bottom: 4px;">{{ $a['name'] }} está pensando…</div>
                        <div style="color: #94a3b8; font-size: 0.82rem;">{{ $a['role'] }} · {{ $a['sub_role'] }}</div>
                    </div>
                </div>
            @endif
        @endforeach
    @endif
</div>

@if($messages->isEmpty() && !$inProgress)
    <div class="sr-message-card" style="justify-content: center; text-align: center; color: #64748b; border-left: 5px solid #e2e8f0;">
        <div style="width: 100%;">
            <i class="fas fa-comment-slash" style="font-size: 2rem; color: #cbd5e1; margin-bottom: 12px;"></i>
            <div style="font-weight: 800; color: #475569; margin-bottom: 4px;">A diretoria não conseguiu se reunir desta vez.</div>
            <div>Pode ter sido uma instabilidade na IA. Volte à Sala de Estratégia e convoque de novo em alguns minutos.</div>
        </div>
    </div>
@endif

{{-- ═══ Decisão da diretoria → Kanban (Fase 3) ══════════════════════════ --}}
@php
    $chiefSpoke = $messages->contains(fn ($m) => $m->agent === 'estrategista_chefe');
    $action     = is_array($session->proposed_action) ? $session->proposed_action : [];
@endphp
@php
    $acoes = is_array($action['acoes'] ?? null) ? $action['acoes'] : [];
    $areaNames = collect($agents)->map(fn ($x) => $x['name'])->all();
@endphp
@if($chiefSpoke && $acoes)
    <div id="sr-decisao" style="background: linear-gradient(135deg, #eef2ff 0%, #f5f3ff 100%); border: 1px solid #c7d2fe; border-radius: 20px; padding: 26px 28px; margin-bottom: 24px;">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
            <i class="fas fa-chess-king" style="color: #4f46e5;"></i>
            <span style="color: #4338ca; font-weight: 900; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 1px;">Ações propostas pelo Bruce</span>
        </div>
        <div style="color: #64748b; font-size: 0.86rem; margin-bottom: 18px;">Ajuste o título e o prazo se quiser. Ao aprovar, a ação vira uma tarefa no Kanban.</div>
        <div style="display: flex; flex-direction: column; gap: 14px;">
            @foreach($acoes as $i => $ac)
                @php $st = $ac['status'] ?? 'proposta'; @endphp
                <div style="background: white; border: 1px solid #e0e7ff; border-radius: 16px; padding: 18px 20px; {{ $st === 'descartada' ? 'opacity: 0.55;' : '' }}">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px; flex-wrap: wrap;">
                        <span style="background: {{ $i === 0 ? '#4f46e5' : '#e0e7ff' }}; color: {{ $i === 0 ? 'white' : '#3730a3' }}; border-radius: 99px; padding: 3px 10px; font-size: 0.7rem; font-weight: 900;">{{ $i === 0 ? 'Prioridade' : 'Ação ' . ($i + 1) }}</span>
                        @if(!empty($ac['area']) && isset($areaNames[$ac['area']]))
                            <span style="color: #64748b; font-size: 0.78rem; font-weight: 700;">Área: {{ $areaNames[$ac['area']] }}</span>
                        @endif
                        @if($st === 'aprovada')
                            <span style="margin-left: auto; color: #047857; font-size: 0.8rem; font-weight: 800;"><i class="fas fa-check-circle"></i> Aprovada · prazo {{ $ac['prazo_dias'] ?? '' }} dias</span>
                        @elseif($st === 'descartada')
                            <span style="margin-left: auto; color: #64748b; font-size: 0.8rem; font-weight: 800;">Descartada</span>
                        @endif
                    </div>

                    @if($st === 'proposta' && !$inProgress)
                        <form action="{{ route('strategy-room.decide-action', [$session->id, $i]) }}" method="POST" style="margin: 0;">
                            @csrf
                            {{-- O script global desativa os botões no envio e o valor do botão
                                 clicado se perde; por isso a escolha vai neste campo. --}}
                            <input type="hidden" name="decision" value="aprovar">
                            <textarea name="titulo" rows="1" maxlength="120" aria-label="Título da ação" class="sr-action-title"
                                      style="width: 100%; border: 1px solid #c7d2fe; border-radius: 10px; padding: 10px 12px; font-weight: 800; color: #1e293b; font-size: 1rem; resize: none; overflow: hidden; line-height: 1.4;">{{ $ac['titulo'] }}</textarea>
                            @if(!empty($ac['descricao']))
                                <div style="color: #64748b; font-size: 0.88rem; line-height: 1.55; margin-top: 8px;">{{ $ac['descricao'] }}</div>
                            @endif
                            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 12px;">
                                <label style="color: #475569; font-size: 0.84rem; font-weight: 700; display: flex; align-items: center; gap: 6px;">
                                    Prazo
                                    <input type="number" name="prazo_dias" min="1" max="365" value="{{ $ac['prazo_dias'] ?? 14 }}"
                                           style="width: 76px; border: 1px solid #c7d2fe; border-radius: 8px; padding: 6px 8px;"> dias
                                </label>
                                <div style="margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap;">
                                <button type="submit" name="decision" value="aprovar" onclick="this.form.querySelector('input[name=decision]').value='aprovar'"
                                        style="background: #4f46e5; color: white; border: none; padding: 10px 18px; border-radius: 11px; font-weight: 900; font-size: 0.86rem; cursor: pointer;">
                                    <i class="fas fa-check"></i> Aprovar e criar tarefa
                                </button>
                                <button type="submit" name="decision" value="descartar" onclick="this.form.querySelector('input[name=decision]').value='descartar'"
                                        style="background: white; color: #64748b; border: 1px solid #e2e8f0; padding: 10px 16px; border-radius: 11px; font-weight: 800; font-size: 0.86rem; cursor: pointer;">
                                    Descartar
                                </button>
                                </div>
                            </div>
                        </form>
                    @else
                        <div style="color: #1e293b; font-weight: 900; font-size: 1.02rem;">{{ $ac['titulo'] }}</div>
                        @if(!empty($ac['descricao']))
                            <div style="color: #64748b; font-size: 0.88rem; line-height: 1.55; margin-top: 6px;">{{ $ac['descricao'] }}</div>
                        @endif
                        @if($st === 'aprovada')
                            <a href="{{ route('manager.kanban.index') }}" style="display: inline-block; margin-top: 10px; color: #4338ca; font-weight: 800; font-size: 0.85rem;">Ver no Kanban →</a>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@elseif(!$inProgress && $chiefSpoke)

    <div style="background: linear-gradient(135deg, #eef2ff 0%, #f5f3ff 100%); border: 1px solid #c7d2fe; border-radius: 20px; padding: 26px 28px; margin-bottom: 32px;">
        <div class="row g-4 align-items-center">
            <div class="col-md">
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                    <i class="fas fa-chess-king" style="color: #4f46e5;"></i>
                    <span style="color: #4338ca; font-weight: 900; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 1px;">Decisão da diretoria</span>
                </div>
                <div style="color: #1e293b; font-weight: 900; font-size: 1.15rem; letter-spacing: -0.3px; margin-bottom: 6px;">
                    {{ $action['titulo'] ?? 'Ação prioritária definida pelo Bruce' }}
                </div>
                @if(!empty($action['descricao']))
                    <div style="color: #64748b; font-size: 0.88rem; line-height: 1.55;">{{ $action['descricao'] }}</div>
                @endif
            </div>
            <div class="col-md-auto">
                @if($session->kanban_card_id)
                    <a href="{{ route('manager.kanban.index') }}" style="display: inline-flex; align-items: center; gap: 10px; background: white; color: #4338ca; border: 1px solid #c7d2fe; padding: 13px 22px; border-radius: 13px; font-weight: 900; font-size: 0.9rem; text-decoration: none;">
                        <i class="fas fa-check"></i> Ver tarefa no Kanban
                    </a>
                @else
                    <form action="{{ route('strategy-room.create-task', $session->id) }}" method="POST" style="margin: 0;">
                        @csrf
                        <button type="submit" style="display: inline-flex; align-items: center; gap: 10px; background: #4f46e5; color: white; border: none; padding: 13px 22px; border-radius: 13px; font-weight: 900; font-size: 0.9rem; cursor: pointer; box-shadow: 0 10px 24px rgba(79,70,229,0.3);">
                            <i class="fas fa-diagram-project"></i> Criar tarefa no Kanban
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endif

{{-- Ata da reunião --}}
@if($chiefSpoke && !$inProgress)
    <div id="sr-ata" style="background: white; border: 1px solid #e2e8f0; border-radius: 20px; padding: 20px 24px; margin-bottom: 24px; display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
        <div style="width: 44px; height: 44px; border-radius: 13px; background: #eef2ff; color: #4f46e5; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; flex: none;">
            <i class="fas fa-file-signature"></i>
        </div>
        <div style="flex: 1; min-width: 220px;">
            <div style="color: #1e293b; font-weight: 900; font-size: 1rem;">Ata da reunião</div>
            <div style="color: #64748b; font-size: 0.84rem; line-height: 1.5;">
                @if($session->ata_sent_at)
                    Enviada por e-mail em {{ $session->ata_sent_at->timezone(config('app.timezone'))->format('d/m \à\s H:i') }}. Reenvie depois de decidir as ações para a diretoria receber a versão final.
                @else
                    Resumo da reunião com as decisões, em PDF. Os destinatários ficam nas configurações da Sala de Estratégia.
                @endif
            </div>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('strategy-room.minutes-pdf', $session->id) }}"
               style="background: white; color: #4338ca; border: 1px solid #c7d2fe; padding: 10px 16px; border-radius: 11px; font-weight: 800; font-size: 0.86rem; text-decoration: none;">
                <i class="fas fa-download"></i> Baixar PDF
            </a>
            <form action="{{ route('strategy-room.send-minutes', $session->id) }}" method="POST" style="margin: 0;">
                @csrf
                <button type="submit" style="background: #4f46e5; color: white; border: none; padding: 10px 16px; border-radius: 11px; font-weight: 900; font-size: 0.86rem; cursor: pointer;">
                    <i class="fas fa-paper-plane"></i> {{ $session->ata_sent_at ? 'Reenviar por e-mail' : 'Enviar por e-mail' }}
                </button>
            </form>
        </div>
    </div>
@endif

{{-- Síntese faltando: reunião terminou com falas, sem o Bruce --}}
@php
    $agentesFalaram = $messages->whereIn('agent', \App\Services\StrategyRoom\StrategyLabels::TEAM)->isNotEmpty();
@endphp
@if(!$inProgress && !$chiefSpoke && $agentesFalaram)
    <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 20px; padding: 22px 26px; margin-bottom: 24px; display: flex; align-items: center; gap: 18px; flex-wrap: wrap;">
        <div style="flex: 1; min-width: 240px;">
            <div style="color: #92400e; font-weight: 900; font-size: 1rem; margin-bottom: 4px;"><i class="fas fa-chess-king me-1"></i> O Bruce não conseguiu fechar a síntese</div>
            <div style="color: #92400e; font-size: 0.88rem; line-height: 1.5;">As falas da equipe estão salvas. Pode ter sido uma instabilidade na IA — peça a síntese de novo.</div>
        </div>
        <form action="{{ route('strategy-room.resynthesize', $session->id) }}" method="POST" style="margin: 0;">
            @csrf
            <button type="submit" style="background: #4f46e5; color: white; border: none; padding: 12px 20px; border-radius: 12px; font-weight: 900; font-size: 0.9rem; cursor: pointer;">
                <i class="fas fa-redo"></i> Pedir a síntese de novo
            </button>
        </form>
    </div>
@endif

{{-- ═══ Conversa com a diretoria ═══════════════════════════════════════ --}}
@if($chiefSpoke)
    <div id="sr-fim" style="background: white; border: 1px solid #e2e8f0; border-radius: 20px; padding: 24px 26px; margin-bottom: 24px;">
        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
            <i class="fas fa-comments" style="color: #4f46e5;"></i>
            <h2 style="margin: 0; color: #1e293b; font-weight: 900; font-size: 1.15rem;">Converse com a diretoria</h2>
        </div>
        <div style="color: #64748b; font-size: 0.86rem; margin-bottom: 18px;">
            Quer entender melhor ou testar uma ideia? Pergunte a quem cuida do assunto. A resposta usa os dados do seu painel e o que foi dito na reunião.
        </div>

        @if($chatMessages->isNotEmpty() || ($inProgress && $pendingFor))
            <div style="display: flex; flex-direction: column; gap: 16px; margin-bottom: 22px;">
                @foreach($chatMessages as $m)
                    @include('strategy-room.partials.message')
                @endforeach
                @if($inProgress && $pendingFor)
        @php $a = $agents[$pendingFor] ?? $agentFallback; @endphp
        <div class="sr-skeleton-card" data-skeleton-for="{{ $pendingFor }}">
            <div class="sr-skeleton-avatar sr-pulse"><i class="fas {{ $a['icon'] }}"></i></div>
            <div style="flex: 1;">
                <div style="font-weight: 800; color: #64748b; margin-bottom: 4px;">{{ $a['name'] }} está consultando os dados…</div>
                <div style="color: #94a3b8; font-size: 0.82rem;">{{ $a['role'] }} · {{ $a['sub_role'] }}</div>
            </div>
        </div>
                @endif
            </div>
        @endif
        @if($inProgress)
            <div style="color: #92400e; background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px; padding: 12px 14px; font-size: 0.88rem;">
                <i class="fas fa-hourglass-half me-1"></i> Aguarde a resposta para fazer outra pergunta.
            </div>
        @elseif($questionsAsked >= \App\Http\Controllers\StrategyRoomController::MAX_QUESTIONS_PER_SESSION)
            <div style="color: #475569; font-size: 0.88rem;">Esta reunião chegou ao limite de perguntas. Convoque uma nova reunião com o assunto como pauta.</div>
        @else
            <form action="{{ route('strategy-room.ask', $session->id) }}" method="POST" style="margin: 0;">
                @csrf
                <div style="color: #475569; font-size: 0.82rem; font-weight: 800; margin-bottom: 6px;">Para quem?</div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 14px;">
                    @foreach(array_merge(['estrategista_chefe'], \App\Services\StrategyRoom\StrategyLabels::TEAM) as $key)
                        @php $ag = $agents[$key] ?? null; @endphp
                        @if($ag)
                            <label class="sr-ask-chip">
                                <input type="radio" name="agent" value="{{ $key }}" {{ old('agent', $lastAsked) === $key ? 'checked' : '' }}>
                                @if(!empty($ag['img']))
                                    <img src="{{ $ag['img'] }}" alt="" style="width: 22px; height: 22px; border-radius: 7px;">
                                @else
                                <span style="width: 22px; height: 22px; border-radius: 7px; background: linear-gradient(135deg, {{ $ag['from'] }}, {{ $ag['to'] }}); color: white; display: inline-flex; align-items: center; justify-content: center; font-size: 0.7rem; font-weight: 900;">{{ $ag['initials'] }}</span>
                                @endif
                                {{ $ag['name'] }} <span style="color: #94a3b8; font-weight: 600;">· {{ $ag['role'] }}</span>
                            </label>
                        @endif
                    @endforeach
                </div>
                <label for="sr-question" style="display: block; color: #475569; font-size: 0.82rem; font-weight: 800; margin-bottom: 6px;">Sua pergunta</label>
                <textarea id="sr-question" name="question" rows="3" maxlength="500" required
                          placeholder="Ex.: Olga, se cortarmos o evento de dezembro, o caixa fecha o mês positivo?"
                          style="width: 100%; border: 1px solid #cbd5e1; border-radius: 12px; padding: 12px 14px; font-size: 0.95rem; resize: vertical;">{{ old('question') }}</textarea>
                @if(isset($agents['atendimentos']))
                    <div style="color: #64748b; font-size: 0.8rem; margin-top: 6px;"><i class="fas fa-user-shield me-1"></i> Para falar de um beneficiário com a Noêmia, use o código (ex.: B-00042), nunca o nome.</div>
                @endif
                @error('question')
                    <div style="color: #b91c1c; font-size: 0.82rem; margin-top: 4px;">{{ $message }}</div>
                @enderror
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-top: 10px;">
                    <span style="color: #94a3b8; font-size: 0.8rem;">{{ max(0, \App\Http\Controllers\StrategyRoomController::MAX_QUESTIONS_PER_SESSION - $questionsAsked) }} de {{ \App\Http\Controllers\StrategyRoomController::MAX_QUESTIONS_PER_SESSION }} perguntas disponíveis nesta reunião</span>
                    <button type="submit" style="background: #4f46e5; color: white; border: none; padding: 11px 20px; border-radius: 12px; font-weight: 900; font-size: 0.9rem; cursor: pointer;">
                        <i class="fas fa-paper-plane"></i> Perguntar
                    </button>
                </div>
            </form>
        @endif
    </div>
@endif

{{-- Legenda das pílulas --}}
<div style="padding: 22px 26px; background: #f8fafc; border-radius: 16px; border: 1px solid #e2e8f0; display: flex; align-items: flex-start; gap: 14px; margin-top: 8px;">
    <i class="fas fa-shield-halved" style="color: #64748b; margin-top: 2px; font-size: 0.95rem;"></i>
    <div style="color: #64748b; font-size: 0.82rem; line-height: 1.7;">
        <strong style="color: #475569;">Como ler as fontes:</strong>
        <span class="sr-fact-pill" style="background: #ecfdf5; color: #065f46; border-color: #a7f3d0; margin: 0 4px;">verde</span> número do painel;
        <span class="sr-fact-pill" style="background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; margin: 0 4px;">azul</span> registro clicável (projeto/edital);
        <span class="sr-fact-pill" style="background: #f1f5f9; color: #475569; border-color: #e2e8f0; margin: 0 4px;">cinza</span> consulta feita no painel;
        <span class="sr-fact-pill" style="background: #eef2ff; color: #3730a3; border-color: #c7d2fe; margin: 0 4px;">roxo</span> referência a alguém da equipe.
        A Sala apoia decisão — não substitui aconselhamento profissional.
    </div>
</div>

<script>
    document.querySelectorAll('.sr-action-title').forEach(function (t) {
        var fit = function () { t.style.height = 'auto'; t.style.height = t.scrollHeight + 'px'; };
        t.addEventListener('input', fit);
        t.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
        fit();
    });
</script>

@if($inProgress)
<script>
    // Polling suave — checa status a cada 3s. Quando concluida, reload UMA vez.
    // Substitui o antigo <meta http-equiv=refresh> que reloadava a pagina inteira
    // a cada 5s e fazia o menu piscar/pulsar.
    (function () {
        const statusUrl = "{{ route('strategy-room.status', $session->id) }}";
        const POLL_MS   = 3000;
        const MAX_MS    = 5 * 60 * 1000; // trava em 5min pra nao ficar pra sempre
        const startedAt = Date.now();
        const seenCount = {{ $messages->count() }};

        function tick() {
            if (Date.now() - startedAt > MAX_MS) return;

            fetch(statusUrl, { headers: { 'Accept': 'application/json' } })
                .then(r => r.ok ? r.json() : null)
                .then(data => {
                    if (!data) return setTimeout(tick, POLL_MS);

                    // Quando concluir, reload UMA vez pra pegar tudo renderizado
                    if (data.status !== 'em_andamento') {
                        window.location.reload();
                        return;
                    }

                    // Se aumentou o count, provavelmente novo agente falou —
                    // reload pra mostrar (evita render parcial complexo em JS).
                    if (data.messages_count > seenCount) {
                        window.location.reload();
                        return;
                    }

                    setTimeout(tick, POLL_MS);
                })
                .catch(() => setTimeout(tick, POLL_MS));
        }

        setTimeout(tick, POLL_MS);
    })();
</script>
@endif
@endsection

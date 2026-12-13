@extends('layouts.app')

@section('content')
@php
    // Agentes por chave (a mesa precisa saber quem senta onde).
    $byName = collect($agents)->keyBy('name');
    $bruce  = $byName['Bruce'] ?? null;
    $equipe = collect($agents)->reject(fn ($a) => $a['name'] === 'Bruce')->values();
    $temas  = ($mode ?? null) === \App\Enums\StrategyRoomMode::Negocio
        ? ['Como faturar mais nos próximos 3 meses?', 'Quais clientes estamos perdendo?', 'Estou perto do teto do MEI?', 'Onde cortar custos sem perder vendas?']
        : ['Como fechar o ano no azul?', 'Onde buscar recursos nos próximos 3 meses?', 'Como não perder os doadores que temos?', 'Quais projetos precisam de atenção agora?'];
    // Posições na mesa (px dentro de uma área de 460 de largura), na ordem da equipe.
    $mesaCheia = $equipe->count() > 4;
    $lugares = $mesaCheia
        ? [[60, 132], [400, 132], [76, 282], [384, 282], [160, 372], [300, 372]]
        : [[70, 150], [390, 150], [110, 305], [350, 305]];
    $diasSemana = ['dom.', 'seg.', 'ter.', 'qua.', 'qui.', 'sex.', 'sáb.'];
@endphp
<style>
    .sr-hero {
        position: relative; overflow: hidden; color: white; margin-bottom: 22px;
        border-radius: 28px; padding: 40px 44px;
        background: linear-gradient(135deg, #1e1b4b 0%, #312e81 55%, #1e1b4b 100%);
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.25);
    }
    .sr-hero::before {
        content: ""; position: absolute; right: -140px; top: -180px; width: 540px; height: 540px; border-radius: 50%;
        background: radial-gradient(circle, rgba(99,102,241,.35), rgba(99,102,241,0) 70%);
    }
    .sr-hero > * { position: relative; }
    .sr-lockup {
        display: inline-flex; align-items: center; gap: 12px; padding: 9px 14px; border-radius: 14px;
        background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.14);
    }
    .sr-lockup span.sr-lockup-txt { color: #c7d2fe; font-size: .72rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
    .sr-hero h1 { margin: 16px 0 0; color: #fff; font-size: 2.8rem; line-height: 1.04; font-weight: 800; letter-spacing: -1px; }
    .sr-hero .sr-lead { margin: 12px 0 0; color: rgba(224,231,255,.84); font-size: 1.05rem; line-height: 1.55; max-width: 560px; }
    .sr-agenda {
        width: 100%; border-radius: 16px; border: none; background: rgba(255,255,255,.96); color: #0f172a;
        padding: 13px 16px; font-size: .98rem; resize: vertical; min-height: 54px;
    }
    .sr-tema {
        background: rgba(255,255,255,.08); color: rgba(255,255,255,.9); border: 1px solid rgba(255,255,255,.2);
        border-radius: 99px; padding: 7px 13px; font-size: .8rem; font-weight: 600; cursor: pointer;
    }
    .sr-tema:hover { background: rgba(255,255,255,.16); }
    .sr-temas { display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0 22px; }
    .sr-btn-go {
        display: inline-flex; align-items: center; gap: 10px; border: none; cursor: pointer;
        background: #FF7A1A; color: #1c1917; border-radius: 14px; padding: 15px 24px; font-size: 1rem; font-weight: 800;
        box-shadow: 0 12px 28px rgba(255,122,26,.3); transition: transform .15s ease, box-shadow .15s ease;
    }
    .sr-btn-go:hover { transform: translateY(-2px); box-shadow: 0 18px 36px rgba(255,122,26,.4); }

    /* Mesa da diretoria */
    .sr-mesa { position: relative; width: 460px; height: 420px; margin: 0 auto; }
    .sr-mesa-tampo {
        position: absolute; left: 70px; top: 135px; width: 320px; height: 190px; border-radius: 50%;
        background: radial-gradient(ellipse at center, rgba(255,122,26,.16), rgba(129,140,248,.22) 45%, rgba(30,27,75,.2));
        border: 1.5px solid rgba(165,180,252,.35);
    }
    .sr-mesa-tampo::after { content: ""; position: absolute; inset: 40px 40px; border-radius: 50%; border: 1px dashed rgba(165,180,252,.35); }
    .sr-mesa-centro { position: absolute; left: 130px; top: 205px; width: 200px; text-align: center; }
    .sr-mesa-6 { height: 490px; }
    .sr-mesa-6 .sr-mesa-tampo { top: 140px; height: 215px; }
    .sr-mesa-6 .sr-mesa-centro { top: 222px; }
    .sr-seat {
        position: absolute; width: 150px; margin-left: -75px; background: none; border: none; padding: 0; color: inherit;
        display: flex; flex-direction: column; align-items: center; gap: 7px; text-align: center; cursor: default;
    }
    .sr-seat-av {
        border-radius: 18px; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 800;
        box-shadow: 0 0 0 3px rgba(255,255,255,.10); transition: transform .15s ease;
    }
    .sr-seat:hover .sr-seat-av, .sr-seat:focus-visible .sr-seat-av { transform: translateY(-3px); }
    .sr-seat-nome { color: #fff; font-weight: 700; font-size: .95rem; line-height: 1.1; }
    .sr-seat-papel { color: rgba(199,210,254,.75); font-size: .74rem; line-height: 1.2; margin-top: -3px; }
    .sr-seat-tip {
        position: absolute; top: calc(100% + 8px); left: 50%; width: 240px; margin-left: -120px; z-index: 5;
        background: #fff; color: #334155; border-radius: 14px; padding: 12px 14px; text-align: left;
        font-size: .8rem; line-height: 1.5; box-shadow: 0 18px 40px rgba(2,6,23,.45);
        opacity: 0; visibility: hidden; transform: translateY(-4px); transition: opacity .15s ease, transform .15s ease;
    }
    .sr-seat-tip strong { display: block; color: #0f172a; font-size: .85rem; margin-bottom: 2px; }
    .sr-seat:hover .sr-seat-tip, .sr-seat:focus .sr-seat-tip { opacity: 1; visibility: visible; transform: none; }
    .sr-ia-tag {
        display: inline-block; vertical-align: 2px; margin-left: 4px; background: rgba(255,122,26,.18); color: #fdba74;
        border: 1px solid rgba(255,122,26,.45); border-radius: 99px; padding: 1px 7px; font-size: .62rem; font-weight: 800; letter-spacing: .06em;
    }
    .sr-fila { display: flex; justify-content: space-between; gap: 6px; margin-top: 22px; padding-top: 18px; border-top: 1px solid rgba(255,255,255,.12); }
    .sr-fila .sr-seat { position: relative; width: auto; margin: 0; flex: 1; }
    /* Sete à mesa: duas fileiras (4 + 3) no celular. */
    .sr-fila-7 { flex-wrap: wrap; justify-content: center; row-gap: 14px; }
    .sr-fila-7 .sr-seat { flex: 0 0 23%; }

    /* Cartões */
    .sr-card { background: #fff; border-radius: 22px; padding: 22px 24px; border: 1px solid #eef2f7; height: 100%; }
    .sr-kpi-eyebrow { display: flex; align-items: center; gap: 8px; font-size: .75rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
    .sr-kpi-num { margin-top: 10px; color: #0f172a; font-size: 1.85rem; font-weight: 800; line-height: 1.05; }
    .sr-kpi-txt { margin-top: 6px; color: #64748b; font-size: .86rem; line-height: 1.45; }
    .sr-link { display: inline-flex; align-items: center; gap: 6px; margin-top: 12px; color: #4f46e5; font-weight: 700; font-size: .88rem; text-decoration: none; background: none; border: none; padding: 0; cursor: pointer; }
    .sr-link:hover { color: #3730a3; text-decoration: none; }

    .sr-filtro { background: #f1f5f9; color: #334155; border: none; border-radius: 99px; padding: 6px 12px; font-size: .8rem; font-weight: 600; cursor: pointer; }
    .sr-filtro.ativo { background: #eef2ff; color: #4338ca; }
    .sr-row { display: flex; align-items: center; gap: 14px; padding: 14px 0; border-top: 1px solid #e2e8f0; color: inherit; text-decoration: none; }
    .sr-row:first-child { border-top: none; }
    .sr-row:hover { color: inherit; text-decoration: none; }
    .sr-row:hover .sr-row-titulo { color: #4338ca; }
    .sr-row-dot { width: 10px; height: 10px; border-radius: 50%; flex: none; }
    .sr-row-titulo { color: #0f172a; font-weight: 700; font-size: .95rem; line-height: 1.3; }
    .sr-row-meta { color: #64748b; font-size: .8rem; margin-top: 3px; }
    .sr-selo { border-radius: 99px; padding: 4px 11px; font-size: .75rem; font-weight: 700; flex: none; }
    .sr-selo-decidir { background: #fef3c7; color: #b45309; }
    .sr-selo-concluida { background: #ecfdf5; color: #047857; }
    .sr-selo-andamento { background: #eef2ff; color: #4338ca; }
    .sr-selo-sem_sintese { background: #f1f5f9; color: #475569; }

    .sr-passo { position: relative; display: flex; gap: 14px; padding-bottom: 16px; }
    .sr-passo:last-child { padding-bottom: 0; }
    .sr-passo:not(:last-child)::before { content: ""; position: absolute; left: 13px; top: 30px; bottom: -2px; width: 2px; background: #e2e8f0; }
    .sr-passo-n { width: 28px; height: 28px; border-radius: 50%; border: 2px solid; display: flex; align-items: center; justify-content: center; font-size: .8rem; font-weight: 800; flex: none; position: relative; z-index: 1; background: #fff; }

    details.sr-config summary { list-style: none; cursor: pointer; }
    details.sr-config summary::-webkit-details-marker { display: none; }
    details.sr-config[open] .sr-config-seta { transform: rotate(180deg); }

    @media (max-width: 576px) {
        .sr-hero { padding: 24px 20px; border-radius: 24px; }
        .sr-agenda { min-height: 78px; }
        /* temas numa linha que rola de lado */
        .sr-temas { flex-wrap: nowrap; overflow-x: auto; margin-right: -20px; padding-right: 20px; scrollbar-width: none; }
        .sr-temas::-webkit-scrollbar { display: none; }
        .sr-tema { white-space: nowrap; flex: none; }
        .sr-hero h1 { font-size: 2.05rem; }
        .sr-btn-go { width: 100%; justify-content: center; }
    }
</style>

{{-- ═══ Topo: pauta + mesa da diretoria ═══════════════════════════════════ --}}
<div class="sr-hero">
    <div class="row g-4 align-items-center">
        <div class="col-xl-7">
            <div class="sr-lockup">
                <img src="{{ asset('img/bruce/bruceia-logo-escuro.png') }}" alt="BruceIA" style="height: 22px; width: auto; display: block;">
                <span style="width: 1px; height: 18px; background: rgba(255,255,255,.25);"></span>
                <span class="sr-lockup-txt"><span class="d-none d-sm-inline">Diretoria executiva com IA</span><span class="d-sm-none">Diretoria com IA</span></span>
            </div>
            <h1>Sala de Estratégia</h1>
            <p class="sr-lead">O <strong style="color: #fdba74;">Bruce</strong>, a inteligência da BruceIA, conduz uma diretoria de agentes que lê o seu painel, debate e entrega um plano com prazo. A ata chega por e-mail.</p>

            {{-- Celular / telas menores: a mesa vira uma fileira --}}
            <div class="sr-fila d-xl-none{{ $mesaCheia ? ' sr-fila-7' : '' }}">
                @foreach(array_merge([$bruce], $equipe->all()) as $a)
                    @continue(!$a)
                    <button type="button" class="sr-seat" aria-label="{{ $a['name'] }}: {{ $a['bio'] }}">
                        @if(!empty($a['img']))
                            <img src="{{ $a['img'] }}" alt="" class="sr-seat-av" style="width: 50px; height: 50px; border-radius: 14px; box-shadow: 0 0 0 4px rgba(255,122,26,.22), 0 0 24px rgba(255,122,26,.5);">
                        @else
                            <span class="sr-seat-av" style="width: 42px; height: 42px; border-radius: 13px; font-size: 1rem; background: linear-gradient(135deg, {{ $a['from'] }}, {{ $a['to'] }});">{{ $a['initials'] }}</span>
                        @endif
                        <span class="sr-seat-nome" style="font-size: .74rem;">{{ $a['name'] }}</span>
                        <span class="sr-seat-tip"><strong>{{ $a['name'] }} · {{ $a['role'] }}</strong>{{ $a['bio'] }}</span>
                    </button>
                @endforeach
            </div>

            <form action="{{ route('strategy-room.store') }}" method="POST" style="margin: 22px 0 0;" id="sr-convocar">
                @csrf
                <label for="sr-agenda" style="display: block; color: #fff; font-size: .9rem; font-weight: 700; margin-bottom: 8px;">Qual é a pauta de hoje?</label>
                <textarea id="sr-agenda" name="agenda" rows="1" maxlength="500" class="sr-agenda"
                          placeholder="Ex.: Vale a pena entrarmos no edital da Fundação X este mês?">{{ old('agenda') }}</textarea>
                @error('agenda')
                    <div style="color: #fecaca; font-size: .82rem; margin-top: 6px;">{{ $message }}</div>
                @enderror
                <div class="sr-temas">
                    @foreach($temas as $tema)
                        <button type="button" class="sr-tema" data-tema="{{ $tema }}">{{ $tema }}</button>
                    @endforeach
                </div>
                <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                    <button type="submit" class="sr-btn-go"><i class="fas fa-play"></i> Convocar reunião</button>
                    <span style="color: rgba(199,210,254,.78); font-size: .82rem; line-height: 1.4;">Leva alguns minutos · sem pauta,<br>vira um diagnóstico geral</span>
                </div>
            </form>
        </div>

        {{-- Computador: a mesa --}}
        <div class="col-xl-5 d-none d-xl-block">
            <div class="sr-mesa{{ $mesaCheia ? ' sr-mesa-6' : '' }}">
                <div class="sr-mesa-tampo"></div>
                <div class="sr-mesa-centro">
                    <div style="color: rgba(199,210,254,.7); font-size: .68rem; font-weight: 700; letter-spacing: .14em;">NA MESA HOJE</div>
                    <div style="color: #fff; font-size: .95rem; font-weight: 600; margin-top: 4px;">Sua pauta</div>
                </div>
                @if($bruce)
                    <button type="button" class="sr-seat" style="left: 230px; top: 12px;" aria-label="Bruce: {{ $bruce['bio'] }}">
                        <img src="{{ $bruce['img'] }}" alt="" class="sr-seat-av" style="width: 78px; height: 78px; border-radius: 20px; box-shadow: 0 0 0 4px rgba(255,122,26,.22), 0 0 34px rgba(255,122,26,.55);">
                        <span class="sr-seat-nome" style="font-size: 1.05rem;">Bruce<span class="sr-ia-tag">IA</span></span>
                        <span class="sr-seat-papel">CEO · conduz a reunião</span>
                        <span class="sr-seat-tip"><strong>Bruce · {{ $bruce['role'] }}</strong>{{ $bruce['bio'] }}</span>
                    </button>
                @endif
                @foreach($equipe as $i => $a)
                    @php [$x, $y] = $lugares[$i] ?? [230, 305]; @endphp
                    <button type="button" class="sr-seat" style="left: {{ $x }}px; top: {{ $y }}px;" aria-label="{{ $a['name'] }}: {{ $a['bio'] }}">
                        <span class="sr-seat-av" style="width: 58px; height: 58px; font-size: 1.35rem; background: linear-gradient(135deg, {{ $a['from'] }}, {{ $a['to'] }});">{{ $a['initials'] }}</span>
                        <span class="sr-seat-nome">{{ $a['name'] }}</span>
                        <span class="sr-seat-papel">{{ $a['role'] }}</span>
                        <span class="sr-seat-tip"><strong>{{ $a['name'] }} · {{ $a['sub_role'] }}</strong>{{ $a['bio'] }}</span>
                    </button>
                @endforeach
            </div>
            <div style="text-align: center; color: rgba(199,210,254,.7); font-size: .78rem; margin-top: -2px;">Passe o mouse em alguém para ver o que consulta</div>
        </div>
    </div>
</div>

{{-- ═══ Situação: decisões, ata, reunião mensal ═══════════════════════════ --}}
<div class="row g-3" style="margin-bottom: 22px;">
    <div class="col-lg-4">
        @if($pendentesTotal > 0 && $pendenteRow)
            <div class="sr-card" style="border: 1.5px solid #fde68a; background: #fffbeb;">
                <div class="sr-kpi-eyebrow" style="color: #b45309;"><i class="fas fa-flag"></i> Aguardando sua decisão</div>
                <div class="sr-kpi-num">{{ $pendentesTotal }} {{ $pendentesTotal === 1 ? 'ação' : 'ações' }}</div>
                <div class="sr-kpi-txt">{{ $pendenteRow['session']->created_at->isToday() ? 'Reunião de hoje' : 'Reunião de ' . $pendenteRow['session']->created_at->format('d/m') }} · {{ \Illuminate\Support\Str::limit($pendenteRow['titulo'], 70) }}</div>
                <a href="{{ route('strategy-room.show', $pendenteRow['session']->id) }}#sr-decisao" class="sr-link">Decidir agora <i class="fas fa-arrow-right"></i></a>
            </div>
        @else
            <div class="sr-card">
                <div class="sr-kpi-eyebrow" style="color: #047857;"><i class="fas fa-check-circle"></i> Decisões em dia</div>
                <div class="sr-kpi-num">Nada pendente</div>
                <div class="sr-kpi-txt">Todas as ações propostas já foram aprovadas ou descartadas.</div>
            </div>
        @endif
    </div>
    <div class="col-lg-4">
        <div class="sr-card">
            <div class="sr-kpi-eyebrow" style="color: #047857;"><i class="far fa-envelope"></i> Última ata</div>
            @if($ultimaAta)
                <div class="sr-kpi-num">{{ $ultimaAta->ata_sent_at->diffForHumans() }}</div>
                <div class="sr-kpi-txt">Enviada para {{ $ataPara ? \Illuminate\Support\Str::limit(implode(', ', $ataPara), 80) : 'a administração' }}</div>
                <a href="{{ route('strategy-room.show', $ultimaAta->id) }}" class="sr-link">Abrir reunião <i class="fas fa-arrow-right"></i></a>
            @else
                <div class="sr-kpi-num">Nenhuma ainda</div>
                <div class="sr-kpi-txt">A ata chega por e-mail, com PDF, quando o Bruce termina uma reunião.</div>
            @endif
        </div>
    </div>
    <div class="col-lg-4">
        <div class="sr-card">
            <div class="sr-kpi-eyebrow" style="color: #4338ca;"><i class="far fa-calendar"></i> Próxima reunião mensal</div>
            @if($proximaMensal)
                <div class="sr-kpi-num">{{ $diasSemana[$proximaMensal->dayOfWeek] }} {{ $proximaMensal->format('d/m') }}</div>
                <div class="sr-kpi-txt">{{ $tenantModel->strategy_monthly_agenda ? 'Pauta fixa: ' . \Illuminate\Support\Str::limit($tenantModel->strategy_monthly_agenda, 80) : 'Diagnóstico geral do mês, de manhã.' }}</div>
            @else
                <div class="sr-kpi-num">Desligada</div>
                <div class="sr-kpi-txt">Ligue para a diretoria se reunir sozinha na 1ª segunda-feira de cada mês.</div>
            @endif
            <a href="#sr-config" class="sr-link" data-abrir-config><i class="fas fa-cog"></i> Configurar atas e agenda</a>
        </div>
    </div>
</div>

{{-- ═══ Reuniões + como funciona + configurações ═══════════════════════════ --}}
<div class="row g-3">
    <div class="col-lg-8">
        <div class="sr-card">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 6px;">
                <h2 style="margin: 0; color: #0f172a; font-size: 1.25rem; font-weight: 800;">Reuniões</h2>
                @if($rows->isNotEmpty())
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;" role="group" aria-label="Filtrar reuniões">
                        <button type="button" class="sr-filtro ativo" data-filtro="todas">Todas</button>
                        <button type="button" class="sr-filtro" data-filtro="pendentes">Com ações pendentes</button>
                        <button type="button" class="sr-filtro" data-filtro="automaticas">Automáticas</button>
                    </div>
                @endif
            </div>

            @if($rows->isEmpty())
                <div style="text-align: center; padding: 36px 10px 20px;">
                    <img src="{{ asset('img/bruce/bruceia-icone-128.png') }}" alt="" style="width: 56px; height: 56px; border-radius: 16px; margin-bottom: 14px;">
                    <div style="color: #0f172a; font-weight: 800; font-size: 1.1rem;">Nenhuma reunião ainda</div>
                    <div style="color: #64748b; font-size: .9rem; margin-top: 6px;">Escreva uma pauta acima e convoque a primeira. Em alguns minutos a diretoria debate e propõe até três ações.</div>
                </div>
            @else
                <div id="sr-lista">
                    @foreach($rows as $i => $r)
                        @php
                            $s = $r['session'];
                            $cor = ['decidir' => '#f59e0b', 'andamento' => '#6366f1', 'sem_sintese' => '#94a3b8'][$r['badge']] ?? '#10b981';
                            $selo = ['decidir' => 'Decidir', 'andamento' => 'Em reunião', 'sem_sintese' => 'Sem síntese'][$r['badge']] ?? 'Concluída';
                            $resumo = $r['acoes'] === 0 ? 'sem ações' : $r['acoes'] . ($r['acoes'] === 1 ? ' ação' : ' ações')
                                . ($r['pendentes'] ? ' · ' . $r['pendentes'] . ' aguardando' : '')
                                . ($r['aprovadas'] ? ' · ' . $r['aprovadas'] . ($r['aprovadas'] === 1 ? ' aprovada' : ' aprovadas') : '')
                                . ($r['descartadas'] ? ' · ' . $r['descartadas'] . ($r['descartadas'] === 1 ? ' descartada' : ' descartadas') : '');
                        @endphp
                        <a href="{{ route('strategy-room.show', $s->id) }}{{ $r['pendentes'] ? '#sr-decisao' : '' }}"
                           class="sr-row {{ $i >= 8 ? 'sr-mais' : '' }}"
                           data-pendentes="{{ $r['pendentes'] ? 1 : 0 }}" data-automatica="{{ $r['automatica'] ? 1 : 0 }}"
                           @if($i >= 8) hidden @endif>
                            <span class="sr-row-dot" style="background: {{ $cor }};"></span>
                            <span style="flex: 1; min-width: 0;">
                                <span class="sr-row-titulo" style="display: block;">{{ \Illuminate\Support\Str::limit($r['titulo'], 90) }}</span>
                                <span class="sr-row-meta" style="display: block;">{{ $s->created_at->format('d/m · H:i') }} · {{ $r['origem'] }} · {{ $resumo }}</span>
                            </span>
                            <span class="sr-selo sr-selo-{{ $r['badge'] }}">{{ $selo }}</span>
                        </a>
                    @endforeach
                </div>
                <div id="sr-vazio-filtro" hidden style="color: #64748b; font-size: .9rem; padding: 18px 0 6px;">Nenhuma reunião neste filtro.</div>
                @if($rows->count() > 8)
                    <button type="button" class="sr-link" id="sr-ver-todas">Ver todas as reuniões ({{ $rows->count() }}) <i class="fas fa-arrow-down"></i></button>
                @endif
            @endif
        </div>
    </div>

    <div class="col-lg-4" style="display: flex; flex-direction: column; gap: 16px;">
        <div class="sr-card" style="height: auto;">
            <h2 style="margin: 0 0 16px; color: #0f172a; font-size: 1.1rem; font-weight: 800;">Como funciona</h2>
            @php
                $passos = [
                    ['#10b981', 'A equipe fala', $equipe->pluck('name')->join(', ', ' e ') . ' consultam os dados de cada área.'],
                    ['#ec4899', 'Debate', 'Cada uma reage a uma colega: concorda, discorda ou complementa.'],
                    ['#FF7A1A', 'Bruce decide', 'A BruceIA propõe até 3 ações com prazo. Você aprova, ajusta ou descarta.'],
                    ['#3b82f6', 'Ata por e-mail', 'O PDF da reunião chega para a diretoria.'],
                ];
            @endphp
            @foreach($passos as $n => [$cor, $titulo, $texto])
                <div class="sr-passo">
                    <span class="sr-passo-n" style="border-color: {{ $cor }}; color: {{ $cor }};">{{ $n + 1 }}</span>
                    <div>
                        <div style="color: #0f172a; font-weight: 700; font-size: .92rem;">{{ $titulo }}</div>
                        <div style="color: #64748b; font-size: .83rem; line-height: 1.45; margin-top: 2px;">{{ $texto }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        <details class="sr-card sr-config" id="sr-config" style="height: auto;" @if($errors->has('ata_emails') || $errors->has('monthly_agenda')) open @endif>
            <summary style="display: flex; align-items: center; gap: 12px;">
                <span style="width: 38px; height: 38px; border-radius: 12px; background: #eef2ff; color: #4f46e5; display: flex; align-items: center; justify-content: center; flex: none;"><i class="fas fa-file-signature"></i></span>
                <span style="flex: 1; min-width: 0;">
                    <span style="display: block; color: #0f172a; font-weight: 800; font-size: 1rem;">Atas e reunião mensal</span>
                    <span style="display: block; color: #64748b; font-size: .8rem; line-height: 1.4; margin-top: 2px;">
                        Atas para {{ $ataPara ? \Illuminate\Support\Str::limit(implode(', ', $ataPara), 60) : 'ninguém ainda' }} · mensal {{ ($tenantModel->strategy_monthly_enabled ?? false) ? 'ligada' : 'desligada' }}
                    </span>
                </span>
                <i class="fas fa-chevron-down sr-config-seta" style="color: #94a3b8; transition: transform .15s ease;"></i>
            </summary>
            <div style="margin-top: 18px; padding-top: 18px; border-top: 1px solid #e2e8f0;">
                @if($canConfig)
        <form action="{{ route('strategy-room.settings') }}" method="POST" style="margin: 0;">
            @csrf
            <div class="row g-4">
                <div class="col-12">
                    <label for="sr-ata-emails" style="display: block; color: #1e293b; font-weight: 800; font-size: 0.92rem; margin-bottom: 4px;">Quem recebe as atas</label>
                    <div style="color: #64748b; font-size: 0.82rem; margin-bottom: 8px;">Um e-mail por linha (até {{ \App\Services\StrategyRoom\StrategyMinutesService::MAX_RECIPIENTS }}). Ex.: presidente, tesoureiro, coordenação.</div>
                    <textarea id="sr-ata-emails" name="ata_emails" rows="4" maxlength="2000"
                              placeholder="presidencia@suaong.org.br&#10;tesouraria@suaong.org.br"
                              style="width: 100%; border: 1px solid #cbd5e1; border-radius: 12px; padding: 10px 12px; font-size: 0.92rem; resize: vertical;">{{ old('ata_emails', implode("\n", (array) ($tenantModel->strategy_ata_emails ?? []))) }}</textarea>
                    @if(empty($tenantModel->strategy_ata_emails) && $ataPara)
                        <div style="color: #64748b; font-size: 0.8rem; margin-top: 6px;">Sem lista, a ata vai para <strong>{{ implode(', ', $ataPara) }}</strong>.</div>
                    @endif
                </div>
                <div class="col-12">
                    <label style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer;">
                        <input type="hidden" name="monthly_enabled" value="0">
                        <input type="checkbox" name="monthly_enabled" value="1" {{ old('monthly_enabled', $tenantModel->strategy_monthly_enabled ?? false) ? 'checked' : '' }}
                               style="width: 20px; height: 20px; margin-top: 2px; accent-color: #4f46e5; flex: none;">
                        <span>
                            <span style="display: block; color: #1e293b; font-weight: 800; font-size: 0.92rem;">Reunião mensal automática</span>
                            <span style="display: block; color: #64748b; font-size: 0.82rem; line-height: 1.5;">Na 1ª segunda-feira de cada mês, de manhã, a diretoria se reúne sozinha e a ata chega por e-mail.</span>
                        </span>
                    </label>
                    <label for="sr-monthly-agenda" style="display: block; color: #475569; font-weight: 800; font-size: 0.82rem; margin: 16px 0 6px;">Pauta fixa da reunião mensal <span style="color: #94a3b8; font-weight: 600;">(opcional)</span></label>
                    <input id="sr-monthly-agenda" type="text" name="monthly_agenda" maxlength="500"
                           value="{{ old('monthly_agenda', $tenantModel->strategy_monthly_agenda ?? '') }}"
                           placeholder="Ex.: Como estamos em relação às metas do ano?"
                           style="width: 100%; border: 1px solid #cbd5e1; border-radius: 12px; padding: 10px 12px; font-size: 0.92rem;">
                </div>
            </div>
            <div style="text-align: right; margin-top: 18px;">
                <button type="submit" style="background: #4f46e5; color: white; border: none; padding: 11px 22px; border-radius: 12px; font-weight: 900; font-size: 0.9rem; cursor: pointer;">
                    <i class="fas fa-save"></i> Salvar
                </button>
            </div>
        </form>
                @else
                    <div style="color: #64748b; font-size: .88rem;">Só a administração da organização muda essas configurações.</div>
                @endif
            </div>
        </details>
    </div>
</div>

<script>
(function () {
    // Temas prontos preenchem a pauta
    document.querySelectorAll('.sr-tema').forEach(function (b) {
        b.addEventListener('click', function () {
            var t = document.getElementById('sr-agenda');
            t.value = b.dataset.tema;
            t.focus();
        });
    });

    // Filtros da lista de reuniões
    var lista = document.getElementById('sr-lista');
    var verTodas = document.getElementById('sr-ver-todas');
    var mostrarTodas = false;
    function aplicar(filtro) {
        if (!lista) return;
        var visiveis = 0;
        lista.querySelectorAll('.sr-row').forEach(function (r, i) {
            var ok = filtro === 'todas' || (filtro === 'pendentes' && r.dataset.pendentes === '1') || (filtro === 'automaticas' && r.dataset.automatica === '1');
            var cabe = mostrarTodas || filtro !== 'todas' || !r.classList.contains('sr-mais');
            r.hidden = !(ok && cabe);
            if (!r.hidden) visiveis++;
        });
        document.getElementById('sr-vazio-filtro').hidden = visiveis > 0;
        if (verTodas) verTodas.hidden = mostrarTodas || filtro !== 'todas';
    }
    document.querySelectorAll('.sr-filtro').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('.sr-filtro').forEach(function (x) { x.classList.remove('ativo'); });
            b.classList.add('ativo');
            aplicar(b.dataset.filtro);
        });
    });
    if (verTodas) verTodas.addEventListener('click', function () { mostrarTodas = true; aplicar('todas'); });

    // "Configurar" abre o painel de atas
    var cfg = document.getElementById('sr-config');
    function abrirCfg() { if (cfg) { cfg.open = true; cfg.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }
    document.querySelectorAll('[data-abrir-config]').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); abrirCfg(); });
    });
    if (location.hash === '#sr-config') abrirCfg();
})();
</script>
@endsection

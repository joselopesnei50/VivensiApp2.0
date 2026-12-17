@extends('layouts.app')
@section('title', 'Agente SDR')

@section('content')
@php
    $kinds = \App\Models\Sdr\SdrTarget::KINDS;
    $statuses = \App\Models\Sdr\SdrTarget::STATUSES;
    $kindColor = ['ong' => ['#ecfdf5', '#065f46'], 'orgao' => ['#eff6ff', '#1e40af'], 'lead' => ['#fef3c7', '#92400e']];
    $channels = ['email' => 'E-mail', 'whatsapp' => 'WhatsApp', 'ligacao' => 'Ligação'];
    $actIcon = ['plano' => 'fa-chess', 'pesquisa' => 'fa-magnifying-glass', 'qualificacao' => 'fa-filter', 'diagnostico' => 'fa-file-signature',
        'abordagem' => 'fa-pen-nib', 'aprovacao' => 'fa-check', 'envio' => 'fa-paper-plane', 'relatorio' => 'fa-chart-line', 'erro' => 'fa-triangle-exclamation'];
    $waiting = $queue->count();
    $tabUrl = fn ($t) => route('admin.sdr.index', ['aba' => $t]);
    $c = $plan?->content ?? [];
    $busyText = ['plano' => 'refazendo o plano com o seu ajuste', 'rodada' => 'montando o plano (se faltar), pesquisando organizações e escrevendo as abordagens'];
@endphp
<style>
    .sdr-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px 22px}
    .sdr-chip{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:3px 10px;font-size:.72rem;font-weight:700;background:#f1f5f9;color:#475569}
    .sdr-tabs{display:flex;gap:6px;flex-wrap:wrap;border-bottom:1px solid #e2e8f0;margin:18px 0 20px}
    .sdr-tabs a{padding:10px 14px;font-weight:700;font-size:.9rem;color:#64748b;text-decoration:none;border-bottom:3px solid transparent;margin-bottom:-1px}
    .sdr-tabs a.on{color:#4338ca;border-bottom-color:#4f46e5}
    .sdr-tabs .n{background:#4f46e5;color:#fff;border-radius:10px;padding:0 7px;font-size:.7rem;margin-left:4px}
    .sdr-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
    @media(max-width:760px){.sdr-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
    .sdr-stat{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:12px 16px}
    .sdr-stat b{display:block;font-size:1.5rem;color:#0f172a;line-height:1.1}
    .sdr-stat span{font-size:.76rem;color:#64748b}
    .sdr-ed{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;font-size:.84rem}
    .sdr-msg{white-space:pre-wrap;font-family:inherit;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px;font-size:.88rem;margin:0}
    .sdr-dot{width:10px;height:10px;border-radius:50%;background:#cbd5e1;display:inline-block}
    .sdr-dot.on{background:#10b981;box-shadow:0 0 0 4px rgba(16,185,129,.15)}
    .sdr-act{display:flex;gap:12px;padding:10px 0;border-bottom:1px solid #f1f5f9;font-size:.86rem}
    .sdr-act i{width:28px;height:28px;border-radius:8px;background:#eef2ff;color:#4f46e5;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
    .sdr-act.erro i{background:#fef2f2;color:#b91c1c}
    .sdr-busy{display:flex;gap:12px;align-items:center;background:#eef2ff;border:1px solid #c7d2fe;color:#3730a3;border-radius:14px;padding:12px 16px;margin-bottom:12px;font-size:.9rem}
    .sdr-spin{width:18px;height:18px;border:3px solid #c7d2fe;border-top-color:#4f46e5;border-radius:50%;animation:sdrspin .8s linear infinite;flex-shrink:0}
    @keyframes sdrspin{to{transform:rotate(360deg)}}
    .sdr-grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
    @media(max-width:980px){.sdr-grid3{grid-template-columns:1fr}}
    .sdr-box h6{font-size:.72rem;text-transform:uppercase;letter-spacing:1px;color:#64748b;font-weight:800;margin-bottom:10px}
    .sdr-box p{font-size:.86rem;margin-bottom:10px;color:#334155}
    .sdr-meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
    .sdr-meta div{background:#f8fafc;border-radius:10px;padding:8px 10px}
    .sdr-meta b{display:block;font-size:1.25rem;color:#4338ca}
    .sdr-meta span{font-size:.74rem;color:#64748b}
    .sdr-rep{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:10px;padding-top:10px;border-top:1px solid #f1f5f9;font-size:.82rem;color:#475569}
    .sdr-rep input{max-width:230px}
</style>

<div class="mb-3">
    <div style="font-size:.68rem;color:#94a3b8;text-transform:uppercase;letter-spacing:1.5px;font-weight:600;margin-bottom:4px;">Admin / Marketing & Vendas</div>
    <h2 class="fw-800 mb-0" style="font-size:1.6rem;color:#0f172a;line-height:1.2;">Agente SDR</h2>
</div>

{{-- Estado do agente --}}
<div class="sdr-card mb-3">
    <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="flex-grow-1" style="min-width:240px">
            <div class="d-flex align-items-center gap-2 fw-800" style="font-size:1.05rem;color:#0f172a">
                <span class="sdr-dot {{ $enabled ? 'on' : '' }}"></span>
                {{ $enabled ? 'Ligado: trabalha sozinho' : 'Desligado' }}
            </div>
            <div class="text-muted small mt-1">
                @if($enabled)
                    Pesquisa nos dias úteis às 8h20 · contatos novos a cada 2 horas · plano novo toda segunda · retornos para quem não respondeu. Você só aprova o que sai.
                @else
                    Ao ligar, ele monta o plano da semana e já sai pesquisando. Nada é enviado sem a sua aprovação.
                @endif
            </div>
            @if($lastRun)<div class="text-muted small">Última rodada: {{ $lastRun->created_at->format('d/m \à\s H:i') }}</div>@endif
            @unless($canSend)
                <div class="small mt-1" style="color:#92400e"><i class="fas fa-envelope me-1"></i> Envio de e-mail desligado até existir a caixa de prospecção: as mensagens aprovadas ficam prontas para copiar.</div>
            @endunless
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if($enabled)
                <form method="POST" action="{{ route('admin.sdr.run') }}">@csrf<button class="btn btn-outline-primary fw-bold rounded-3" @disabled($busy)><i class="fas fa-play me-1"></i> Rodar agora</button></form>
            @endif
            <form method="POST" action="{{ route('admin.sdr.toggle') }}">
                @csrf
                <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                <button class="btn {{ $enabled ? 'btn-outline-secondary' : 'btn-primary' }} fw-bold rounded-3">{{ $enabled ? 'Desligar' : 'Ligar o agente' }}</button>
            </form>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.sdr.settings') }}" class="sdr-rep">
        @csrf
        <i class="fab fa-whatsapp" style="color:#16a34a"></i>
        <span>Relatórios no WhatsApp para</span>
        <input name="report_phones" class="form-control form-control-sm" value="{{ implode(', ', $reportPhones) }}" placeholder="16 95782-9177" aria-label="Número que recebe os relatórios">
        <button class="btn btn-sm btn-outline-secondary rounded-3">Salvar</button>
        @unless($botOn)<span style="color:#b45309">O bot interno está desligado: os relatórios ficam só aqui e no e-mail.</span>@endunless
    </form>
</div>

@if($busy)
    @php $secs = max(0, now()->timestamp - (int) ($busy['at'] ?? now()->timestamp)); @endphp
    <div class="sdr-busy">
        <div class="sdr-spin"></div>
        <div>
            <b>O agente está trabalhando:</b> {{ $busyText[$busy['what'] ?? 'rodada'] ?? 'trabalhando' }}.
            <span class="text-muted">Começou há {{ $secs < 60 ? $secs . ' s' : intdiv($secs, 60) . ' min' }}. A página atualiza sozinha quando terminar.</span>
            @if($secs > 600)<div class="small mt-1" style="color:#b45309">Está demorando mais que o normal. Se continuar, confira se a fila do servidor está rodando.</div>@endif
        </div>
    </div>
@endif
@foreach(['success' => ['#ecfdf5', '#065f46', '#a7f3d0'], 'error' => ['#fef2f2', '#991b1b', '#fecaca']] as $k => $col)
    @if(session($k))
        <div style="background:{{ $col[0] }};color:{{ $col[1] }};border:1px solid {{ $col[2] }};padding:12px 16px;border-radius:12px;margin-bottom:12px;font-weight:700;font-size:.88rem;">{{ session($k) }}</div>
    @endif
@endforeach
@if($errors->any())
    <div style="background:#fef2f2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:12px;margin-bottom:12px;font-size:.88rem;">{{ $errors->first() }}</div>
@endif
@if($lastError && !$busy)
    <div style="background:#fef2f2;color:#991b1b;border:1px solid #fecaca;padding:10px 16px;border-radius:12px;margin-bottom:12px;font-size:.86rem;">
        <i class="fas fa-triangle-exclamation me-1"></i> <b>Último problema ({{ $lastError->created_at->format('d/m H:i') }}):</b> {{ $lastError->summary }}
    </div>
@endif

<div class="sdr-stats">
    <div class="sdr-stat"><b>{{ $waiting }}</b><span>para você aprovar</span></div>
    <div class="sdr-stat"><b>{{ $week['encontradas'] }}</b><span>organizações encontradas na semana</span></div>
    <div class="sdr-stat"><b>{{ $week['abordadas'] }}</b><span>abordadas na semana</span></div>
    <div class="sdr-stat"><b>{{ $week['responderam'] }}</b><span>responderam na semana</span></div>
</div>

<nav class="sdr-tabs">
    <a href="{{ $tabUrl('aprovar') }}" class="{{ $tab === 'aprovar' ? 'on' : '' }}">Para aprovar @if($waiting)<span class="n">{{ $waiting }}</span>@endif</a>
    <a href="{{ $tabUrl('plano') }}" class="{{ $tab === 'plano' ? 'on' : '' }}">Plano da semana</a>
    <a href="{{ $tabUrl('organizacoes') }}" class="{{ $tab === 'organizacoes' ? 'on' : '' }}">Organizações</a>
    <a href="{{ $tabUrl('atividade') }}" class="{{ $tab === 'atividade' ? 'on' : '' }}">Atividade</a>
</nav>

@if($tab === 'aprovar')
    @forelse($queue as $t)
        <form method="POST" action="{{ route('admin.sdr.approve', $t->id) }}" class="sdr-card mb-3" id="t-{{ $t->id }}">
            @csrf
            <div class="mb-2">
                <span class="sdr-chip" style="background:{{ $kindColor[$t->kind][0] ?? '#f1f5f9' }};color:{{ $kindColor[$t->kind][1] ?? '#475569' }}">{{ $kinds[$t->kind] ?? $t->kind }}</span>
                @if($t->kind !== 'lead')<span class="sdr-chip">Nota {{ $t->score }}</span>@endif
                @if($t->followups)<span class="sdr-chip" style="background:#fdf4ff;color:#86198f">Retorno {{ $t->followups }}: ainda não respondeu</span>@endif
                <h5 class="fw-800 mb-0 mt-2" style="color:#0f172a">{{ $t->name }}</h5>
                @php $meta = array_filter([trim($t->city . ($t->uf ? ' - ' . $t->uf : '')), $t->email, $t->phone]); @endphp
                <div class="text-muted small">
                    {{ implode(' · ', $meta) }}
                    @if($t->website){{ $meta ? ' · ' : '' }}<a href="{{ $t->website }}" target="_blank" rel="noopener noreferrer nofollow">site</a>@endif
                </div>
            </div>
            @if($t->score_reasons)
                <div class="small text-muted mb-2"><i class="fas fa-lightbulb me-1" style="color:#f59e0b"></i>{{ implode(' · ', $t->score_reasons) }}</div>
            @endif
            @if($t->kind === 'lead' && $t->snippet)
                <div class="sdr-ed mb-2"><b>O que sabemos do contato:</b> {{ $t->snippet }}</div>
            @endif
            @if($t->diagnosis)
                <div class="sdr-ed mb-3">
                    <div class="fw-bold mb-1"><i class="fas fa-gift me-1" style="color:#4f46e5"></i> Editais abertos que combinam com ela</div>
                    @foreach($t->diagnosis as $d)
                        <div class="mb-1">• @if(!empty($d['link']))<a href="{{ $d['link'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ $d['titulo'] }}</a>@else{{ $d['titulo'] }}@endif
                            <span class="text-muted">@if(!empty($d['prazo'])) · até {{ $d['prazo'] }}@endif @if(!empty($d['valor'])) · {{ $d['valor'] }}@endif</span></div>
                    @endforeach
                </div>
            @endif
            <div class="row g-2 mb-2">
                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">Canal</label>
                    <select name="approach_channel" class="form-select form-select-sm">@foreach($channels as $k => $l)<option value="{{ $k }}" @selected($t->approach_channel === $k)>{{ $l }}</option>@endforeach</select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold mb-1">E-mail</label>
                    <input name="email" type="email" class="form-control form-control-sm" value="{{ $t->email }}" placeholder="sem e-mail">
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold mb-1">Assunto</label>
                    <input name="approach_subject" class="form-control form-control-sm" value="{{ $t->approach_subject }}" maxlength="150">
                </div>
            </div>
            <label class="form-label small fw-bold mb-1">Mensagem</label>
            <textarea name="approach_body" class="form-control" rows="9" maxlength="3000" required>{{ $t->approach_body }}</textarea>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button class="btn btn-primary fw-bold rounded-3"><i class="fas fa-check me-1"></i> {{ $canSend && $t->approach_channel === 'email' ? 'Aprovar e enviar' : 'Aprovar' }}</button>
                <button class="btn btn-outline-secondary rounded-3" formaction="{{ route('admin.sdr.rewrite', $t->id) }}" formnovalidate><i class="fas fa-rotate me-1"></i> Escrever de novo</button>
                <button class="btn btn-outline-danger rounded-3" formaction="{{ route('admin.sdr.discard', $t->id) }}" formnovalidate onclick="return confirm('Descartar esta organização? O agente não volta a ela.')"><i class="fas fa-xmark me-1"></i> Descartar</button>
            </div>
        </form>
    @empty
        <div class="sdr-card text-muted">
            Nada para aprovar agora.
            @if(!$enabled) Ligue o agente para ele começar. @elseif($busy) Ele está trabalhando: as abordagens aparecem aqui quando terminar. @else A próxima rodada é automática; se quiser, clique em "Rodar agora". @endif
        </div>
    @endforelse

    @if($ready->count())
        <h5 class="fw-800 mt-4 mb-1">Prontas para enviar</h5>
        <p class="text-muted small">Copie a mensagem, envie pelo canal indicado e marque como enviada. Ela entra no funil de vendas.</p>
        @foreach($ready as $t)
            <div class="sdr-card mb-3">
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                    <span class="sdr-chip" style="background:{{ $kindColor[$t->kind][0] ?? '#f1f5f9' }};color:{{ $kindColor[$t->kind][1] ?? '#475569' }}">{{ $kinds[$t->kind] ?? $t->kind }}</span>
                    <b>{{ $t->name }}</b>
                    <span class="text-muted small">{{ $channels[$t->approach_channel] ?? 'E-mail' }} · {{ $t->email ?: $t->phone ?: 'sem contato' }}</span>
                </div>
                @if($t->approach_subject)<div class="small mb-1"><b>Assunto:</b> {{ $t->approach_subject }}</div>@endif
                <pre class="sdr-msg" id="msg-{{ $t->id }}">{{ $t->approach_body }}</pre>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-3" data-copy="msg-{{ $t->id }}"><i class="fas fa-copy me-1"></i> Copiar mensagem</button>
                    @if($t->kind === 'lead' && $t->phone)
                        <a class="btn btn-sm btn-outline-success rounded-3" target="_blank" rel="noopener" href="https://wa.me/{{ (strlen(preg_replace('/\D/', '', $t->phone)) <= 11 ? '55' : '') . preg_replace('/\D/', '', $t->phone) }}?text={{ rawurlencode($t->approach_body) }}"><i class="fab fa-whatsapp me-1"></i> Abrir no WhatsApp</a>
                    @endif
                    <form method="POST" action="{{ route('admin.sdr.sent', $t->id) }}">@csrf<button class="btn btn-sm btn-success rounded-3"><i class="fas fa-paper-plane me-1"></i> Marquei como enviada</button></form>
                </div>
            </div>
        @endforeach
    @endif

@elseif($tab === 'plano')
    @if($plan)
        <div class="sdr-card mb-3">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                @if($plan->status === 'aprovado')
                    <span class="sdr-chip" style="background:#ecfdf5;color:#065f46"><i class="fas fa-circle-check"></i> Em uso</span>
                @else
                    <span class="sdr-chip" style="background:#fef3c7;color:#92400e">Aguardando sua aprovação</span>
                @endif
                <span class="text-muted small">Semana de {{ $plan->week_start->format('d/m') }} · feito {{ $plan->created_at->format('d/m \à\s H:i') }}</span>
            </div>
            <h5 class="fw-800 mb-1" style="color:#0f172a;line-height:1.35">{{ $plan->summary }}</h5>
            @if(!empty($c['leitura']))<div class="text-muted small"><i class="fas fa-chart-simple me-1"></i>{{ $c['leitura'] }}</div>@endif
            @if($plan->feedback)<div class="small mt-2" style="color:#4338ca"><i class="fas fa-comment me-1"></i> Seu ajuste: {{ $plan->feedback }}</div>@endif
            @if($plan->status === 'proposto')
                <form method="POST" action="{{ route('admin.sdr.plan.approve', $plan->id) }}" class="mt-3">@csrf<button class="btn btn-primary fw-bold rounded-3"><i class="fas fa-check me-1"></i> Aprovar o plano</button></form>
            @endif
        </div>

        <div class="sdr-grid3 mb-3">
            <div class="sdr-card sdr-box">
                <h6>Para quem</h6>
                @forelse($c['publicos'] ?? [] as $p)
                    <p><span class="sdr-chip" style="background:{{ $kindColor[$p['tipo']][0] ?? '#f1f5f9' }};color:{{ $kindColor[$p['tipo']][1] ?? '#475569' }}">{{ $kinds[$p['tipo']] ?? $p['tipo'] }}</span><br><b>{{ $p['descricao'] }}</b><br><span class="text-muted">{{ $p['por_que'] }}</span></p>
                @empty
                    <p class="text-muted">—</p>
                @endforelse
            </div>
            <div class="sdr-card sdr-box">
                <h6>O que dizer</h6>
                @foreach(['ong' => 'ONGs', 'orgao' => 'Órgãos públicos', 'lead' => 'Contatos novos'] as $k => $l)
                    @if(!empty($c['argumentos'][$k]))<p><b>{{ $l }}:</b> {{ $c['argumentos'][$k] }}</p>@endif
                @endforeach
            </div>
            <div class="sdr-card sdr-box">
                <h6>Metas da semana</h6>
                @php $m = $c['metas'] ?? []; @endphp
                <div class="sdr-meta">
                    <div><b>{{ $m['organizacoes'] ?? 0 }}</b><span>organizações</span></div>
                    <div><b>{{ $m['abordagens'] ?? 0 }}</b><span>abordagens</span></div>
                    <div><b>{{ $m['respostas'] ?? 0 }}</b><span>respostas</span></div>
                    <div><b>{{ $m['conversas'] ?? $m['reunioes'] ?? 0 }}</b><span>conversas</span></div>
                </div>
            </div>
        </div>

        <div class="sdr-card sdr-box mb-3">
            <h6>O que ele vai buscar</h6>
            <div class="d-flex flex-wrap gap-2">
                @foreach($c['buscas'] ?? [] as $b)
                    <span class="sdr-chip" style="background:{{ $kindColor[$b['tipo']][0] ?? '#f1f5f9' }};color:{{ $kindColor[$b['tipo']][1] ?? '#475569' }}"><i class="fas fa-magnifying-glass"></i> {{ $b['termo'] }}@if($b['local']) · {{ $b['local'] }}@endif</span>
                @endforeach
            </div>
            @if(!empty($c['ideias']))
                <h6 class="mt-3">Ideias além da prospecção</h6>
                @foreach($c['ideias'] as $i)<p class="mb-1"><i class="fas fa-lightbulb me-2" style="color:#f59e0b"></i>{{ $i }}</p>@endforeach
            @endif
        </div>
    @else
        <div class="sdr-card mb-3 text-muted">
            Ainda não há plano. @if($enabled) Ele monta um na próxima rodada, ou clique em "Rodar agora". @else Ligue o agente e ele monta o plano da semana na hora. @endif
        </div>
    @endif

    <form method="POST" action="{{ route('admin.sdr.plan') }}" class="sdr-card" style="border-color:#c7d2fe">
        @csrf
        <h6 class="fw-800 mb-1">Quer mudar o plano?</h6>
        <div class="text-muted small mb-2">Diga o que mudar. Ele refaz o plano em 1 ou 2 minutos e, se ainda não pesquisou hoje, já sai pesquisando com o plano novo.</div>
        <textarea name="feedback" class="form-control mb-2" rows="2" maxlength="1500" required placeholder="Ex.: foque em Araraquara e região; inclua os CMDCAs; mais organizações de cozinha solidária">{{ old('feedback') }}</textarea>
        <button class="btn btn-primary fw-bold rounded-3" @disabled($busy)><i class="fas fa-rotate me-1"></i> Refazer o plano</button>
    </form>

@elseif($tab === 'organizacoes')
    <form method="GET" class="d-flex flex-wrap gap-2 mb-3">
        <input type="hidden" name="aba" value="organizacoes">
        <select name="tipo" class="form-select form-select-sm" style="width:auto"><option value="">Todos os tipos</option>@foreach($kinds as $k => $l)<option value="{{ $k }}" @selected($kind === $k)>{{ $l }}</option>@endforeach</select>
        <select name="status" class="form-select form-select-sm" style="width:auto"><option value="">Todas as situações</option>@foreach($statuses as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }} ({{ $counts[$k] ?? 0 }})</option>@endforeach</select>
        <button class="btn btn-sm btn-outline-secondary">Filtrar</button>
    </form>
    <div class="sdr-card p-0" style="overflow-x:auto">
        <table class="table mb-0 align-middle" style="font-size:.86rem">
            <thead><tr><th>Organização</th><th>Tipo</th><th>Nota</th><th>Situação</th><th></th></tr></thead>
            <tbody>
            @forelse($orgs as $t)
                <tr>
                    <td><b>{{ $t->name }}</b><div class="text-muted small">{{ trim($t->city . ($t->uf ? ' - ' . $t->uf : '')) }} @if($t->discard_reason)· {{ $t->discard_reason }}@endif @if($t->followups)· {{ $t->followups }} retorno(s)@endif</div></td>
                    <td>{{ $kinds[$t->kind] ?? $t->kind }}</td>
                    <td>{{ $t->kind === 'lead' ? '—' : $t->score }}</td>
                    <td>{{ $statuses[$t->status] ?? $t->status }}</td>
                    <td class="text-end">
                        @if(in_array($t->status, ['enviado', 'aprovado'], true))
                            <form method="POST" action="{{ route('admin.sdr.replied', $t->id) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-success rounded-3">Respondeu</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">Nenhuma organização ainda.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $orgs->links() }}</div>

@else
    <div class="sdr-card">
        @forelse($actions as $a)
            <div class="sdr-act {{ $a->type === 'erro' ? 'erro' : '' }}">
                <i class="fas {{ $actIcon[$a->type] ?? 'fa-circle' }}"></i>
                <div class="flex-grow-1">{{ $a->summary }}</div>
                <div class="text-muted small text-nowrap">{{ $a->created_at->format('d/m H:i') }}</div>
            </div>
        @empty
            <div class="text-muted">O agente ainda não fez nada.</div>
        @endforelse
    </div>
@endif

<script>
document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
        var t = document.getElementById(b.dataset.copy).innerText;
        (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () {
            b.innerHTML = '<i class="fas fa-check me-1"></i> Copiada';
        }).catch(function () {
            var r = document.createRange(); r.selectNodeContents(document.getElementById(b.dataset.copy));
            var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
        });
    });
});
@if($busy)
// o agente está trabalhando: confere a cada 8 s e recarrega quando terminar
(function poll() {
    setTimeout(function () {
        fetch('{{ route('admin.sdr.status') }}', {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (j) { if (!j.busy) { location.reload(); } else { poll(); } })
            .catch(poll);
    }, 8000);
})();
@endif
</script>
@endsection

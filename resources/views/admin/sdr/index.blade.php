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
@endphp
<style>
    .sdr-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px 22px}
    .sdr-chip{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:3px 10px;font-size:.72rem;font-weight:700;background:#f1f5f9;color:#475569}
    .sdr-tabs{display:flex;gap:6px;flex-wrap:wrap;border-bottom:1px solid #e2e8f0;margin:18px 0 20px}
    .sdr-tabs a{padding:10px 14px;font-weight:700;font-size:.9rem;color:#64748b;text-decoration:none;border-bottom:3px solid transparent;margin-bottom:-1px}
    .sdr-tabs a.on{color:#4338ca;border-bottom-color:#4f46e5}
    .sdr-tabs .n{background:#4f46e5;color:#fff;border-radius:10px;padding:0 7px;font-size:.7rem;margin-left:4px}
    .sdr-stat{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:12px 16px;min-width:130px}
    .sdr-stat b{display:block;font-size:1.4rem;color:#0f172a}
    .sdr-stat span{font-size:.76rem;color:#64748b}
    .sdr-ed{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;font-size:.84rem}
    .sdr-msg{white-space:pre-wrap;font-family:inherit;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px;font-size:.88rem;margin:0}
    .sdr-state{display:inline-flex;align-items:center;gap:6px;font-weight:700;font-size:.85rem;color:#64748b}
    .sdr-state span{width:9px;height:9px;border-radius:50%;background:#cbd5e1}
    .sdr-state.on{color:#047857}.sdr-state.on span{background:#10b981}
    .sdr-act{display:flex;gap:12px;padding:10px 0;border-bottom:1px solid #f1f5f9;font-size:.86rem}
    .sdr-act i{width:28px;height:28px;border-radius:8px;background:#eef2ff;color:#4f46e5;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
    .sdr-act.erro i{background:#fef2f2;color:#b91c1c}
</style>

<div class="d-flex align-items-start gap-3 mb-3 flex-wrap">
    <div class="flex-grow-1" style="min-width:0;">
        <div style="font-size:.68rem;color:#94a3b8;text-transform:uppercase;letter-spacing:1.5px;font-weight:600;margin-bottom:4px;">Admin / Marketing & Vendas</div>
        <h2 class="fw-800 mb-0" style="font-size:1.6rem;color:#0f172a;line-height:1.2;">Agente SDR</h2>
        <p class="text-muted mb-0 mt-1" style="font-size:.85rem;">Ele monta o plano da semana, pesquisa organizações, prepara o diagnóstico de editais e a abordagem de cada uma. Você aprova antes de sair qualquer mensagem.</p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-shrink-0 flex-wrap">
        <form method="POST" action="{{ route('admin.sdr.run') }}">@csrf<button class="btn btn-outline-primary fw-bold rounded-3"><i class="fas fa-play me-1"></i> Trabalhar agora</button></form>
        <form method="POST" action="{{ route('admin.sdr.toggle') }}" class="d-flex align-items-center gap-2">
            @csrf
            <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
            <span class="sdr-state {{ $enabled ? 'on' : '' }}"><span></span>{{ $enabled ? 'Ligado' : 'Desligado' }}</span>
            <button class="btn {{ $enabled ? 'btn-outline-secondary' : 'btn-primary' }} fw-bold rounded-3">{{ $enabled ? 'Desligar' : 'Ligar o agente' }}</button>
        </form>
    </div>
</div>

@foreach(['success' => ['#ecfdf5', '#065f46', '#a7f3d0'], 'error' => ['#fef2f2', '#991b1b', '#fecaca']] as $k => $col)
    @if(session($k))
        <div style="background:{{ $col[0] }};color:{{ $col[1] }};border:1px solid {{ $col[2] }};padding:12px 16px;border-radius:12px;margin-bottom:12px;font-weight:700;font-size:.88rem;">{{ session($k) }}</div>
    @endif
@endforeach
@if($errors->any())
    <div style="background:#fef2f2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:12px;margin-bottom:12px;font-size:.88rem;">{{ $errors->first() }}</div>
@endif
@unless($canSend)
    <div style="background:#fffbeb;color:#92400e;border:1px solid #fde68a;padding:10px 16px;border-radius:12px;margin-bottom:12px;font-size:.85rem;">
        <i class="fas fa-envelope me-1"></i> O envio de e-mail do agente está desligado até existir uma caixa só para prospecção. As abordagens aprovadas ficam prontas para copiar e enviar à mão.
    </div>
@endunless

<div class="d-flex gap-2 flex-wrap">
    <div class="sdr-stat"><b>{{ $waiting }}</b><span>para você aprovar</span></div>
    <div class="sdr-stat"><b>{{ $week['encontradas'] }}</b><span>encontradas na semana</span></div>
    <div class="sdr-stat"><b>{{ $week['abordadas'] }}</b><span>abordadas na semana</span></div>
    <div class="sdr-stat"><b>{{ $week['responderam'] }}</b><span>responderam na semana</span></div>
    <div class="sdr-stat"><b>{{ $approved ? 'Aprovado' : ($plan ? 'Aguardando' : '—') }}</b><span>plano da semana</span></div>
</div>

<nav class="sdr-tabs">
    <a href="{{ $tabUrl('aprovar') }}" class="{{ $tab === 'aprovar' ? 'on' : '' }}">Para aprovar @if($waiting)<span class="n">{{ $waiting }}</span>@endif</a>
    <a href="{{ $tabUrl('plano') }}" class="{{ $tab === 'plano' ? 'on' : '' }}">Plano da semana @if($plan && $plan->status === 'proposto')<span class="n">!</span>@endif</a>
    <a href="{{ $tabUrl('organizacoes') }}" class="{{ $tab === 'organizacoes' ? 'on' : '' }}">Organizações</a>
    <a href="{{ $tabUrl('atividade') }}" class="{{ $tab === 'atividade' ? 'on' : '' }}">Atividade</a>
</nav>

@if($tab === 'aprovar')
    @if(!$approved)
        <div class="sdr-card mb-3" style="border-color:#c7d2fe;background:#eef2ff">
            <b>O agente só pesquisa organizações novas com um plano aprovado.</b>
            <a href="{{ $tabUrl('plano') }}" class="ms-1">{{ $plan ? 'Ver o plano proposto' : 'Gerar o primeiro plano' }} →</a>
        </div>
    @endif

    @forelse($queue as $t)
        <form method="POST" action="{{ route('admin.sdr.approve', $t->id) }}" class="sdr-card mb-3" id="t-{{ $t->id }}">
            @csrf
            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <div class="flex-grow-1" style="min-width:0">
                    <span class="sdr-chip" style="background:{{ $kindColor[$t->kind][0] ?? '#f1f5f9' }};color:{{ $kindColor[$t->kind][1] ?? '#475569' }}">{{ $kinds[$t->kind] ?? $t->kind }}</span>
                    @if($t->kind !== 'lead')<span class="sdr-chip">Nota {{ $t->score }}</span>@endif
                    <h5 class="fw-800 mb-0 mt-2" style="color:#0f172a">{{ $t->name }}</h5>
                    @php $meta = array_filter([trim($t->city . ($t->uf ? ' - ' . $t->uf : '')), $t->email, $t->phone]); @endphp
                    <div class="text-muted small">
                        {{ implode(' · ', $meta) }}
                        @if($t->website){{ $meta ? ' · ' : '' }}<a href="{{ $t->website }}" target="_blank" rel="noopener noreferrer nofollow">site</a>@endif
                    </div>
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
        <div class="sdr-card text-muted">Nada para aprovar agora. @if($approved) O agente trabalha nos dias úteis de manhã, ou clique em "Trabalhar agora". @endif</div>
    @endforelse

    @if($ready->count())
        <h5 class="fw-800 mt-4 mb-2">Prontas para enviar</h5>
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
                <span class="sdr-chip" style="{{ $plan->status === 'aprovado' ? 'background:#ecfdf5;color:#065f46' : 'background:#fef3c7;color:#92400e' }}">{{ $plan->status === 'aprovado' ? 'Aprovado' : 'Aguardando sua aprovação' }}</span>
                <span class="text-muted small">Semana de {{ $plan->week_start->format('d/m') }} · criado {{ $plan->created_at->format('d/m H:i') }}</span>
            </div>
            <h5 class="fw-800">{{ $plan->summary }}</h5>
            @if(!empty($c['leitura']))<p class="text-muted mb-3">{{ $c['leitura'] }}</p>@endif

            @if(!empty($c['publicos']))
                <h6 class="fw-800 mt-3">Públicos</h6>
                @foreach($c['publicos'] as $p)
                    <div class="mb-2"><span class="sdr-chip" style="background:{{ $kindColor[$p['tipo']][0] ?? '#f1f5f9' }};color:{{ $kindColor[$p['tipo']][1] ?? '#475569' }}">{{ $kinds[$p['tipo']] ?? $p['tipo'] }}</span> <b>{{ $p['descricao'] }}</b> <span class="text-muted">— {{ $p['por_que'] }}</span></div>
                @endforeach
            @endif
            @if(!empty($c['argumentos']))
                <h6 class="fw-800 mt-3">Argumentos</h6>
                @foreach(['ong' => 'ONGs', 'orgao' => 'Órgãos públicos', 'lead' => 'Contatos novos'] as $k => $l)
                    @if(!empty($c['argumentos'][$k]))<div class="mb-1"><b>{{ $l }}:</b> {{ $c['argumentos'][$k] }}</div>@endif
                @endforeach
            @endif
            @if(!empty($c['buscas']))
                <h6 class="fw-800 mt-3">Buscas da semana</h6>
                <div class="d-flex flex-wrap gap-2">@foreach($c['buscas'] as $b)<span class="sdr-chip">{{ $b['termo'] }}@if($b['local']) · {{ $b['local'] }}@endif</span>@endforeach</div>
            @endif
            @if(!empty($c['metas']))
                <h6 class="fw-800 mt-3">Metas</h6>
                <div class="text-muted">{{ $c['metas']['organizacoes'] ?? 0 }} organizações · {{ $c['metas']['abordagens'] ?? 0 }} abordagens · {{ $c['metas']['respostas'] ?? 0 }} respostas · {{ $c['metas']['reunioes'] ?? 0 }} reuniões</div>
            @endif
            @if(!empty($c['ideias']))
                <h6 class="fw-800 mt-3">Ideias além da prospecção</h6>
                <ul class="mb-0">@foreach($c['ideias'] as $i)<li>{{ $i }}</li>@endforeach</ul>
            @endif
            @if($plan->status === 'proposto')
                <form method="POST" action="{{ route('admin.sdr.plan.approve', $plan->id) }}" class="mt-3">@csrf<button class="btn btn-primary fw-bold rounded-3"><i class="fas fa-check me-1"></i> Aprovar o plano</button></form>
            @endif
        </div>
    @endif
    <form method="POST" action="{{ route('admin.sdr.plan') }}" class="sdr-card">
        @csrf
        <h6 class="fw-800">{{ $plan ? 'Pedir um ajuste no plano' : 'Gerar o primeiro plano' }}</h6>
        <textarea name="feedback" class="form-control mb-2" rows="3" maxlength="1500" placeholder="Ex.: foque em Araraquara e região; inclua os CMDCAs; mais organizações de cozinha solidária"></textarea>
        <button class="btn btn-outline-primary fw-bold rounded-3"><i class="fas fa-chess me-1"></i> {{ $plan ? 'Refazer o plano' : 'Gerar o plano' }}</button>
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
                    <td><b>{{ $t->name }}</b><div class="text-muted small">{{ trim($t->city . ($t->uf ? ' - ' . $t->uf : '')) }} @if($t->discard_reason)· {{ $t->discard_reason }}@endif</div></td>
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
</script>
@endsection

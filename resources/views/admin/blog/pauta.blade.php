@extends('layouts.app')

@section('content')
@php
    use App\Models\BlogPauta;
    use App\Services\Blog\BlogAutoConfig;

    $dias = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
    $chip = [
        BlogPauta::SUGERIDA   => ['#eef2ff', '#4338ca', 'fa-lightbulb'],
        BlogPauta::APROVADA   => ['#e0f2fe', '#0369a1', 'fa-check'],
        BlogPauta::ESCREVENDO => ['#fef3c7', '#92400e', 'fa-pen-nib'],
        BlogPauta::RASCUNHO   => ['#ffedd5', '#9a3412', 'fa-eye'],
        BlogPauta::AGENDADA   => ['#dcfce7', '#166534', 'fa-calendar-check'],
        BlogPauta::PUBLICADA  => ['#f1f5f9', '#334155', 'fa-globe'],
        BlogPauta::ERRO       => ['#fee2e2', '#991b1b', 'fa-triangle-exclamation'],
    ];
    $weeks = $pautas->groupBy(fn ($p) => $p->scheduled_for->copy()->startOfWeek()->format('Y-m-d'));
    $nSug = (int) ($counts[BlogPauta::SUGERIDA] ?? 0);
    $nRev = (int) ($counts[BlogPauta::RASCUNHO] ?? 0);
    $nAg  = (int) ($counts[BlogPauta::AGENDADA] ?? 0);
    $slots = array_pad($cfg['slots'], 4, ['dow' => '', 'time' => '']);
@endphp

<style>
    .pt-kpi { background: var(--ds-surface, #fff); border: 1px solid var(--ds-border, #e2e8f0); border-radius: 16px; padding: 16px 18px; height: 100%; }
    .pt-kpi .lbl { font-size: .68rem; text-transform: uppercase; letter-spacing: .8px; font-weight: 800; color: var(--ds-text-muted, #64748b); }
    .pt-kpi .val { font-size: 1.8rem; font-weight: 800; color: var(--ds-text, #0f172a); line-height: 1.1; margin-top: 6px; }
    .pt-kpi .sub { font-size: .8rem; color: var(--ds-text-muted, #64748b); }
    .pt-week { font-size: .72rem; text-transform: uppercase; letter-spacing: 1.2px; font-weight: 800; color: var(--ds-text-muted, #64748b); margin: 26px 0 10px; }
    .pt-item { display: flex; gap: 18px; background: var(--ds-surface, #fff); border: 1px solid var(--ds-border, #e2e8f0); border-radius: 18px; padding: 18px 20px; margin-bottom: 12px; }
    .pt-item.is-late { border-color: #fca5a5; }
    .pt-date { flex: none; width: 74px; text-align: center; border-radius: 14px; background: #08347a; color: #fff; padding: 10px 6px; align-self: flex-start; }
    .pt-date .d { font-size: .72rem; text-transform: uppercase; letter-spacing: 1px; color: #93c5fd; font-weight: 700; }
    .pt-date .n { font-size: 1.5rem; font-weight: 800; line-height: 1.1; }
    .pt-date .h { font-size: .75rem; color: #bfdbfe; }
    .pt-main { flex: 1; min-width: 0; }
    .pt-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: .72rem; font-weight: 800; }
    .pt-title { font-size: 1.05rem; font-weight: 800; color: var(--ds-text, #0f172a); margin: 8px 0 6px; }
    .pt-kw { display: inline-flex; align-items: center; gap: 6px; font-size: .78rem; font-weight: 600; color: #4338ca; background: #eef2ff; border-radius: 8px; padding: 3px 9px; }
    .pt-angle { font-size: .9rem; color: var(--ds-text, #334155); margin: 8px 0 4px; }
    .pt-reason { font-size: .8rem; color: var(--ds-text-muted, #64748b); }
    .pt-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
    .pt-actions form { margin: 0; }
    .pt-actions .btn { border-radius: 999px; font-weight: 700; font-size: .82rem; }
    .pt-details summary { cursor: pointer; font-size: .82rem; font-weight: 700; color: #4f46e5; margin-top: 8px; }
    .pt-details ul { margin: 8px 0 0; padding-left: 18px; font-size: .86rem; color: var(--ds-text, #334155); }
    .pt-form label { font-size: .75rem; font-weight: 700; color: var(--ds-text-muted, #64748b); margin: 10px 0 4px; display: block; }
    .pt-switch { display: flex; align-items: center; gap: 12px; }
    @media (max-width: 700px) { .pt-item { flex-direction: column; } .pt-date { width: auto; display: flex; gap: 10px; align-items: baseline; justify-content: center; } }
</style>

<div class="d-flex align-items-start gap-3 mb-4 flex-wrap">
    <div class="flex-1">
        <div style="font-size:.68rem;color:#94a3b8;text-transform:uppercase;letter-spacing:1.5px;font-weight:600;margin-bottom:4px;">
            Admin / CMS / <a href="{{ route('admin.blog.index') }}" style="color:#94a3b8;text-decoration:none;">Blog</a>
        </div>
        <h2 class="fw-800 mb-0" style="font-size:1.6rem;color:#0f172a;line-height:1.2;">Pauta do blog</h2>
        <p class="text-muted mb-0 mt-1" style="font-size:.85rem;">A IA sugere os temas, você aprova. O texto é escrito {{ $cfg['write_ahead'] }} dias antes e só vai ao ar sozinho depois que você aprovar o texto.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @if($nSug)
            <form method="POST" action="{{ route('admin.blog.pauta.approve-all') }}" onsubmit="return confirm('Aprovar as {{ $nSug }} sugestões da IA?');">@csrf
                <button class="btn btn-outline-primary fw-bold rounded-3"><i class="fas fa-check-double me-1"></i> Aprovar todas ({{ $nSug }})</button>
            </form>
        @endif
        <form method="POST" action="{{ route('admin.blog.pauta.suggest') }}">@csrf
            <button class="btn btn-primary fw-bold rounded-3" {{ $suggesting || !$emptySlots ? 'disabled' : '' }}>
                <i class="fas fa-wand-magic-sparkles me-1"></i>
                {{ $suggesting ? 'IA montando a pauta…' : ($emptySlots ? "Sugerir temas ({$emptySlots} datas livres)" : 'Pauta completa') }}
            </button>
        </form>
    </div>
</div>

@if(session('success'))<div class="alert alert-success rounded-3">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger rounded-3">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger rounded-3">{{ $errors->first() }}</div>@endif
@if($lastSuggest && empty($lastSuggest['ok']))
    <div class="alert alert-warning rounded-3"><i class="fas fa-triangle-exclamation me-1"></i> A última sugestão de pauta falhou: {{ $lastSuggest['error'] ?? 'erro desconhecido' }}. Tente de novo.</div>
@endif
@if(!$cfg['enabled'])
    <div class="alert alert-info rounded-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="fas fa-power-off me-1"></i> A pauta automática está <b>desligada</b>. Você ainda pode sugerir temas e escrever na mão; ligue para o sistema sugerir, escrever e publicar sozinho.</span>
    </div>
@endif

<div class="row g-3 mb-2">
    <div class="col-6 col-lg-3"><div class="pt-kpi" style="border-left:5px solid #4f46e5"><div class="lbl">Sugestões para aprovar</div><div class="val">{{ $nSug }}</div><div class="sub">temas propostos pela IA</div></div></div>
    <div class="col-6 col-lg-3"><div class="pt-kpi" style="border-left:5px solid #ea580c"><div class="lbl">Textos para revisar</div><div class="val">{{ $nRev }}</div><div class="sub">aprove para ir ao ar na data</div></div></div>
    <div class="col-6 col-lg-3"><div class="pt-kpi" style="border-left:5px solid #16a34a"><div class="lbl">Agendados</div><div class="val">{{ $nAg }}</div><div class="sub">publicam sozinhos na data</div></div></div>
    <div class="col-6 col-lg-3"><div class="pt-kpi" style="border-left:5px solid #0ea5e9"><div class="lbl">Datas sem tema</div><div class="val">{{ $emptySlots }}</div><div class="sub">próximos {{ $cfg['horizon'] }} dias</div></div></div>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-6">
        <details class="vivensi-card mb-0" {{ $errors->has('slots') ? 'open' : '' }}>
            <summary class="fw-bold" style="cursor:pointer"><i class="fas fa-sliders me-2 text-primary"></i>Configuração · {{ $cfg['enabled'] ? 'Ligada' : 'Desligada' }} · {{ count($cfg['slots']) }} artigo(s) por semana</summary>
            <form method="POST" action="{{ route('admin.blog.pauta.config') }}" class="pt-form mt-3">@csrf
                <div class="pt-switch form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="pt-enabled" name="enabled" value="1" {{ $cfg['enabled'] ? 'checked' : '' }}>
                    <label class="form-check-label fw-bold" for="pt-enabled" style="margin:0;color:inherit;font-size:.9rem">Pauta automática ligada</label>
                </div>
                <label>Dias e horários de publicação</label>
                @foreach($slots as $i => $s)
                    <div class="d-flex gap-2 mb-2">
                        <select name="slots[{{ $i }}][dow]" class="form-select" aria-label="Dia {{ $i + 1 }}">
                            <option value="">—</option>
                            @foreach(BlogAutoConfig::DAYS as $k => $nome)<option value="{{ $k }}" {{ (string) $s['dow'] === (string) $k ? 'selected' : '' }}>{{ $nome }}</option>@endforeach
                        </select>
                        <input type="time" name="slots[{{ $i }}][time]" class="form-control" value="{{ $s['time'] }}" aria-label="Horário {{ $i + 1 }}">
                    </div>
                @endforeach
                <div class="row g-2">
                    <div class="col-6"><label for="pt-ahead">Escrever quantos dias antes</label><input id="pt-ahead" type="number" min="2" max="14" name="write_ahead" class="form-control" value="{{ $cfg['write_ahead'] }}"></div>
                    <div class="col-6"><label for="pt-hor">Sugerir para os próximos (dias)</label><input id="pt-hor" type="number" min="7" max="60" name="horizon" class="form-control" value="{{ $cfg['horizon'] }}"></div>
                </div>
                <button class="btn btn-primary fw-bold rounded-pill mt-3"><i class="fas fa-save me-1"></i> Salvar configuração</button>
            </form>
        </details>
    </div>
    <div class="col-lg-6">
        <details class="vivensi-card mb-0">
            <summary class="fw-bold" style="cursor:pointer"><i class="fas fa-plus me-2 text-primary"></i>Incluir um tema meu na pauta</summary>
            <form method="POST" action="{{ route('admin.blog.pauta.store') }}" class="pt-form mt-3">@csrf
                <label for="new-title">Tema</label>
                <input id="new-title" name="title" class="form-control" maxlength="160" required placeholder="Ex.: Como fazer a ata de eleição da diretoria">
                <label for="new-kw">Palavra-chave (opcional)</label>
                <input id="new-kw" name="keyword" class="form-control" maxlength="120" placeholder="Ex.: ata de eleição associação">
                <label for="new-q">Perguntas do leitor (uma por linha, opcional)</label>
                <textarea id="new-q" name="questions" class="form-control" rows="2"></textarea>
                <div class="row g-2">
                    <div class="col-7"><label for="new-date">Data</label><input id="new-date" type="date" name="date" class="form-control" required value="{{ now()->addWeek()->format('Y-m-d') }}"></div>
                    <div class="col-5"><label for="new-time">Horário</label><input id="new-time" type="time" name="time" class="form-control" required value="09:00"></div>
                </div>
                <button class="btn btn-outline-primary fw-bold rounded-pill mt-3"><i class="fas fa-plus me-1"></i> Incluir e aprovar</button>
            </form>
        </details>
    </div>
</div>

@forelse($weeks as $weekStart => $items)
    <div class="pt-week">Semana de {{ \Carbon\Carbon::parse($weekStart)->format('d/m') }}</div>
    @foreach($items as $p)
        @php([$bg, $fg, $ic] = $chip[$p->status] ?? ['#f1f5f9', '#334155', 'fa-circle'])
        <div class="pt-item {{ $p->isLate() ? 'is-late' : '' }}">
            <div class="pt-date">
                <div class="d">{{ $dias[$p->scheduled_for->dayOfWeek] }}</div>
                <div class="n">{{ $p->scheduled_for->format('d/m') }}</div>
                <div class="h">{{ $p->scheduled_for->format('H:i') }}</div>
            </div>
            <div class="pt-main">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <span class="pt-chip" style="background:{{ $bg }};color:{{ $fg }}"><i class="fas {{ $ic }}"></i> {{ $p->label() }}</span>
                    @if($p->keyword)<span class="pt-kw"><i class="fas fa-magnifying-glass"></i> {{ $p->keyword }}</span>@endif
                    @if($p->source === 'manual')<span class="small text-muted">tema seu</span>@endif
                    @if($p->isLate())<span class="small fw-bold text-danger"><i class="fas fa-clock"></i> a data passou: não será publicado sem aprovação</span>@endif
                </div>
                <div class="pt-title">{{ $p->post->title ?? $p->title }}</div>
                @if($p->angle)<div class="pt-angle">{{ $p->angle }}</div>@endif
                @if($p->reason)<div class="pt-reason"><i class="fas fa-circle-info me-1"></i>{{ $p->reason }}</div>@endif
                @if($p->status === BlogPauta::ERRO && $p->error)<div class="small text-danger mt-1">{{ $p->error }}</div>@endif

                @if($p->questions)
                    <details class="pt-details"><summary>Perguntas do leitor ({{ count($p->questions) }})</summary>
                        <ul>@foreach($p->questions as $q)<li>{{ $q }}</li>@endforeach</ul>
                    </details>
                @endif

                <div class="pt-actions">
                    @if($p->status === BlogPauta::SUGERIDA)
                        <form method="POST" action="{{ route('admin.blog.pauta.approve', $p) }}">@csrf<button class="btn btn-sm btn-success"><i class="fas fa-check me-1"></i> Aprovar tema</button></form>
                    @endif
                    @if(in_array($p->status, [BlogPauta::APROVADA, BlogPauta::ERRO], true))
                        <form method="POST" action="{{ route('admin.blog.pauta.write', $p) }}">@csrf<button class="btn btn-sm btn-primary"><i class="fas fa-pen-nib me-1"></i> {{ $p->status === BlogPauta::ERRO ? 'Tentar de novo' : 'Escrever agora' }}</button></form>
                    @endif
                    @if($p->status === BlogPauta::RASCUNHO && $p->post)
                        <a href="{{ route('admin.blog.edit', $p->post_id) }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-eye me-1"></i> Revisar texto</a>
                        <form method="POST" action="{{ route('admin.blog.pauta.approve-text', $p) }}" onsubmit="return confirm('Aprovar o texto? Ele vai ao ar sozinho em {{ $p->scheduled_for->format('d/m \à\s H:i') }}.');">@csrf
                            <button class="btn btn-sm btn-success"><i class="fas fa-calendar-check me-1"></i> Aprovar e publicar em {{ $p->scheduled_for->format('d/m') }}</button></form>
                        <form method="POST" action="{{ route('admin.blog.pauta.write', $p) }}" onsubmit="return confirm('Escrever o texto de novo? O texto atual será substituído.');">@csrf<button class="btn btn-sm btn-outline-secondary"><i class="fas fa-rotate me-1"></i> Escrever de novo</button></form>
                    @endif
                    @if($p->status === BlogPauta::AGENDADA)
                        @if($p->post)<a href="{{ route('admin.blog.edit', $p->post_id) }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-eye me-1"></i> Ver texto</a>@endif
                        <form method="POST" action="{{ route('admin.blog.pauta.unschedule', $p) }}">@csrf<button class="btn btn-sm btn-outline-warning"><i class="fas fa-ban me-1"></i> Cancelar agendamento</button></form>
                    @endif
                    @if($p->status === BlogPauta::PUBLICADA && $p->post)
                        <a href="{{ route('public.blog.show', $p->post->slug) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="fas fa-up-right-from-square me-1"></i> Ver no blog</a>
                    @endif
                    @if(!in_array($p->status, [BlogPauta::PUBLICADA, BlogPauta::ESCREVENDO], true))
                        <form method="POST" action="{{ route('admin.blog.pauta.discard', $p) }}" onsubmit="return confirm('Descartar este tema?');">@csrf<button class="btn btn-sm btn-outline-danger"><i class="fas fa-xmark me-1"></i> Descartar</button></form>
                    @endif
                </div>

                @if(in_array($p->status, [BlogPauta::SUGERIDA, BlogPauta::APROVADA, BlogPauta::ERRO, BlogPauta::RASCUNHO, BlogPauta::AGENDADA], true))
                    <details class="pt-details"><summary><i class="fas fa-pen me-1"></i>{{ in_array($p->status, [BlogPauta::RASCUNHO, BlogPauta::AGENDADA], true) ? 'Mudar a data' : 'Editar tema e data' }}</summary>
                        <form method="POST" action="{{ route('admin.blog.pauta.update', $p) }}" class="pt-form">@csrf
                            <input type="hidden" name="title" value="{{ $p->title }}">
                            @unless(in_array($p->status, [BlogPauta::RASCUNHO, BlogPauta::AGENDADA], true))
                                <label for="t-{{ $p->id }}">Tema</label><input id="t-{{ $p->id }}" name="title" class="form-control" maxlength="160" value="{{ $p->title }}" required>
                                <label for="k-{{ $p->id }}">Palavra-chave</label><input id="k-{{ $p->id }}" name="keyword" class="form-control" maxlength="120" value="{{ $p->keyword }}">
                                <label for="a-{{ $p->id }}">Ângulo (o que o leitor vai conseguir fazer)</label><input id="a-{{ $p->id }}" name="angle" class="form-control" maxlength="600" value="{{ $p->angle }}">
                                <label for="q-{{ $p->id }}">Perguntas do leitor (uma por linha)</label><textarea id="q-{{ $p->id }}" name="questions" class="form-control" rows="3">{{ implode("\n", $p->questions ?? []) }}</textarea>
                            @endunless
                            <div class="row g-2">
                                <div class="col-7"><label for="d-{{ $p->id }}">Data</label><input id="d-{{ $p->id }}" type="date" name="date" class="form-control" value="{{ $p->scheduled_for->format('Y-m-d') }}" required></div>
                                <div class="col-5"><label for="h-{{ $p->id }}">Horário</label><input id="h-{{ $p->id }}" type="time" name="time" class="form-control" value="{{ $p->scheduled_for->format('H:i') }}" required></div>
                            </div>
                            <button class="btn btn-sm btn-primary rounded-pill fw-bold mt-2">Salvar</button>
                        </form>
                    </details>
                @endif
            </div>
        </div>
    @endforeach
@empty
    <div class="vivensi-card text-center py-5 mt-4">
        <i class="fas fa-calendar-alt fa-2x mb-3 d-block text-primary"></i>
        <p class="fw-bold mb-1">A pauta ainda está vazia.</p>
        <p class="text-muted mb-0">Clique em <b>Sugerir temas</b> para a IA propor os artigos das próximas semanas.</p>
    </div>
@endforelse
@endsection

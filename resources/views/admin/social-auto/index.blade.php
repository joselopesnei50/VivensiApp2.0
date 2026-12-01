@extends('layouts.app')

@section('content')
@php
    $typeIcon = ['carrossel' => 'fa-images', 'dica' => 'fa-list-check', 'frase' => 'fa-quote-left', 'data' => 'fa-calendar-day'];
    $typeLabel = $types;
    $dt = fn ($d) => $d ? $d->translatedFormat('D, d/m \à\s H:i') : '';
    $mainAccount = $accounts->firstWhere('id', $cfg['account_id']) ?? $accounts->first();
    $platformLabel = ['both' => 'Facebook e Instagram', 'instagram' => 'Só Instagram', 'facebook' => 'Só Facebook'];
@endphp

<style>
    .sa-head small{font-size:.68rem;color:#94a3b8;text-transform:uppercase;letter-spacing:1.5px;font-weight:600}
    .sa-card{background:var(--ds-surface,#fff);border:1px solid var(--ds-border,#e2e8f0);border-radius:18px;padding:18px}
    .sa-chip{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:5px 12px;font-size:.8rem;font-weight:600;border:1px solid var(--ds-border,#e2e8f0);background:var(--ds-surface,#fff);color:var(--ds-text,#0f172a)}
    .sa-chip.ok{background:rgba(16,185,129,.1);border-color:rgba(16,185,129,.3);color:#047857}
    .sa-chip.off{background:rgba(148,163,184,.12);color:#475569}
    .sa-chip.todo{background:rgba(79,70,229,.08);border-color:rgba(79,70,229,.25);color:#4338ca}
    .sa-post{display:grid;grid-template-columns:minmax(0,360px) minmax(0,1fr);gap:22px}
    @media (max-width: 900px){.sa-post{grid-template-columns:1fr}}
    .sa-main{width:100%;aspect-ratio:4/5;object-fit:cover;border-radius:14px;background:#08347a;display:block}
    .sa-thumbs{display:flex;gap:6px;margin-top:8px;overflow-x:auto}
    .sa-thumbs button{border:2px solid transparent;border-radius:8px;padding:0;background:none;flex-shrink:0;cursor:pointer}
    .sa-thumbs button.on{border-color:#4f46e5}
    .sa-thumbs img{width:54px;height:68px;object-fit:cover;border-radius:6px;display:block}
    .sa-type{display:inline-flex;align-items:center;gap:6px;font-size:.78rem;font-weight:700;color:#4338ca;background:rgba(79,70,229,.1);border-radius:8px;padding:3px 10px}
    .sa-check{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.3);border-radius:12px;padding:10px 14px;font-size:.85rem;color:#92400e}
    .sa-check ul{margin:4px 0 0;padding-left:18px}
    .sa-caption{font-size:.92rem;line-height:1.5;min-height:230px}
    .sa-row{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--ds-border-light,#f1f5f9)}
    .sa-row:last-child{border-bottom:0}
    .sa-row img{width:44px;height:55px;object-fit:cover;border-radius:6px;flex-shrink:0}
    .sa-gen{display:flex;align-items:center;gap:14px;padding:18px;border:1px dashed rgba(79,70,229,.35);border-radius:14px;background:rgba(79,70,229,.04)}
    .sa-slot td{vertical-align:middle}
    [data-theme="dark"] .sa-chip.ok{color:#6ee7b7}[data-theme="dark"] .sa-type{color:#c7d2fe}[data-theme="dark"] .sa-check{color:#fcd34d}
</style>

<div class="d-flex align-items-start gap-3 mb-4 flex-wrap sa-head">
    <div class="flex-1">
        <small>Admin / Redes sociais</small>
        <h2 class="fw-800 mb-0" style="font-size:1.6rem;line-height:1.2;">Posts Automáticos</h2>
        <p class="text-muted mb-0 mt-1" style="font-size:.85rem;">A IA cria a arte e a legenda nos dias e horários da pauta. Nada é publicado sem a sua aprovação.</p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap" style="margin-top:4px;">
        <a href="{{ route('social.posts.index') }}" class="btn btn-outline-secondary fw-bold rounded-3"><i class="fas fa-calendar-days me-1"></i> Agenda</a>
        <button type="button" class="btn btn-outline-primary fw-bold rounded-3" data-bs-toggle="modal" data-bs-target="#saOneModal"><i class="fas fa-plus me-1"></i> Gerar um post</button>
        <form method="POST" action="{{ route('admin.social-auto.plan') }}" class="m-0">
            @csrf
            <button class="btn btn-primary fw-bold rounded-3" @disabled(!$cfg['enabled'])><i class="fas fa-wand-magic-sparkles me-1"></i> Gerar pauta agora</button>
        </form>
    </div>
</div>

@foreach(['success' => 'success', 'error' => 'danger'] as $k => $cls)
    @if(session($k))<div class="alert alert-{{ $cls }} rounded-3">{{ session($k) }}</div>@endif
@endforeach
@if($errors->any())
    <div class="alert alert-danger rounded-3">{{ $errors->first() }}</div>
@endif

{{-- Situação --}}
<div class="sa-card mb-4">
    <div class="d-flex flex-wrap align-items-center gap-2">
        @if($cfg['enabled'])
            <span class="sa-chip ok"><i class="fas fa-circle" style="font-size:.5rem"></i> Ligado</span>
        @else
            <span class="sa-chip off"><i class="fas fa-circle" style="font-size:.5rem"></i> Desligado</span>
        @endif
        @if($mainAccount)
            <span class="sa-chip"><i class="fab fa-facebook" style="color:#1877f2"></i> {{ $mainAccount->page_name }}</span>
            @if($mainAccount->instagram_username)<span class="sa-chip"><i class="fab fa-instagram" style="color:#e1306c"></i> {{ '@' . $mainAccount->instagram_username }}</span>@endif
            <span class="sa-chip">{{ $platformLabel[$cfg['platform']] ?? '' }}</span>
            @if($mainAccount->isTokenExpiringSoon() || $mainAccount->isTokenExpired())
                <a href="{{ route('social.accounts') }}" class="sa-chip" style="color:#b45309;border-color:rgba(245,158,11,.4)"><i class="fas fa-triangle-exclamation"></i> Reconecte a conta Meta</a>
            @endif
        @else
            <a href="{{ route('social.accounts') }}" class="sa-chip" style="color:#b91c1c"><i class="fas fa-plug"></i> Nenhuma conta Meta conectada: conectar</a>
        @endif
    </div>
    @if($upcoming)
        <div class="mt-3" style="font-size:.85rem;">
            <div class="fw-bold mb-2" style="color:var(--ds-text-muted,#64748b)">Próximos horários da pauta</div>
            <div class="d-flex flex-wrap gap-2">
                @foreach($upcoming as $u)
                    <span class="sa-chip {{ $u['taken'] ? '' : 'todo' }}" title="{{ $u['taken'] ? 'Já tem post' : 'Será gerado na próxima pauta' }}">
                        <i class="fas {{ $typeIcon[$u['type']] }}"></i>
                        {{ $u['at']->translatedFormat('D d/m H:i') }} · {{ $u['type'] === 'data' ? $u['data']['nome'] : $typeLabel[$u['type']] }}
                        @if($u['taken'])<i class="fas fa-check" style="color:#10b981"></i>@endif
                    </span>
                @endforeach
            </div>
        </div>
    @endif
</div>

{{-- Aguardando aprovação --}}
<h5 class="fw-800 mb-3">Aguardando aprovação <span class="text-muted fw-normal">({{ $pending->where('status', 'pending_approval')->count() }})</span></h5>
@if($generating)
    <div class="alert alert-info rounded-3 d-flex align-items-center gap-2" id="sa-refresh-note">
        <span class="spinner-border spinner-border-sm"></span>
        {{ $generating }} post(s) sendo criado(s). A página se atualiza sozinha.
    </div>
@endif
@forelse($pending as $p)
    @php
        $m = (array) $p->ai_meta;
        $items = $p->mediaList();
        $type = $m['type'] ?? 'dica';
    @endphp
    <div class="sa-card mb-3" id="post-{{ $p->id }}">
        @if($p->status === 'generating')
            <div class="sa-gen">
                <span class="spinner-border text-primary"></span>
                <div>
                    <div class="fw-bold">Criando {{ mb_strtolower($typeLabel[$type] ?? $type) }} para {{ $dt($p->scheduled_at) }}</div>
                    <div class="text-muted small">{{ $m['theme_label'] ?? '' }} · leva de 1 a 3 minutos</div>
                </div>
            </div>
        @elseif($p->status === 'gen_error')
            <div class="d-flex flex-wrap align-items-center gap-3">
                <div class="flex-1">
                    <div class="fw-bold text-danger"><i class="fas fa-circle-exclamation me-1"></i> Não deu para criar este post ({{ $dt($p->scheduled_at) }})</div>
                    <div class="text-muted small">{{ $m['theme_label'] ?? '' }} — {{ $p->error_message }}</div>
                </div>
                <form method="POST" action="{{ route('admin.social-auto.regenerate', $p->id) }}" class="m-0">@csrf<button class="btn btn-outline-primary btn-sm fw-bold rounded-3">Tentar de novo</button></form>
                <form method="POST" action="{{ route('admin.social-auto.discard', $p->id) }}" class="m-0" onsubmit="return confirm('Descartar este post?')">@csrf<button class="btn btn-outline-danger btn-sm fw-bold rounded-3">Descartar</button></form>
            </div>
        @else
            <div class="sa-post">
                <div>
                    @if($items)
                        <img src="{{ $items[0]['url'] }}" alt="Arte do post" class="sa-main" data-main="{{ $p->id }}">
                        @if(count($items) > 1)
                            <div class="sa-thumbs">
                                @foreach($items as $i => $it)
                                    <button type="button" class="{{ $i === 0 ? 'on' : '' }}" data-show="{{ $p->id }}" data-src="{{ $it['url'] }}" aria-label="Ver imagem {{ $i + 1 }}"><img src="{{ $it['url'] }}" alt=""></button>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>
                <form method="POST" action="{{ route('admin.social-auto.approve', $p->id) }}" class="d-flex flex-column gap-3 sa-dirty">
                    @csrf
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="sa-type"><i class="fas {{ $typeIcon[$type] }}"></i> {{ $typeLabel[$type] ?? $type }}@if(count($items) > 1) · {{ count($items) }} imagens @endif</span>
                        <span class="text-muted small">{{ $m['theme_label'] ?? '' }}</span>
                    </div>
                    @if(!empty($m['conferir']))
                        <div class="sa-check"><strong><i class="fas fa-magnifying-glass me-1"></i> Confira antes de aprovar</strong>
                            <ul>@foreach($m['conferir'] as $c)<li>{{ $c }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1" for="when-{{ $p->id }}">Publicar em</label>
                            <input type="datetime-local" class="form-control" id="when-{{ $p->id }}" name="scheduled_at" value="{{ $p->scheduled_at->format('Y-m-d\TH:i') }}" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1">Onde</label>
                            <div class="form-control bg-transparent" style="font-size:.9rem">{{ $platformLabel[$p->platform] ?? $p->platform }} · {{ $p->account?->page_name }}</div>
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-flex justify-content-between" for="cap-{{ $p->id }}"><span>Legenda</span><span class="text-muted fw-normal" data-count-for="cap-{{ $p->id }}"></span></label>
                        <textarea class="form-control sa-caption" id="cap-{{ $p->id }}" name="caption" rows="12" maxlength="2200" required style="height:280px;min-height:200px;resize:vertical">{{ $p->caption }}</textarea>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-primary fw-bold rounded-3"><i class="fas fa-check me-1"></i> Aprovar e agendar</button>
                        <button class="btn btn-outline-primary fw-bold rounded-3" formaction="{{ route('admin.social-auto.regenerate', $p->id) }}" formnovalidate><i class="fas fa-rotate me-1"></i> Gerar outra versão</button>
                        <button class="btn btn-outline-danger fw-bold rounded-3" formaction="{{ route('admin.social-auto.discard', $p->id) }}" formnovalidate onclick="return confirm('Descartar este post?')"><i class="fas fa-trash me-1"></i> Descartar</button>
                    </div>
                </form>
            </div>
        @endif
    </div>
@empty
    <div class="sa-card mb-3 text-muted">
        Nenhum post esperando aprovação.
        @if($cfg['enabled']) A próxima pauta é gerada todo dia de manhã, ou clique em "Gerar pauta agora". @else Ligue os posts automáticos na configuração abaixo. @endif
    </div>
@endforelse

<div class="row g-4 mt-1">
    <div class="col-lg-7">
        <div class="sa-card h-100">
            <h6 class="fw-800 mb-2">Aprovados, aguardando a hora de publicar</h6>
            @forelse($approved as $p)
                @php $img = $p->mediaList()[0]['url'] ?? null; @endphp
                <div class="sa-row" id="post-{{ $p->id }}">
                    @if($img)<img src="{{ $img }}" alt="">@endif
                    <div class="flex-1" style="min-width:0">
                        <div class="fw-bold small">{{ $dt($p->scheduled_at) }} · {{ $typeLabel[$p->ai_meta['type'] ?? ''] ?? '' }}</div>
                        <div class="text-muted small text-truncate">{{ \Illuminate\Support\Str::before($p->caption, "\n") }}</div>
                    </div>
                    <form method="POST" action="{{ route('admin.social-auto.unapprove', $p->id) }}" class="m-0">@csrf<button class="btn btn-sm btn-outline-secondary rounded-3" title="Volta para a aprovação e não publica">Desfazer</button></form>
                </div>
            @empty
                <div class="text-muted small">Nenhum post aprovado na fila.</div>
            @endforelse
        </div>
    </div>
    <div class="col-lg-5">
        <div class="sa-card h-100">
            <h6 class="fw-800 mb-2">Publicados recentemente</h6>
            @forelse($recent as $p)
                @php $img = $p->mediaList()[0]['url'] ?? null; @endphp
                <div class="sa-row">
                    @if($img)<img src="{{ $img }}" alt="">@endif
                    <div class="flex-1" style="min-width:0">
                        <div class="fw-bold small">{{ $p->scheduled_at->format('d/m H:i') }}
                            @if($p->status === 'published')<span class="text-success">· publicado</span>@else<span class="text-danger">· falhou</span>@endif
                        </div>
                        <div class="text-muted small text-truncate">{{ $p->status === 'failed' ? $p->error_message : \Illuminate\Support\Str::before($p->caption, "\n") }}</div>
                    </div>
                </div>
            @empty
                <div class="text-muted small">Nada publicado ainda.</div>
            @endforelse
        </div>
    </div>
</div>

{{-- Configuração --}}
<div class="sa-card mt-4" id="config">
    <h5 class="fw-800 mb-3"><i class="fas fa-sliders me-2" style="color:#6366f1"></i>Configuração da pauta</h5>
    <form method="POST" action="{{ route('admin.social-auto.config') }}">
        @csrf
        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" role="switch" id="cfg-enabled" name="enabled" value="1" @checked($cfg['enabled'])>
            <label class="form-check-label fw-bold" for="cfg-enabled">Criar posts automaticamente</label>
            <div class="form-text">Todo dia às 6h40 a IA cria os posts que faltam para os próximos dias. Eles ficam aqui esperando a sua aprovação.</div>
        </div>

        <label class="form-label fw-bold">Dias, horários e tipo de post</label>
        <table class="table table-sm sa-slot mb-2" style="max-width:640px">
            <tbody id="sa-slots">
                @foreach($cfg['slots'] as $i => $s)
                    <tr>
                        <td><select class="form-select form-select-sm" name="slots[{{ $i }}][dow]" aria-label="Dia">@foreach($days as $k => $lbl)<option value="{{ $k }}" @selected((int) $s['dow'] === $k)>{{ $lbl }}</option>@endforeach</select></td>
                        <td style="width:130px"><input type="time" class="form-control form-control-sm" name="slots[{{ $i }}][time]" value="{{ $s['time'] }}" aria-label="Horário"></td>
                        <td><select class="form-select form-select-sm" name="slots[{{ $i }}][type]" aria-label="Tipo">@foreach(['carrossel', 'dica', 'frase'] as $t)<option value="{{ $t }}" @selected($s['type'] === $t)>{{ $types[$t] }}</option>@endforeach</select></td>
                        <td style="width:44px"><button type="button" class="btn btn-sm btn-light" data-remove-slot aria-label="Remover horário"><i class="fas fa-xmark"></i></button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <button type="button" class="btn btn-sm btn-outline-primary rounded-3 mb-3" id="sa-add-slot"><i class="fas fa-plus me-1"></i> Adicionar horário</button>
        <div class="form-text mb-3">Sugestão: 3 por semana. Até {{ \App\Services\Social\SocialAutoConfig::MAX_SLOTS }} horários.</div>

        <div class="row g-3 mb-3" style="max-width:860px">
            <div class="col-md-4">
                <label class="form-label fw-bold" for="cfg-platform">Onde publicar</label>
                <select class="form-select" id="cfg-platform" name="platform">@foreach($platformLabel as $k => $lbl)<option value="{{ $k }}" @selected($cfg['platform'] === $k)>{{ $lbl }}</option>@endforeach</select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold" for="cfg-horizon">Criar com antecedência de</label>
                <div class="input-group"><input type="number" class="form-control" id="cfg-horizon" name="horizon" min="2" max="21" value="{{ $cfg['horizon'] }}"><span class="input-group-text">dias</span></div>
            </div>
            @if($accounts->count() > 1)
                <div class="col-md-4">
                    <label class="form-label fw-bold" for="cfg-account">Conta</label>
                    <select class="form-select" id="cfg-account" name="account_id">@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(($cfg['account_id'] ?? $accounts->first()->id) == $a->id)>{{ $a->page_name }}@if($a->instagram_username) · {{ '@' . $a->instagram_username }}@endif</option>@endforeach</select>
                </div>
            @endif
        </div>
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="cfg-dates" name="dates" value="1" @checked($cfg['dates'])>
            <label class="form-check-label" for="cfg-dates">Incluir datas do terceiro setor (Dia do Voluntário, aniversário do ECA, Dia de Doar…)</label>
        </div>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="cfg-blog" name="blog" value="1" @checked($cfg['blog'])>
            <label class="form-check-label" for="cfg-blog">Transformar posts novos do blog em carrossel</label>
        </div>
        <button class="btn btn-primary fw-bold rounded-3"><i class="fas fa-floppy-disk me-1"></i> Salvar configuração</button>
    </form>
</div>

{{-- Modal: post avulso --}}
<div class="modal fade" id="saOneModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 rounded-4 shadow" method="POST" action="{{ route('admin.social-auto.create') }}">
            @csrf
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-800"><i class="fas fa-wand-magic-sparkles me-2" style="color:#6366f1"></i>Gerar um post</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-bold small" for="one-type">Tipo</label>
                    <select class="form-select" id="one-type" name="type">@foreach($types as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach</select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold small" for="one-tema">Assunto <span class="text-muted fw-normal">(opcional)</span></label>
                    <input type="text" class="form-control" id="one-tema" name="tema" maxlength="140" placeholder="Ex.: como organizar a assembleia anual" value="{{ old('tema') }}">
                    <div class="form-text">Em branco, a IA escolhe um assunto que não saiu recentemente. Para "Data do terceiro setor", escolha o dia da data.</div>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-bold small" for="one-when">Publicar em</label>
                    <input type="datetime-local" class="form-control" id="one-when" name="scheduled_at" required value="{{ old('scheduled_at', now()->addDay()->setTime(9, 0)->format('Y-m-d\TH:i')) }}">
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button class="btn btn-primary fw-bold rounded-3"><i class="fas fa-wand-magic-sparkles me-1"></i> Gerar</button>
            </div>
        </form>
    </div>
</div>

<template id="sa-slot-tpl">
    <tr>
        <td><select class="form-select form-select-sm" data-n="dow" aria-label="Dia">@foreach($days as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach</select></td>
        <td style="width:130px"><input type="time" class="form-control form-control-sm" data-n="time" value="12:00" aria-label="Horário"></td>
        <td><select class="form-select form-select-sm" data-n="type" aria-label="Tipo">@foreach(['carrossel', 'dica', 'frase'] as $t)<option value="{{ $t }}">{{ $types[$t] }}</option>@endforeach</select></td>
        <td style="width:44px"><button type="button" class="btn btn-sm btn-light" data-remove-slot aria-label="Remover horário"><i class="fas fa-xmark"></i></button></td>
    </tr>
</template>

<script>
(function () {
    // troca a imagem grande ao clicar na miniatura do carrossel
    document.querySelectorAll('[data-show]').forEach(function (b) {
        b.addEventListener('click', function () {
            var id = b.dataset.show;
            document.querySelector('[data-main="' + id + '"]').src = b.dataset.src;
            document.querySelectorAll('[data-show="' + id + '"]').forEach(function (x) { x.classList.toggle('on', x === b); });
        });
    });
    // contador da legenda
    document.querySelectorAll('[data-count-for]').forEach(function (el) {
        var ta = document.getElementById(el.dataset.countFor);
        var up = function () { el.textContent = ta.value.length + ' / 2200 · ' + (ta.value.match(/#/g) || []).length + ' hashtags'; };
        ta.addEventListener('input', up); up();
    });
    // horários da pauta
    var tbody = document.getElementById('sa-slots'), tpl = document.getElementById('sa-slot-tpl');
    var renumber = function () {
        tbody.querySelectorAll('tr').forEach(function (tr, i) {
            tr.querySelectorAll('select,input').forEach(function (f) {
                var n = f.dataset.n || (f.name.match(/\]\[(\w+)\]$/) || [])[1];
                if (n) { f.dataset.n = n; f.name = 'slots[' + i + '][' + n + ']'; }
            });
        });
    };
    document.getElementById('sa-add-slot').addEventListener('click', function () {
        if (tbody.querySelectorAll('tr').length >= {{ \App\Services\Social\SocialAutoConfig::MAX_SLOTS }}) return;
        tbody.appendChild(tpl.content.cloneNode(true)); renumber();
    });
    tbody.addEventListener('click', function (e) {
        var b = e.target.closest('[data-remove-slot]'); if (b) { b.closest('tr').remove(); renumber(); }
    });
    // enquanto houver post sendo criado, atualiza a página (sem perder legenda que está sendo editada)
    @if($generating)
    var dirty = false;
    document.querySelectorAll('.sa-dirty textarea, .sa-dirty input').forEach(function (f) { f.addEventListener('input', function () { dirty = true; }); });
    setInterval(function () { if (!dirty && !document.querySelector('.modal.show')) location.reload(); }, 20000);
    @endif
})();
</script>
@endsection

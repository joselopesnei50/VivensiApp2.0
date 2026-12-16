@php
    // Tela dos posts automáticos: Super Admin (Vivensi) e painel do cliente ($org = true)
    $org = $org ?? false;
    $typeIcon = ['carrossel' => 'fa-images', 'dica' => 'fa-list-check', 'frase' => 'fa-quote-left', 'data' => 'fa-calendar-day', 'numeros' => 'fa-chart-column', 'bastidores' => 'fa-camera-retro'];
    $typeLabel = $types;
    $dt = fn ($d) => $d ? $d->translatedFormat('D, d/m \à\s H:i') : '';
    $mainAccount = $accounts->firstWhere('id', $cfg['account_id']) ?? $accounts->first();
    $platformLabel = ['both' => 'Facebook e Instagram', 'instagram' => 'Só Instagram', 'facebook' => 'Só Facebook'];
    $defaultVisual = $org ? 'marca' : 'azul';
    $visualOptions = $styles + ['alternar' => 'Alternar entre os ' . count($styles) . ' (um por post)'];
    $maxSlots = $org ? \App\Services\Social\OrgSocialAutoConfig::MAX_SLOTS : \App\Services\Social\SocialAutoConfig::MAX_SLOTS;
    $oneTypes = $org ? \Illuminate\Support\Arr::only($types, ['carrossel', 'dica', 'frase', 'data', 'numeros', 'bastidores']) : \Illuminate\Support\Arr::only($types, ['carrossel', 'dica', 'frase', 'data']);
    $slotTypes = $org ? \App\Services\Social\OrgSocialAutoConfig::SLOT_TYPES : ['carrossel', 'dica', 'frase'];
    $photos = $photos ?? [];
    $photoByKey = collect($photos)->keyBy('key');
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
    /* nesta tela os botões secundários precisam parecer botão (o tema do painel tira a borda) */
    .sa-page .btn-outline-primary,.sa-page .btn-outline-secondary,.sa-page .btn-outline-danger{border:1.5px solid !important;background:var(--ds-surface,#fff) !important;padding:.5rem 1rem}
    .sa-page .btn-sm{padding:.3rem .75rem}
    .sa-page .btn-outline-primary{border-color:#a5b4fc !important;color:#4338ca !important}
    .sa-page .btn-outline-primary:hover{background:rgba(79,70,229,.08) !important}
    .sa-page .btn-outline-secondary{border-color:#cbd5e1 !important;color:#334155 !important}
    .sa-page .btn-outline-secondary:hover{background:rgba(148,163,184,.12) !important}
    .sa-page .btn-outline-danger{border-color:#fca5a5 !important;color:#b91c1c !important}
    .sa-page .btn-outline-danger:hover{background:rgba(239,68,68,.08) !important}
    [data-theme="dark"] .sa-page .btn-outline-primary{color:#c7d2fe !important}[data-theme="dark"] .sa-page .btn-outline-secondary{color:#e2e8f0 !important}[data-theme="dark"] .sa-page .btn-outline-danger{color:#fca5a5 !important}
    /* tema escuro: data-theme-scope (no wrapper) escurece os campos; aqui o resto */
    [data-theme="dark"] .sa-page input[type="datetime-local"],[data-theme="dark"] .sa-page input[type="time"]{color-scheme:dark}
    [data-theme="dark"] .sa-page .table{--bs-table-bg:transparent;--bs-table-color:var(--ds-text);color:var(--ds-text)}
    [data-theme="dark"] .sa-page .form-select option{background:#0f172a;color:var(--ds-text)}
    .sa-photos{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:10px}
    .sa-ph{position:relative;border-radius:12px;overflow:hidden;background:#f1f5f9;aspect-ratio:1/1}
    .sa-ph img{width:100%;height:100%;object-fit:cover;display:block}
    .sa-ph .sa-ph-tag{position:absolute;left:6px;bottom:6px;font-size:.66rem;font-weight:700;background:rgba(15,23,42,.72);color:#fff;border-radius:6px;padding:2px 6px}
    .sa-ph form{position:absolute;top:6px;right:6px;margin:0}
    .sa-ph form button{width:28px;height:28px;border-radius:50%;border:0;background:rgba(15,23,42,.72);color:#fff;font-size:.8rem;line-height:28px;padding:0}
    .sa-pick{display:grid;grid-template-columns:repeat(auto-fill,minmax(64px,1fr));gap:6px;margin-top:8px}
    .sa-pick button{border:2px solid transparent;border-radius:8px;padding:0;background:none;aspect-ratio:1/1;overflow:hidden;cursor:pointer}
    .sa-pick button.on{border-color:#4f46e5}
    .sa-pick img{width:100%;height:100%;object-fit:cover;display:block}
    .sa-consent{background:rgba(79,70,229,.06);border:1px solid rgba(79,70,229,.2);border-radius:12px;padding:10px 14px;font-size:.85rem}
    [data-theme="dark"] .sa-chip.ok{color:#6ee7b7}[data-theme="dark"] .sa-type{color:#c7d2fe}[data-theme="dark"] .sa-check{color:#fcd34d}
</style>

<div class="sa-page" data-theme-scope>
@if($org) @include('social.auto._tabs') @endif
<div class="d-flex align-items-start gap-3 mb-4 flex-wrap sa-head">
    <div class="flex-1">
        <small>{{ $org ? 'Comunicação / Redes sociais' : 'Admin / Redes sociais' }}</small>
        <h2 class="fw-800 mb-0" style="font-size:1.6rem;line-height:1.2;">Posts Automáticos</h2>
        <p class="text-muted mb-0 mt-1" style="font-size:.85rem;">
            @if($org)
                A IA cria a arte (com o logo e a cor da organização) e a legenda, a partir dos seus projetos e números. Nada é publicado sem aprovação.
            @else
                A IA cria a arte e a legenda nos dias e horários da pauta. Nada é publicado sem a sua aprovação.
            @endif
        </p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap" style="margin-top:4px;">
        <a href="{{ route('social.posts.index') }}" class="btn btn-outline-secondary fw-bold rounded-3"><i class="fas fa-calendar-days me-1"></i> Agenda</a>
        <a href="#gerar-um-post" class="btn btn-outline-primary fw-bold rounded-3" onclick="document.getElementById('gerar-um-post').open = true"><i class="fas fa-plus me-1"></i> Gerar um post</a>
        <form method="POST" action="{{ route($r . '.plan') }}" class="m-0">
            @csrf
            <button class="btn btn-primary fw-bold rounded-3" title="Cria agora os posts que faltam nos próximos {{ $cfg['horizon'] }} dias"><i class="fas fa-wand-magic-sparkles me-1"></i> Gerar pauta agora</button>
        </form>
    </div>
</div>

{{-- avisos de sucesso/erro já aparecem no topo pelo layout --}}
@if($errors->any())
    <div class="alert alert-danger rounded-3">{{ $errors->first() }}</div>
@endif

{{-- Situação --}}
<div class="sa-card mb-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3 pb-3" style="border-bottom:1px solid var(--ds-border-light,#f1f5f9)">
        <div>
            @if($cfg['enabled'])
                <div class="fw-800" style="font-size:1.05rem"><i class="fas fa-circle-check me-1" style="color:#10b981"></i> Posts automáticos ligados</div>
                <div class="text-muted small">Todo dia às 6h40 a IA cria os posts que faltam para os próximos {{ $cfg['horizon'] }} dias. Nada sai sem a sua aprovação.</div>
            @else
                <div class="fw-800" style="font-size:1.05rem"><i class="fas fa-circle-pause me-1" style="color:#94a3b8"></i> Posts automáticos desligados</div>
                <div class="text-muted small">Ligue para a IA criar os posts da pauta todo dia. Mesmo desligado, você pode usar "Gerar um post".</div>
            @endif
        </div>
        <form method="POST" action="{{ route($r . '.toggle') }}" class="m-0">
            @csrf
            <input type="hidden" name="enabled" value="{{ $cfg['enabled'] ? 0 : 1 }}">
            @if($cfg['enabled'])
                <button class="btn btn-outline-secondary fw-bold rounded-3 px-4"><i class="fas fa-power-off me-1"></i> Desligar</button>
            @else
                <button class="btn btn-success fw-bold rounded-3 px-4 py-2"><i class="fas fa-power-off me-1"></i> Ligar posts automáticos</button>
            @endif
        </form>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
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
        @if($org)
            <span class="sa-chip {{ $weekLeft ? '' : 'off' }}" title="Contam os posts novos da pauta e os avulsos. Renova toda segunda-feira."><i class="fas fa-gauge"></i> Esta semana: {{ $weekUsed }} de {{ $weekLimit }} posts</span>
            @if(!$brand['logo'] || !$brand['cor'])
                @if($canBrand)
                    <a href="{{ route('settings.branding') }}" class="sa-chip" style="color:#b45309;border-color:rgba(245,158,11,.4)"><i class="fas fa-palette"></i> Cadastre o logo e a cor da organização para as artes</a>
                @else
                    <span class="sa-chip" style="color:#b45309;border-color:rgba(245,158,11,.4)"><i class="fas fa-palette"></i> Peça ao administrador para cadastrar o logo e a cor da organização</span>
                @endif
            @else
                <span class="sa-chip"><span style="width:12px;height:12px;border-radius:50%;background:{{ $brand['cor'] }};display:inline-block"></span> Artes com o logo e a cor da organização</span>
            @endif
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
                <form method="POST" action="{{ route($r . '.regenerate', $p->id) }}" class="m-0">@csrf<button class="btn btn-outline-primary btn-sm fw-bold rounded-3">Tentar de novo</button></form>
                <form method="POST" action="{{ route($r . '.discard', $p->id) }}" class="m-0" onsubmit="return confirm('Descartar este post?')">@csrf<button class="btn btn-outline-danger btn-sm fw-bold rounded-3">Descartar</button></form>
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
                <form method="POST" action="{{ route($r . '.approve', $p->id) }}" class="d-flex flex-column gap-3 sa-dirty">
                    @csrf
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="sa-type"><i class="fas {{ $typeIcon[$type] }}"></i> {{ $typeLabel[$type] ?? $type }}@if(count($items) > 1) · {{ count($items) }} imagens @endif</span>
                        <span class="text-muted small">{{ $m['theme_label'] ?? '' }}</span>
                    </div>
                    @if(!empty($m['art']))
                        <div class="d-flex flex-wrap align-items-center gap-2 small">
                            <span class="text-muted">Visual:</span>
                            @foreach($styles as $key => $st)
                                @if(($m['visual'] ?? $defaultVisual) === $key)
                                    <span class="sa-chip ok" style="padding:3px 10px">{{ $st }}</span>
                                @else
                                    <button class="btn btn-sm btn-outline-secondary rounded-pill" formaction="{{ route($r . '.restyle', $p->id) }}" formnovalidate name="visual" value="{{ $key }}" title="Redesenha a arte neste visual, sem mudar o texto">{{ $st }}</button>
                                @endif
                            @endforeach
                        </div>
                    @endif
                    @if($org && !empty($m['art']) && \App\Services\Social\SocialArtService::photosNeeded($type, $m['visual'] ?? $defaultVisual) > 0 && $photos)
                        @php $cur = array_values((array) ($m['photos'] ?? [])); @endphp
                        <div class="small">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="text-muted">Foto:</span>
                                <button class="btn btn-sm btn-outline-secondary rounded-pill" formaction="{{ route($r . '.photo', $p->id) }}" formnovalidate name="photo" value="outra" title="Troca pela próxima foto do banco, sem mudar o texto"><i class="fas fa-shuffle me-1"></i> Outra foto</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-pick-toggle="pick-{{ $p->id }}" aria-expanded="false" aria-controls="pick-{{ $p->id }}"><i class="fas fa-images me-1"></i> Escolher no banco</button>
                            </div>
                            <div class="sa-pick" id="pick-{{ $p->id }}" hidden style="max-width:520px">
                                @foreach(array_slice($photos, 0, 30) as $ph)
                                    <button class="{{ in_array($ph['key'], $cur, true) ? 'on' : '' }}" formaction="{{ route($r . '.photo', $p->id) }}" formnovalidate name="photo" value="{{ $ph['key'] }}" title="{{ $ph['label'] }}" aria-label="Usar esta foto"><img src="{{ $ph['url'] }}" alt="{{ $ph['label'] }}" loading="lazy"></button>
                                @endforeach
                            </div>
                        </div>
                    @endif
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
                        @php $left = $versionsLeft($p); @endphp
                        @if($left === null || $left > 0)
                            <button class="btn btn-outline-primary fw-bold rounded-3" formaction="{{ route($r . '.regenerate', $p->id) }}" formnovalidate><i class="fas fa-rotate me-1"></i> Gerar outra versão @if($left !== null)<span class="fw-normal">(restam {{ $left }})</span>@endif</button>
                        @endif
                        <button class="btn btn-outline-danger fw-bold rounded-3" formaction="{{ route($r . '.discard', $p->id) }}" formnovalidate onclick="return confirm('Descartar este post?')"><i class="fas fa-trash me-1"></i> Descartar</button>
                    </div>
                </form>
            </div>
        @endif
    </div>
@empty
    <div class="sa-card mb-3 text-muted">
        Nenhum post esperando aprovação.
        @if($cfg['enabled']) A próxima pauta é gerada todo dia de manhã, ou clique em "Gerar pauta agora". @else Clique em "Ligar posts automáticos" lá em cima, ou use "Gerar um post" para testar. @endif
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
                    <form method="POST" action="{{ route($r . '.unapprove', $p->id) }}" class="m-0">@csrf<button class="btn btn-sm btn-outline-secondary rounded-3" title="Volta para a aprovação e não publica">Desfazer</button></form>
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
                        <div class="text-muted small" style="{{ $p->status === 'failed' ? '' : 'white-space:nowrap;overflow:hidden;text-overflow:ellipsis' }}">{{ $p->status === 'failed' ? $p->error_message : \Illuminate\Support\Str::before($p->caption, "\n") }}</div>
                    </div>
                    @if($p->status === 'failed')
                        <form method="POST" action="{{ route($r . '.republish', $p->id) }}" class="m-0">@csrf<button class="btn btn-sm btn-outline-primary rounded-3">Tentar de novo</button></form>
                    @endif
                </div>
            @empty
                <div class="text-muted small">Nada publicado ainda.</div>
            @endforelse
        </div>
    </div>
</div>

{{-- Gerar um post avulso (formulário na própria página, sem janela) --}}
<details class="sa-card mt-4" id="gerar-um-post" @if($errors->has('type') || $errors->has('tema') || old('tema')) open @endif>
    <summary class="fw-800" style="cursor:pointer;font-size:1.1rem;list-style:none"><i class="fas fa-plus-circle me-2" style="color:#6366f1"></i>Gerar um post agora <span class="text-muted fw-normal small">(clique para abrir)</span></summary>
    <form method="POST" action="{{ route($r . '.create') }}" class="mt-3" style="max-width:860px">
        @csrf
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label fw-bold small" for="one-type">Tipo</label>
                <select class="form-select" id="one-type" name="type">@foreach($oneTypes as $k => $lbl)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $lbl }}</option>@endforeach</select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small" for="one-when">Publicar em</label>
                <input type="datetime-local" class="form-control" id="one-when" name="scheduled_at" required value="{{ old('scheduled_at', now()->addDay()->setTime(9, 0)->format('Y-m-d\TH:i')) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small" for="one-visual">Visual</label>
                <select class="form-select" id="one-visual" name="visual">@foreach($styles as $k => $st)<option value="{{ $k }}" @selected(old('visual', in_array($cfg['visual'] ?? '', array_keys($styles), true) ? $cfg['visual'] : $defaultVisual) === $k)>{{ $st }}</option>@endforeach</select>
            </div>
            <div class="col-md-12">
                <label class="form-label fw-bold small" for="one-tema">Assunto <span class="text-muted fw-normal">(opcional)</span></label>
                <input type="text" class="form-control" id="one-tema" name="tema" maxlength="140" placeholder="{{ $org ? 'Ex.: convite para o bazar beneficente de sábado' : 'Ex.: como organizar a assembleia anual' }}" value="{{ old('tema') }}">
                <div class="form-text">
                    @if($org)
                        Em branco, a IA escolhe entre seus projetos e assuntos que não saíram recentemente. Se escrever um assunto, inclua os fatos (dia, hora, local): a IA não inventa nada. "Resultados do mês" usa os atendimentos do mês anterior ao dia escolhido. Para "Data do terceiro setor", escolha o dia da data. "Bastidores" e o visual "Com foto" usam o banco de fotos.
                    @else
                        Em branco, a IA escolhe um assunto que não saiu recentemente. Para "Data do terceiro setor", escolha o dia da data.
                    @endif
                </div>
            </div>
        </div>
        @if($org && !$weekLeft)
            <div class="alert alert-warning rounded-3 mt-3 mb-0 small"><i class="fas fa-gauge me-1"></i> A organização já usou os {{ $weekLimit }} posts desta semana. Na segunda-feira o limite renova.</div>
        @endif
        <button class="btn btn-primary fw-bold rounded-3 mt-3" @disabled($org && !$weekLeft)><i class="fas fa-wand-magic-sparkles me-1"></i> Gerar este post</button>
        <span class="text-muted small ms-2">Fica pronto em 1 a 3 minutos e aparece em "Aguardando aprovação".@if($org) Conta no limite de {{ $weekLimit }} posts por semana.@endif</span>
    </form>
</details>

@if($org)
{{-- Banco de fotos da organização --}}
@php $uploads = collect($photos)->where('source', 'upload'); $fromProjects = collect($photos)->where('source', 'project'); @endphp
<div class="sa-card mt-4" id="fotos">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
        <div>
            <h5 class="fw-800 mb-1"><i class="fas fa-images me-2" style="color:#6366f1"></i>Banco de fotos</h5>
            <div class="text-muted small">Fotos que entram nas artes com o visual "Com foto" e nos posts de bastidores. A IA não vê as fotos: ela só escreve o texto.</div>
        </div>
        <span class="sa-chip">{{ $uploads->count() }} de {{ $photoMax }} fotos enviadas</span>
    </div>
    @if($photos)
        <div class="sa-photos my-3">
            @foreach($photos as $ph)
                <div class="sa-ph" title="{{ $ph['label'] }}">
                    <img src="{{ $ph['url'] }}" alt="{{ $ph['label'] }}" loading="lazy">
                    @if($ph['source'] === 'project')
                        <span class="sa-ph-tag">Projeto</span>
                    @else
                        <form method="POST" action="{{ route($r . '.photos.delete', $ph['id']) }}" onsubmit="return confirm('Apagar esta foto do banco?')">@csrf<button aria-label="Apagar foto"><i class="fas fa-xmark"></i></button></form>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="text-muted small my-3">Nenhuma foto ainda. Envie fotos das atividades, da equipe e do espaço da organização.</div>
    @endif
    <form method="POST" action="{{ route($r . '.photos.upload') }}" enctype="multipart/form-data" class="d-flex flex-column gap-2" style="max-width:760px">
        @csrf
        <input type="file" class="form-control" name="fotos[]" accept="image/jpeg,image/png,image/webp" multiple required aria-label="Fotos">
        <label class="sa-consent d-flex gap-2 align-items-start m-0">
            <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" name="consent" value="1" required>
            <span>Confirmo que a organização tem <strong>autorização de uso de imagem</strong> das pessoas que aparecem nestas fotos — no caso de crianças e adolescentes, dos pais ou responsáveis (ECA e LGPD). Prefira fotos em que crianças não possam ser identificadas.</span>
        </label>
        <div><button class="btn btn-primary fw-bold rounded-3"><i class="fas fa-upload me-1"></i> Enviar fotos</button> <span class="text-muted small ms-2">Até 10 por vez · JPG, PNG ou WEBP · até 10 MB cada</span></div>
    </form>
    <form method="POST" action="{{ route($r . '.photos.projects') }}" class="mt-3 pt-3" style="border-top:1px solid var(--ds-border-light,#f1f5f9);max-width:760px">
        @csrf
        @if(!empty($cfg['project_photos']))
            <input type="hidden" name="project_photos" value="0">
            <div class="d-flex flex-wrap align-items-center gap-2 small">
                <span><i class="fas fa-circle-check me-1" style="color:#10b981"></i> As fotos da linha do tempo dos projetos também entram nas artes ({{ $fromProjects->count() }}).</span>
                <button class="btn btn-sm btn-outline-secondary rounded-3">Parar de usar</button>
            </div>
        @else
            <input type="hidden" name="project_photos" value="1">
            <div class="small mb-2">Usar também as fotos que a equipe registra na linha do tempo dos projetos.</div>
            <label class="d-flex gap-2 align-items-start small mb-2">
                <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" name="consent" value="1" required>
                <span>Confirmo que há autorização de uso de imagem das pessoas que aparecem nas fotos dos projetos.</span>
            </label>
            <button class="btn btn-sm btn-outline-primary rounded-3"><i class="fas fa-diagram-project me-1"></i> Usar fotos dos projetos</button>
        @endif
    </form>
</div>
@endif

{{-- Configuração --}}
<div class="sa-card mt-4" id="config">
    <h5 class="fw-800 mb-3"><i class="fas fa-sliders me-2" style="color:#6366f1"></i>Configuração da pauta</h5>
    <form method="POST" action="{{ route($r . '.config') }}">
        @csrf
        <label class="form-label fw-bold">Dias, horários e tipo de post</label>
        <table class="table table-sm sa-slot mb-2" style="max-width:640px">
            <tbody id="sa-slots">
                @foreach($cfg['slots'] as $i => $s)
                    <tr>
                        <td><select class="form-select form-select-sm" name="slots[{{ $i }}][dow]" aria-label="Dia">@foreach($days as $k => $lbl)<option value="{{ $k }}" @selected((int) $s['dow'] === $k)>{{ $lbl }}</option>@endforeach</select></td>
                        <td style="width:130px"><input type="time" class="form-control form-control-sm" name="slots[{{ $i }}][time]" value="{{ $s['time'] }}" aria-label="Horário"></td>
                        <td><select class="form-select form-select-sm" name="slots[{{ $i }}][type]" aria-label="Tipo">@foreach($slotTypes as $t)<option value="{{ $t }}" @selected($s['type'] === $t)>{{ $types[$t] }}</option>@endforeach</select></td>
                        <td style="width:44px"><button type="button" class="btn btn-sm btn-outline-secondary" data-remove-slot aria-label="Remover horário"><i class="fas fa-xmark"></i></button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <button type="button" class="btn btn-sm btn-outline-primary rounded-3 mb-3" id="sa-add-slot"><i class="fas fa-plus me-1"></i> Adicionar horário</button>
        <div class="form-text mb-3">@if($org) Até {{ $maxSlots }} horários (o limite é de {{ $weekLimit }} posts por semana, contando as datas do terceiro setor e os avulsos). @else Sugestão: 3 por semana. Até {{ $maxSlots }} horários. @endif</div>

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
        <div class="mb-3" style="max-width:420px">
            <label class="form-label fw-bold" for="cfg-visual">Visual da arte</label>
            <select class="form-select" id="cfg-visual" name="visual">@foreach($visualOptions as $k => $lbl)<option value="{{ $k }}" @selected(($cfg['visual'] ?? $defaultVisual) === $k)>{{ $lbl }}</option>@endforeach</select>
            <div class="form-text">"Alternar" ajuda a descobrir qual visual tem mais curtidas e alcance. Em cada post dá para trocar antes de aprovar.@if($org) O visual "Com foto" usa o banco de fotos; sem fotos, a arte sai na cor da organização.@endif</div>
        </div>
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="cfg-dates" name="dates" value="1" @checked($cfg['dates'])>
            <label class="form-check-label" for="cfg-dates">Incluir datas do terceiro setor (Dia do Voluntário, aniversário do ECA, Dia de Doar…)</label>
        </div>
        @if($org)
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="cfg-numbers" name="numbers" value="1" @checked($cfg['numbers'])>
                <label class="form-check-label" for="cfg-numbers">Usar os projetos e os números da organização (um post por mês com os resultados do mês anterior; só totais, nunca nomes)</label>
            </div>
        @else
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="cfg-blog" name="blog" value="1" @checked($cfg['blog'])>
                <label class="form-check-label" for="cfg-blog">Transformar posts novos do blog em carrossel</label>
            </div>
        @endif
        <button class="btn btn-primary fw-bold rounded-3"><i class="fas fa-floppy-disk me-1"></i> Salvar configuração</button>
    </form>
</div>

</div>{{-- /.sa-page --}}

<template id="sa-slot-tpl">
    <tr>
        <td><select class="form-select form-select-sm" data-n="dow" aria-label="Dia">@foreach($days as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach</select></td>
        <td style="width:130px"><input type="time" class="form-control form-control-sm" data-n="time" value="12:00" aria-label="Horário"></td>
        <td><select class="form-select form-select-sm" data-n="type" aria-label="Tipo">@foreach($slotTypes as $t)<option value="{{ $t }}">{{ $types[$t] }}</option>@endforeach</select></td>
        <td style="width:44px"><button type="button" class="btn btn-sm btn-outline-secondary" data-remove-slot aria-label="Remover horário"><i class="fas fa-xmark"></i></button></td>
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
    // mostra/esconde as miniaturas do banco de fotos em cada post
    document.querySelectorAll('[data-pick-toggle]').forEach(function (b) {
        b.addEventListener('click', function () {
            var el = document.getElementById(b.dataset.pickToggle);
            el.hidden = !el.hidden;
            b.setAttribute('aria-expanded', el.hidden ? 'false' : 'true');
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
        if (tbody.querySelectorAll('tr').length >= {{ $maxSlots }}) return;
        tbody.appendChild(tpl.content.cloneNode(true)); renumber();
    });
    tbody.addEventListener('click', function (e) {
        var b = e.target.closest('[data-remove-slot]'); if (b) { b.closest('tr').remove(); renumber(); }
    });
    // enquanto houver post sendo criado, atualiza a página (sem perder legenda que está sendo editada)
    @if($generating)
    var dirty = false;
    document.querySelectorAll('.sa-dirty textarea, .sa-dirty input').forEach(function (f) { f.addEventListener('input', function () { dirty = true; }); });
    setInterval(function () { if (!dirty && !(document.getElementById('gerar-um-post') || {}).open) location.reload(); }, 20000);
    @endif
})();
</script>

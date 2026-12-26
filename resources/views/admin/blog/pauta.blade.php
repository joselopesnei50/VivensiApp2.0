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
    $tabs = [
        'aprovar'    => ['Para aprovar', 'fa-lightbulb'],
        'revisar'    => ['Para revisar', 'fa-eye'],
        'producao'   => ['Em produção', 'fa-pen-nib'],
        'agendados'  => ['Agendados', 'fa-calendar-check'],
        'publicados' => ['Publicados', 'fa-globe'],
        'todos'      => ['Todos', 'fa-list'],
    ];
    $view = $tab === 'calendario' ? 'calendario' : 'lista';
    $listTab = $tab === 'calendario' ? 'todos' : $tab;
    $slots = array_pad($cfg['slots'], 4, ['dow' => '', 'time' => '']);
    $nSug = (int) ($groupCounts['aprovar'] ?? 0);
@endphp

<style>
    .pt-head { display: flex; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 22px; }
    .pt-head .grow { flex: 1; min-width: 260px; }
    .pt-crumb { font-size: .68rem; color: #94a3b8; text-transform: uppercase; letter-spacing: 1.5px; font-weight: 600; margin-bottom: 4px; }
    .pt-crumb a { color: #94a3b8; text-decoration: none; }
    .pt-h1 { font-size: 1.6rem; font-weight: 800; color: var(--ds-text, #0f172a); line-height: 1.2; margin: 0; }
    .pt-sub { font-size: .86rem; color: var(--ds-text-muted, #64748b); margin: 4px 0 0; }
    .pt-head-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .pt-icon-btn { display: inline-flex; align-items: center; gap: 8px; height: 42px; padding: 0 16px; border-radius: 12px; font-weight: 700; font-size: .86rem;
        border: 1px solid var(--ds-border, #e2e8f0); background: var(--ds-surface, #fff); color: var(--ds-text, #334155); }
    .pt-icon-btn:hover { border-color: #c7d2fe; color: #4f46e5; }
    .pt-main-btn { height: 42px; border-radius: 12px; font-weight: 800; padding: 0 18px; }

    .pt-strip { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; border-radius: 14px; padding: 12px 16px; margin-bottom: 14px; font-size: .88rem; }
    .pt-strip.off { background: #f1f5f9; color: #334155; }
    .pt-strip.warn { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
    .pt-strip .btn { margin-left: auto; border-radius: 999px; font-weight: 700; font-size: .8rem; }

    .pt-bar { display: flex; align-items: center; gap: 12px; margin: 6px 0 16px; }
    .pt-tabs { display: flex; gap: 4px; flex: 1; min-width: 0; overflow-x: auto; scrollbar-width: none; padding: 2px; }
    .pt-tabs::-webkit-scrollbar { display: none; }
    .pt-tab { display: inline-flex; align-items: center; gap: 8px; height: 38px; padding: 0 12px; border-radius: 999px; border: 1px solid transparent; white-space: nowrap; flex: none;
        background: transparent; color: var(--ds-text-muted, #64748b); font-weight: 700; font-size: .84rem; }
    .pt-tab:hover { background: var(--ds-surface, #fff); color: var(--ds-text, #0f172a); }
    .pt-tab.active { background: var(--ds-surface, #fff); border-color: var(--ds-border, #e2e8f0); color: var(--ds-text, #0f172a); box-shadow: 0 1px 2px rgba(15,23,42,.06); }
    .pt-tab .n { min-width: 22px; height: 22px; padding: 0 6px; border-radius: 999px; background: #e2e8f0; color: #475569; font-size: .72rem; display: inline-flex; align-items: center; justify-content: center; }
    .pt-tab.has-work .n { background: #4f46e5; color: #fff; }
    .pt-view { display: inline-flex; flex: none; padding: 3px; border-radius: 12px; background: #e2e8f0; }
    .pt-view button { border: 0; background: transparent; height: 32px; padding: 0 12px; border-radius: 9px; font-weight: 700; font-size: .8rem; color: #475569; }
    .pt-view button.active { background: var(--ds-surface, #fff); color: #0f172a; box-shadow: 0 1px 2px rgba(15,23,42,.08); }

    .pt-tabhead { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; min-height: 34px; }
    .pt-tabhead .hint { font-size: .84rem; color: var(--ds-text-muted, #64748b); }
    .pt-tabhead .btn { margin-left: auto; border-radius: 999px; font-weight: 700; font-size: .8rem; }

    .pt-row { background: var(--ds-surface, #fff); border: 1px solid var(--ds-border, #e2e8f0); border-radius: 16px; margin-bottom: 10px; transition: border-color .15s, box-shadow .15s; }
    .pt-row:hover { border-color: #c7d2fe; }
    .pt-row.is-late, .pt-row.is-error { border-color: #fca5a5; }
    .pt-row.flash { box-shadow: 0 0 0 3px #a5b4fc; }
    .pt-line { display: grid; grid-template-columns: 62px minmax(0, 1fr) 190px auto 40px; gap: 16px; align-items: center; padding: 14px 16px; }
    .pt-date { width: 62px; text-align: center; border-radius: 12px; background: #08347a; color: #fff; padding: 7px 4px; }
    .pt-date .d { font-size: .62rem; text-transform: uppercase; letter-spacing: 1px; color: #93c5fd; font-weight: 700; }
    .pt-date .n { font-size: 1.15rem; font-weight: 800; line-height: 1.15; }
    .pt-date .h { font-size: .68rem; color: #bfdbfe; }
    .pt-info { min-width: 0; cursor: pointer; }
    .pt-title { font-size: .98rem; font-weight: 800; color: var(--ds-text, #0f172a); line-height: 1.3; margin: 0; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
    .pt-meta { display: flex; flex-wrap: wrap; gap: 6px 12px; align-items: center; margin-top: 5px; font-size: .78rem; color: var(--ds-text-muted, #64748b); }
    .pt-meta .kw { color: #4338ca; font-weight: 600; }
    .pt-meta .late { color: #dc2626; font-weight: 700; }
    .pt-meta .more { color: #4f46e5; font-weight: 700; }
    .pt-meta .more i { transition: transform .15s; }
    .pt-row.open .pt-meta .more i { transform: rotate(180deg); }

    .pt-steps { display: flex; flex-direction: column; gap: 6px; }
    .pt-steps .dots { display: flex; gap: 4px; }
    .pt-steps .dots span { flex: 1; height: 6px; border-radius: 99px; background: #e2e8f0; }
    .pt-steps .dots span.on { background: #4f46e5; }
    .pt-steps.erro .dots span.on:last-of-type { background: #dc2626; }
    .pt-steps.done .dots span.on { background: #16a34a; }
    .pt-steps .lbl { display: inline-flex; align-items: center; gap: 6px; font-size: .74rem; font-weight: 800; }
    .pt-steps .lbl i { font-size: .7rem; }

    .pt-act .btn { border-radius: 999px; font-weight: 800; font-size: .82rem; white-space: nowrap; padding: 8px 16px; }
    .pt-act .when { font-size: .8rem; font-weight: 700; color: #166534; white-space: nowrap; }
    .pt-more { width: 36px; height: 36px; border-radius: 10px; border: 1px solid transparent; background: transparent; color: #64748b; }
    .pt-more:hover, .pt-more[aria-expanded="true"] { background: #f1f5f9; border-color: #e2e8f0; color: #0f172a; }
    .pt-menu { border: 0; border-radius: 14px; padding: 6px; box-shadow: 0 18px 40px -12px rgba(15,23,42,.25); min-width: 220px; }
    .pt-menu .dropdown-item { border-radius: 9px; font-size: .86rem; font-weight: 600; padding: 8px 12px; display: flex; gap: 10px; align-items: center; }
    .pt-menu .dropdown-item i { width: 16px; text-align: center; color: #64748b; }
    .pt-menu .dropdown-item.danger, .pt-menu .dropdown-item.danger i { color: #dc2626; }
    .pt-menu form { margin: 0; }

    .pt-detail { display: none; border-top: 1px dashed var(--ds-border, #e2e8f0); padding: 14px 16px 16px 94px; font-size: .88rem; color: var(--ds-text, #334155); }
    .pt-row.open .pt-detail { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 28px; }
    .pt-detail .k { font-size: .68rem; text-transform: uppercase; letter-spacing: .8px; font-weight: 800; color: var(--ds-text-muted, #94a3b8); margin-bottom: 4px; }
    .pt-detail ul { margin: 0; padding-left: 18px; }
    .pt-detail .err { grid-column: 1 / -1; color: #991b1b; background: #fef2f2; border-radius: 10px; padding: 10px 12px; }

    .pt-empty { text-align: center; padding: 46px 20px; background: var(--ds-surface, #fff); border: 1px dashed var(--ds-border, #cbd5e1); border-radius: 16px; color: var(--ds-text-muted, #64748b); }
    .pt-empty i { font-size: 1.6rem; color: #a5b4fc; margin-bottom: 10px; display: block; }
    .pt-empty b { color: var(--ds-text, #0f172a); display: block; margin-bottom: 4px; }

    /* calendário */
    .pt-cal { background: var(--ds-surface, #fff); border: 1px solid var(--ds-border, #e2e8f0); border-radius: 18px; padding: 16px; }
    .pt-cal-head { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
    .pt-cal-head h3 { font-size: 1.05rem; font-weight: 800; margin: 0; flex: 1; color: var(--ds-text, #0f172a); }
    .pt-cal-head button { width: 34px; height: 34px; border-radius: 10px; border: 1px solid var(--ds-border, #e2e8f0); background: transparent; color: #475569; }
    .pt-cal-head button:disabled { opacity: .35; }
    .pt-legend { display: flex; gap: 12px; flex-wrap: wrap; font-size: .74rem; color: #64748b; margin-right: 8px; }
    .pt-legend span::before { content: ''; display: inline-block; width: 9px; height: 9px; border-radius: 3px; margin-right: 5px; background: var(--c); vertical-align: -1px; }
    .pt-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .pt-grid .wd { font-size: .68rem; text-transform: uppercase; letter-spacing: 1px; font-weight: 800; color: #94a3b8; padding: 0 6px 4px; }
    .pt-day { min-height: 104px; border-radius: 12px; background: #f8fafc; padding: 6px; display: flex; flex-direction: column; gap: 4px; }
    .pt-day.out { background: transparent; }
    .pt-day.out .num { color: #cbd5e1; }
    .pt-day .num { font-size: .76rem; font-weight: 800; color: #64748b; padding: 2px 4px; }
    .pt-day.today .num { color: #fff; background: #4f46e5; border-radius: 7px; align-self: flex-start; padding: 2px 7px; }
    .pt-ev { display: block; width: 100%; text-align: left; border: 0; border-radius: 8px; padding: 5px 7px; font-size: .72rem; font-weight: 700; line-height: 1.3;
        background: var(--bg); color: var(--fg); }
    .pt-ev span { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .pt-ev:hover { filter: brightness(.96); }
    .pt-free { width: 100%; border: 1.5px dashed #c7d2fe; background: #fff; color: #4f46e5; border-radius: 8px; padding: 5px 7px; font-size: .72rem; font-weight: 700; text-align: left; }
    .pt-free:hover { background: #eef2ff; }

    /* janelas */
    .pt-drawer { width: 440px !important; max-width: 100%; border-left: 0 !important; }
    .pt-drawer .offcanvas-header { padding: 22px 24px 8px; }
    .pt-drawer .offcanvas-title { font-weight: 800; font-size: 1.15rem; }
    .pt-drawer .offcanvas-body { padding: 8px 24px 24px; }
    .pt-form label { font-size: .76rem; font-weight: 700; color: #64748b; margin: 14px 0 5px; display: block; }
    .pt-form .help { font-size: .76rem; color: #94a3b8; margin-top: 4px; }
    .pt-form .form-control, .pt-form .form-select { border-radius: 10px; }
    .pt-drawer-foot { position: sticky; bottom: -24px; background: inherit; padding: 16px 0 0; margin-top: 18px; display: flex; gap: 8px; }
    .pt-drawer-foot .btn { border-radius: 999px; font-weight: 800; flex: 1; }
    .pt-only-date [data-full] { display: none; }

    #pt-preview .modal-content { border: 0; border-radius: 20px; overflow: hidden; }
    #pt-preview .modal-header { border: 0; padding: 18px 24px; background: #f8fafc; }
    #pt-preview .modal-title { font-weight: 800; font-size: 1rem; }
    #pt-preview .modal-body { padding: 0; background: #fff; }
    #pt-preview .modal-footer { border-top: 1px solid #e2e8f0; padding: 14px 20px; gap: 8px; }
    #pt-preview .modal-footer .btn { border-radius: 999px; font-weight: 800; }
    .pv { max-width: 760px; margin: 0 auto; padding: 28px 32px 40px; font-family: 'Inter', sans-serif; color: #334155; }
    .pv-check { background: #fffbeb; border: 1px solid #fde68a; border-radius: 14px; padding: 14px 18px; margin-bottom: 24px; font-size: .9rem; }
    .pv-check-title { font-weight: 800; color: #92400e; margin-bottom: 6px; }
    .pv-check ul { margin: 0; padding-left: 18px; color: #78350f; }
    .pv-cover { width: 100%; border-radius: 16px; margin-bottom: 22px; }
    .pv-title { font-size: 1.9rem; font-weight: 800; color: #0f172a; line-height: 1.2; letter-spacing: -.5px; margin: 0 0 10px; }
    .pv-excerpt { font-size: 1.05rem; color: #64748b; margin-bottom: 26px; }
    .pv-body { font-size: 1.04rem; line-height: 1.8; }
    .pv-body p { margin-bottom: 20px; }
    .pv-body h2 { color: #0f172a; font-weight: 800; font-size: 1.5rem; margin: 40px 0 14px; letter-spacing: -.3px; }
    .pv-body h3 { color: #0f172a; font-weight: 700; font-size: 1.18rem; margin: 30px 0 10px; }
    .pv-body h2 + h3 { margin-top: 18px; }
    .pv-body ul, .pv-body ol { margin-bottom: 22px; padding-left: 20px; }
    .pv-body li { margin-bottom: 8px; }
    .pv-body img { display: block; max-width: 100%; height: auto; border-radius: 14px; margin: 24px 0; }
    .pv-body blockquote { border-left: 4px solid #6366f1; background: #f8fafc; border-radius: 0 12px 12px 0; padding: 16px 22px; margin: 26px 0; font-style: italic; }
    .pv-body a { color: #4f46e5; text-decoration: underline; }
    .pv-loading { padding: 80px 20px; text-align: center; color: #94a3b8; }

    @media (max-width: 1100px) {
        .pt-line { grid-template-columns: 62px minmax(0, 1fr) auto 40px; }
        .pt-steps { display: none; }
    }
    @media (max-width: 700px) {
        .pt-line { grid-template-columns: 54px minmax(0, 1fr) 36px; gap: 12px; }
        .pt-act { grid-column: 1 / -1; }
        .pt-act .btn { width: 100%; }
        .pt-detail { padding-left: 16px; }
        .pt-row.open .pt-detail { grid-template-columns: 1fr; }
        .pt-day { min-height: 70px; }
        .pt-ev, .pt-free { font-size: 0; padding: 4px; min-height: 10px; }
    }
</style>

{{-- Topo --}}
<div class="pt-head">
    <div class="grow">
        <div class="pt-crumb">Admin / CMS / <a href="{{ route('admin.blog.index') }}">Blog</a></div>
        <h2 class="pt-h1">Pauta do blog</h2>
        <p class="pt-sub">A IA sugere os temas e você aprova. O texto é escrito {{ $cfg['write_ahead'] }} dias antes e só vai ao ar depois que você aprovar o texto.</p>
    </div>
    <div class="pt-head-actions">
        <button type="button" class="pt-icon-btn" data-pt-new><i class="fas fa-plus"></i> Incluir tema</button>
        <button type="button" class="pt-icon-btn" data-bs-toggle="offcanvas" data-bs-target="#pt-config" aria-label="Configuração da pauta"><i class="fas fa-gear"></i> Configuração</button>
        <form method="POST" action="{{ route('admin.blog.pauta.suggest') }}" class="m-0">@csrf
            <button class="btn btn-primary pt-main-btn" {{ $suggesting || !$emptySlots ? 'disabled' : '' }}>
                <i class="fas fa-wand-magic-sparkles me-1"></i>
                {{ $suggesting ? 'IA montando a pauta…' : ($emptySlots ? "Sugerir temas · {$emptySlots} " . ($emptySlots === 1 ? 'data livre' : 'datas livres') : 'Pauta completa') }}
            </button>
        </form>
    </div>
</div>

@if(session('success'))<div class="alert alert-success rounded-3">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger rounded-3">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger rounded-3">{{ $errors->first() }}</div>@endif
@if($lastSuggest && empty($lastSuggest['ok']))
    <div class="pt-strip warn"><i class="fas fa-triangle-exclamation"></i> A última sugestão de temas falhou: {{ $lastSuggest['error'] ?? 'erro desconhecido' }}. Tente de novo.</div>
@endif
@if(!$cfg['enabled'])
    <div class="pt-strip off"><i class="fas fa-power-off"></i>
        <span>A pauta automática está <b>desligada</b>: nada é sugerido, escrito ou publicado sozinho.</span>
        <button type="button" class="btn btn-sm btn-dark" data-bs-toggle="offcanvas" data-bs-target="#pt-config">Ligar</button>
    </div>
@endif
@if($attention)
    <div class="pt-strip warn"><i class="fas fa-circle-exclamation"></i>
        <span><b>{{ $attention }} {{ $attention === 1 ? 'tema precisa' : 'temas precisam' }} de atenção</b>: data passou sem aprovação ou houve erro ao escrever.</span>
        <button type="button" class="btn btn-sm btn-outline-danger" data-pt-tab="todos" data-pt-filter="attention">Ver</button>
    </div>
@endif

{{-- Abas e visão --}}
<div class="pt-bar">
    <div class="pt-tabs" role="tablist" id="pt-tabs" @if($view === 'calendario') hidden @endif>
        @foreach($tabs as $key => [$label, $icon])
            @php $n = $key === 'todos' ? $pautas->count() : (int) ($groupCounts[$key] ?? 0); @endphp
            <button type="button" role="tab" class="pt-tab {{ $listTab === $key ? 'active' : '' }} {{ in_array($key, ['aprovar', 'revisar'], true) && $n ? 'has-work' : '' }}" data-pt-tab="{{ $key }}">
                <i class="fas {{ $icon }}"></i> {{ $label }} <span class="n">{{ $n }}</span>
            </button>
        @endforeach
    </div>
    <div class="pt-view ms-auto" role="group" aria-label="Visão">
        <button type="button" class="{{ $view === 'lista' ? 'active' : '' }}" data-pt-view="lista"><i class="fas fa-list me-1"></i> Lista</button>
        <button type="button" class="{{ $view === 'calendario' ? 'active' : '' }}" data-pt-view="calendario"><i class="fas fa-calendar me-1"></i> Calendário</button>
    </div>
</div>

{{-- Lista --}}
<div id="pt-list" @if($view === 'calendario') hidden @endif>
    @php $tabHints = [
        'aprovar'    => 'Temas que a IA sugeriu. Aprove os que fizerem sentido; o texto é escrito perto da data.',
        'revisar'    => 'Textos prontos. Revise e aprove para irem ao ar sozinhos na data.',
        'producao'   => 'Temas aprovados esperando a data de escrita, sendo escritos agora ou com erro.',
        'agendados'  => 'Textos aprovados. Vão ao ar sozinhos na data e hora marcadas.',
        'publicados' => 'Já estão no blog.',
        'todos'      => 'Toda a pauta, em ordem de data.',
    ]; @endphp
    @foreach($tabHints as $key => $hint)
        <div class="pt-tabhead" data-pt-head="{{ $key }}" @if($listTab !== $key) hidden @endif>
            <span class="hint">{{ $hint }}</span>
            @if($key === 'aprovar' && $nSug > 1)
                <form method="POST" action="{{ route('admin.blog.pauta.approve-all') }}" class="ms-auto m-0" onsubmit="return confirm('Aprovar as {{ $nSug }} sugestões da IA?');">@csrf
                    <button class="btn btn-sm btn-outline-primary"><i class="fas fa-check-double me-1"></i> Aprovar todas ({{ $nSug }})</button>
                </form>
            @endif
        </div>
    @endforeach

    @foreach($pautas as $p)
        @php
            [$bg, $fg, $ic] = $chip[$p->status] ?? ['#f1f5f9', '#334155', 'fa-circle'];
            $step = $p->step();
            $onlyDate = in_array($p->status, [BlogPauta::RASCUNHO, BlogPauta::AGENDADA], true);
            $editable = in_array($p->status, [BlogPauta::SUGERIDA, BlogPauta::APROVADA, BlogPauta::ERRO, BlogPauta::RASCUNHO, BlogPauta::AGENDADA], true);
            $data = [
                'id' => $p->id, 'title' => $p->title, 'keyword' => $p->keyword, 'angle' => $p->angle,
                'questions' => implode("\n", $p->questions ?? []), 'date' => $p->scheduled_for->format('Y-m-d'),
                'time' => $p->scheduled_for->format('H:i'), 'onlyDate' => $onlyDate,
                'action' => route('admin.blog.pauta.update', $p),
            ];
            $when = $p->scheduled_for->format('d/m');
        @endphp
        <div class="pt-row {{ $p->isLate() ? 'is-late' : '' }} {{ $p->status === BlogPauta::ERRO ? 'is-error' : '' }}"
             id="pauta-{{ $p->id }}" data-group="{{ $p->group() }}" data-attention="{{ $p->isLate() || $p->status === BlogPauta::ERRO ? 1 : 0 }}"
             @if($listTab !== 'todos' && $listTab !== $p->group()) hidden @endif>
            <div class="pt-line">
                <div class="pt-date">
                    <div class="d">{{ $dias[$p->scheduled_for->dayOfWeek] }}</div>
                    <div class="n">{{ $when }}</div>
                    <div class="h">{{ $p->scheduled_for->format('H:i') }}</div>
                </div>

                <div class="pt-info" data-pt-toggle tabindex="0" role="button" aria-expanded="false" aria-controls="pauta-det-{{ $p->id }}">
                    <h3 class="pt-title">{{ $p->post->title ?? $p->title }}</h3>
                    <div class="pt-meta">
                        @if($p->keyword)<span class="kw"><i class="fas fa-magnifying-glass me-1"></i>{{ $p->keyword }}</span>@endif
                        @if($p->source === 'manual')<span><i class="fas fa-user me-1"></i>tema seu</span>@endif
                        @if($p->isLate())<span class="late"><i class="fas fa-clock me-1"></i>a data passou: não vai ao ar sem aprovação</span>@endif
                        @if($p->status === BlogPauta::ERRO)<span class="late"><i class="fas fa-triangle-exclamation me-1"></i>erro ao escrever</span>@endif
                        <span class="more">Detalhes <i class="fas fa-chevron-down"></i></span>
                    </div>
                </div>

                <div class="pt-steps {{ $p->status === BlogPauta::ERRO ? 'erro' : '' }} {{ $step === 5 ? 'done' : '' }}" title="{{ implode(' → ', BlogPauta::ETAPAS) }}">
                    <div class="dots">@for($i = 1; $i <= 5; $i++)<span class="{{ $i <= $step ? 'on' : '' }}"></span>@endfor</div>
                    <span class="lbl" style="color:{{ $fg }}"><i class="fas {{ $ic }}"></i> {{ $p->label() }}</span>
                </div>

                <div class="pt-act">
                    @switch($p->status)
                        @case(BlogPauta::SUGERIDA)
                            <form method="POST" action="{{ route('admin.blog.pauta.approve', $p) }}" class="m-0">@csrf<button class="btn btn-success"><i class="fas fa-check me-1"></i> Aprovar tema</button></form>
                            @break
                        @case(BlogPauta::APROVADA)
                            <form method="POST" action="{{ route('admin.blog.pauta.write', $p) }}" class="m-0">@csrf<button class="btn btn-outline-primary"><i class="fas fa-pen-nib me-1"></i> Escrever agora</button></form>
                            @break
                        @case(BlogPauta::ESCREVENDO)
                            <button class="btn btn-light" disabled><span class="spinner-border spinner-border-sm me-1"></span> Escrevendo…</button>
                            @break
                        @case(BlogPauta::ERRO)
                            <form method="POST" action="{{ route('admin.blog.pauta.write', $p) }}" class="m-0">@csrf<button class="btn btn-danger"><i class="fas fa-rotate me-1"></i> Tentar de novo</button></form>
                            @break
                        @case(BlogPauta::RASCUNHO)
                            @if($p->post)
                                <button type="button" class="btn btn-warning" data-pt-preview="{{ route('admin.blog.pauta.preview', $p) }}"
                                        data-approve="{{ route('admin.blog.pauta.approve-text', $p) }}" data-rewrite="{{ route('admin.blog.pauta.write', $p) }}"
                                        data-cms="{{ route('admin.blog.edit', $p->post_id) }}" data-when="{{ $p->scheduled_for->format('d/m \à\s H:i') }}" data-past="{{ $p->scheduled_for->isPast() ? 1 : 0 }}">
                                    <i class="fas fa-eye me-1"></i> Revisar texto
                                </button>
                            @endif
                            @break
                        @case(BlogPauta::AGENDADA)
                            <span class="when"><i class="fas fa-calendar-check me-1"></i> Vai ao ar {{ $when }} às {{ $p->scheduled_for->format('H:i') }}</span>
                            @break
                        @case(BlogPauta::PUBLICADA)
                            @if($p->post)<a href="{{ route('public.blog.show', $p->post->slug) }}" target="_blank" rel="noopener" class="btn btn-light"><i class="fas fa-up-right-from-square me-1"></i> Ver no blog</a>@endif
                            @break
                    @endswitch
                </div>

                <div class="dropdown">
                    <button type="button" class="pt-more" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações"><i class="fas fa-ellipsis"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end pt-menu">
                        @if($editable)
                            <li><button type="button" class="dropdown-item" data-pt-edit='@json($data)'><i class="fas fa-pen"></i> {{ $onlyDate ? 'Mudar a data' : 'Editar tema e data' }}</button></li>
                        @endif
                        @if(in_array($p->status, [BlogPauta::RASCUNHO, BlogPauta::AGENDADA], true) && $p->post)
                            <li><button type="button" class="dropdown-item" data-pt-preview="{{ route('admin.blog.pauta.preview', $p) }}" data-cms="{{ route('admin.blog.edit', $p->post_id) }}"
                                @if($p->status === BlogPauta::RASCUNHO) data-approve="{{ route('admin.blog.pauta.approve-text', $p) }}" data-rewrite="{{ route('admin.blog.pauta.write', $p) }}" data-when="{{ $p->scheduled_for->format('d/m \à\s H:i') }}" data-past="{{ $p->scheduled_for->isPast() ? 1 : 0 }}" @endif>
                                <i class="fas fa-eye"></i> Ver prévia do texto</button></li>
                            <li><a class="dropdown-item" href="{{ route('admin.blog.edit', $p->post_id) }}"><i class="fas fa-file-pen"></i> Editar no CMS</a></li>
                        @endif
                        @if($p->status === BlogPauta::RASCUNHO)
                            <li><form method="POST" action="{{ route('admin.blog.pauta.write', $p) }}" onsubmit="return confirm('Escrever o texto de novo? O texto atual será substituído.');">@csrf<button class="dropdown-item"><i class="fas fa-rotate"></i> Escrever de novo</button></form></li>
                        @endif
                        @if($p->status === BlogPauta::AGENDADA)
                            <li><form method="POST" action="{{ route('admin.blog.pauta.unschedule', $p) }}">@csrf<button class="dropdown-item"><i class="fas fa-ban"></i> Cancelar agendamento</button></form></li>
                        @endif
                        @if($p->status === BlogPauta::PUBLICADA && $p->post)
                            <li><a class="dropdown-item" href="{{ route('admin.blog.edit', $p->post_id) }}"><i class="fas fa-file-pen"></i> Editar no CMS</a></li>
                        @endif
                        @if(!in_array($p->status, [BlogPauta::PUBLICADA, BlogPauta::ESCREVENDO], true))
                            <li><hr class="dropdown-divider"></li>
                            <li><form method="POST" action="{{ route('admin.blog.pauta.discard', $p) }}" onsubmit="return confirm('Descartar este tema? A data fica livre para uma nova sugestão.');">@csrf<button class="dropdown-item danger"><i class="fas fa-xmark"></i> Descartar</button></form></li>
                        @endif
                    </ul>
                </div>
            </div>

            <div class="pt-detail" id="pauta-det-{{ $p->id }}">
                @if($p->status === BlogPauta::ERRO && $p->error)<div class="err"><i class="fas fa-triangle-exclamation me-1"></i>{{ $p->error }}</div>@endif
                <div><div class="k">O leitor vai conseguir</div>{{ $p->angle ?: '—' }}</div>
                <div><div class="k">Por que nesta data</div>{{ $p->reason ?: ($p->source === 'manual' ? 'Tema incluído por você.' : '—') }}</div>
                <div><div class="k">Perguntas do leitor</div>
                    @if($p->questions)<ul>@foreach($p->questions as $q)<li>{{ $q }}</li>@endforeach</ul>@else — @endif
                </div>
                <div><div class="k">Etapas</div>{{ implode(' → ', array_slice(BlogPauta::ETAPAS, 0, max(1, $step))) }}</div>
            </div>
        </div>
    @endforeach

    @foreach($tabs as $key => [$label, $icon])
        @php $n = $key === 'todos' ? $pautas->count() : (int) ($groupCounts[$key] ?? 0); @endphp
        @if(!$n)
            <div class="pt-empty" data-pt-empty="{{ $key }}" @if($listTab !== $key) hidden @endif>
                <i class="fas {{ $key === 'todos' ? 'fa-calendar-alt' : 'fa-circle-check' }}"></i>
                @if($key === 'todos')
                    <b>A pauta ainda está vazia.</b> Clique em <b class="d-inline">Sugerir temas</b> para a IA propor os artigos das próximas semanas.
                @else
                    <b>Nada aqui agora.</b> {{ ['aprovar' => 'Não há sugestões esperando aprovação.', 'revisar' => 'Nenhum texto esperando revisão.', 'producao' => 'Nenhum tema em produção.', 'agendados' => 'Nenhum texto agendado.', 'publicados' => 'Nenhum texto da pauta publicado ainda.'][$key] }}
                @endif
            </div>
        @endif
    @endforeach
</div>

{{-- Calendário --}}
<div id="pt-calendar" @if($view !== 'calendario') hidden @endif>
    <div class="pt-cal">
        @foreach($calendar as $mi => $month)
            <div class="pt-month" data-month="{{ $mi }}" @if($mi > 0) hidden @endif>
                <div class="pt-cal-head">
                    <button type="button" data-pt-month="{{ $mi - 1 }}" @if($mi === 0) disabled @endif aria-label="Mês anterior"><i class="fas fa-chevron-left"></i></button>
                    <button type="button" data-pt-month="{{ $mi + 1 }}" @if($mi === count($calendar) - 1) disabled @endif aria-label="Próximo mês"><i class="fas fa-chevron-right"></i></button>
                    <h3>{{ $month['label'] }}</h3>
                    <div class="pt-legend d-none d-md-flex">
                        <span style="--c:#6366f1">Para aprovar</span><span style="--c:#f97316">Para revisar</span><span style="--c:#0ea5e9">Em produção</span><span style="--c:#16a34a">Agendado</span><span style="--c:#94a3b8">Publicado</span>
                    </div>
                </div>
                <div class="pt-grid">
                    @foreach(['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'] as $wd)<div class="wd">{{ $wd }}</div>@endforeach
                    @foreach($month['days'] as $day)
                        <div class="pt-day {{ $day['in'] ? '' : 'out' }} {{ $day['today'] ? 'today' : '' }}">
                            <span class="num">{{ $day['date']->day }}</span>
                            @if($day['in'])
                                @foreach($day['items'] as $p)
                                    @php [$bg, $fg] = $chip[$p->status] ?? ['#f1f5f9', '#334155']; @endphp
                                    <button type="button" class="pt-ev" style="--bg:{{ $bg }};--fg:{{ $fg }}" data-pt-goto="{{ $p->id }}" title="{{ $p->label() }} · {{ $p->scheduled_for->format('H:i') }} · {{ $p->post->title ?? $p->title }}">
                                        <span>{{ $p->scheduled_for->format('H:i') }} · {{ $p->post->title ?? $p->title }}</span>
                                    </button>
                                @endforeach
                                @foreach($day['free'] as $slot)
                                    <button type="button" class="pt-free" data-pt-new data-date="{{ $slot->format('Y-m-d') }}" data-time="{{ $slot->format('H:i') }}" title="Data livre: incluir um tema">
                                        <i class="fas fa-plus me-1"></i>{{ $slot->format('H:i') }} livre
                                    </button>
                                @endforeach
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</div>

{{-- Janela: incluir / editar tema --}}
<div class="offcanvas offcanvas-end pt-drawer" tabindex="-1" id="pt-edit" aria-labelledby="pt-edit-title">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="pt-edit-title">Incluir tema</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>
    </div>
    <div class="offcanvas-body">
        <form method="POST" action="{{ route('admin.blog.pauta.store') }}" class="pt-form" id="pt-edit-form">@csrf
            <p class="help mb-0" id="pt-edit-help">O tema entra aprovado. O texto é escrito {{ $cfg['write_ahead'] }} dias antes da data e espera a sua revisão.</p>
            <div data-full>
                <label for="pe-title">Tema</label>
                <input id="pe-title" name="title" class="form-control" maxlength="160" required placeholder="Ex.: Como fazer a ata de eleição da diretoria">
                <label for="pe-kw">Palavra-chave no Google</label>
                <input id="pe-kw" name="keyword" class="form-control" maxlength="120" placeholder="Ex.: ata de eleição associação">
                <div class="help">O que a pessoa digitaria para achar este artigo.</div>
                <label for="pe-angle">O leitor vai conseguir…</label>
                <input id="pe-angle" name="angle" class="form-control" maxlength="600" placeholder="Ex.: registrar a ata no cartório na primeira tentativa">
                <label for="pe-q">Perguntas do leitor</label>
                <textarea id="pe-q" name="questions" class="form-control" rows="4" placeholder="Uma por linha"></textarea>
                <div class="help">Viram as perguntas frequentes do artigo.</div>
            </div>
            <input type="hidden" name="title" id="pe-title-hidden" disabled>
            <div class="row g-2">
                <div class="col-7"><label for="pe-date">Data</label><input id="pe-date" type="date" name="date" class="form-control" required value="{{ now()->addWeek()->format('Y-m-d') }}"></div>
                <div class="col-5"><label for="pe-time">Horário</label><input id="pe-time" type="time" name="time" class="form-control" required value="{{ $cfg['slots'][0]['time'] ?? '09:00' }}"></div>
            </div>
            <div class="pt-drawer-foot">
                <button type="button" class="btn btn-light" data-bs-dismiss="offcanvas">Cancelar</button>
                <button class="btn btn-primary" id="pt-edit-submit">Incluir e aprovar</button>
            </div>
        </form>
    </div>
</div>

{{-- Janela: configuração --}}
<div class="offcanvas offcanvas-end pt-drawer" tabindex="-1" id="pt-config" aria-labelledby="pt-config-title">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="pt-config-title">Configuração da pauta</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>
    </div>
    <div class="offcanvas-body">
        <form method="POST" action="{{ route('admin.blog.pauta.config') }}" class="pt-form">@csrf
            <div class="form-check form-switch d-flex align-items-center gap-2 mt-2">
                <input class="form-check-input" type="checkbox" role="switch" id="pc-enabled" name="enabled" value="1" {{ $cfg['enabled'] ? 'checked' : '' }} style="width:2.6em;height:1.4em">
                <label class="form-check-label fw-bold m-0" for="pc-enabled" style="font-size:.92rem;color:inherit">Pauta automática ligada</label>
            </div>
            <div class="help">Ligada, a IA sugere temas todo dia, escreve os aprovados e publica os textos aprovados na data.</div>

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

            <label for="pc-ahead">Escrever o texto quantos dias antes</label>
            <input id="pc-ahead" type="number" min="2" max="14" name="write_ahead" class="form-control" value="{{ $cfg['write_ahead'] }}">
            <div class="help">Tempo que você tem para revisar antes da data.</div>
            <label for="pc-hor">Sugerir temas para os próximos (dias)</label>
            <input id="pc-hor" type="number" min="7" max="60" name="horizon" class="form-control" value="{{ $cfg['horizon'] }}">

            <div class="pt-drawer-foot">
                <button type="button" class="btn btn-light" data-bs-dismiss="offcanvas">Cancelar</button>
                <button class="btn btn-primary"><i class="fas fa-save me-1"></i> Salvar</button>
            </div>
        </form>
    </div>
</div>

{{-- Janela: prévia do texto --}}
<div class="modal fade" id="pt-preview" tabindex="-1" aria-labelledby="pt-preview-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="pt-preview-title"><i class="fas fa-eye me-2 text-warning"></i>Prévia do texto, como vai aparecer no blog</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body" id="pt-preview-body"><div class="pv-loading">Carregando…</div></div>
            <div class="modal-footer">
                <a href="#" class="btn btn-light me-auto" id="pv-cms"><i class="fas fa-file-pen me-1"></i> Editar no CMS</a>
                <form method="POST" id="pv-rewrite" class="m-0" onsubmit="return confirm('Escrever o texto de novo? O texto atual será substituído.');">@csrf<button class="btn btn-outline-secondary"><i class="fas fa-rotate me-1"></i> Escrever de novo</button></form>
                <form method="POST" id="pv-approve" class="m-0">@csrf<button class="btn btn-success"><i class="fas fa-calendar-check me-1"></i> <span>Aprovar e publicar</span></button></form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => [...r.querySelectorAll(s)];
    const setQuery = (k, v) => { try { const u = new URL(location.href); u.searchParams.set(k, v); history.replaceState(null, '', u); } catch (e) {} };

    // abas
    function showTab(tab, filter) {
        $$('.pt-tab').forEach(b => b.classList.toggle('active', b.dataset.ptTab === tab));
        $$('[data-pt-head]').forEach(h => h.hidden = h.dataset.ptHead !== tab);
        $$('.pt-row').forEach(r => r.hidden = filter === 'attention' ? r.dataset.attention !== '1' : !(tab === 'todos' || r.dataset.group === tab));
        $$('[data-pt-empty]').forEach(e => e.hidden = e.dataset.ptEmpty !== tab || filter === 'attention');
        setQuery('aba', tab);
    }
    function showView(view) {
        $$('[data-pt-view]').forEach(b => b.classList.toggle('active', b.dataset.ptView === view));
        $('#pt-list').hidden = view !== 'lista';
        $('#pt-tabs').hidden = view !== 'lista';
        $('#pt-calendar').hidden = view !== 'calendario';
        if (view === 'calendario') setQuery('aba', 'calendario');
        else showTab(($('.pt-tab.active') || {}).dataset?.ptTab || 'todos');
    }
    $$('[data-pt-tab]').forEach(b => b.addEventListener('click', () => { showView('lista'); showTab(b.dataset.ptTab, b.dataset.ptFilter); }));
    $$('[data-pt-view]').forEach(b => b.addEventListener('click', () => showView(b.dataset.ptView)));

    // detalhes do card
    $$('[data-pt-toggle]').forEach(el => {
        const toggle = () => { const row = el.closest('.pt-row'); row.classList.toggle('open'); el.setAttribute('aria-expanded', row.classList.contains('open')); };
        el.addEventListener('click', toggle);
        el.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); } });
    });

    // calendário
    $$('[data-pt-month]').forEach(b => b.addEventListener('click', () => {
        $$('.pt-month').forEach(m => m.hidden = m.dataset.month !== b.dataset.ptMonth);
    }));
    $$('[data-pt-goto]').forEach(b => b.addEventListener('click', () => {
        showView('lista'); showTab('todos');
        const row = document.getElementById('pauta-' + b.dataset.ptGoto);
        if (!row) return;
        row.classList.add('open', 'flash');
        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => row.classList.remove('flash'), 1600);
    }));

    // incluir / editar
    const drawerEl = $('#pt-edit'), form = $('#pt-edit-form');
    const drawer = () => bootstrap.Offcanvas.getOrCreateInstance(drawerEl);
    function openForm(d) {
        const edit = !!d.id;
        form.action = edit ? d.action : @json(route('admin.blog.pauta.store'));
        $('#pt-edit-title').textContent = edit ? (d.onlyDate ? 'Mudar a data' : 'Editar tema') : 'Incluir tema';
        $('#pt-edit-submit').textContent = edit ? 'Salvar' : 'Incluir e aprovar';
        $('#pt-edit-help').textContent = edit
            ? (d.onlyDate ? 'O texto já foi escrito: aqui só muda a data. Para mudar o texto, use "Editar no CMS".' : 'As mudanças valem para o texto que a IA vai escrever.')
            : @json('O tema entra aprovado. O texto é escrito ' . $cfg['write_ahead'] . ' dias antes da data e espera a sua revisão.');
        form.classList.toggle('pt-only-date', !!d.onlyDate);
        $('#pe-title').disabled = !!d.onlyDate;
        $('#pe-title-hidden').disabled = !d.onlyDate;
        $('#pe-title').value = $('#pe-title-hidden').value = d.title || '';
        $('#pe-kw').value = d.keyword || '';
        $('#pe-angle').value = d.angle || '';
        $('#pe-q').value = d.questions || '';
        if (d.date) $('#pe-date').value = d.date;
        if (d.time) $('#pe-time').value = d.time;
        drawer().show();
    }
    $$('[data-pt-new]').forEach(b => b.addEventListener('click', () => openForm({ date: b.dataset.date, time: b.dataset.time })));
    $$('[data-pt-edit]').forEach(b => b.addEventListener('click', () => openForm(JSON.parse(b.dataset.ptEdit))));

    // prévia do texto
    const modalEl = $('#pt-preview');
    $$('[data-pt-preview]').forEach(b => b.addEventListener('click', () => {
        const body = $('#pt-preview-body');
        body.innerHTML = '<div class="pv-loading"><span class="spinner-border spinner-border-sm me-2"></span>Carregando o texto…</div>';
        $('#pv-cms').href = b.dataset.cms;
        const can = !!b.dataset.approve;
        $('#pv-approve').hidden = $('#pv-rewrite').hidden = !can;
        if (can) {
            $('#pv-approve').action = b.dataset.approve;
            $('#pv-rewrite').action = b.dataset.rewrite;
            $('#pv-approve span').textContent = b.dataset.past === '1' ? 'Aprovar e publicar agora' : 'Aprovar e publicar em ' + b.dataset.when;
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        fetch(b.dataset.ptPreview, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(r => r.ok ? r.text() : Promise.reject())
            .then(html => { body.innerHTML = html; })
            .catch(() => { body.innerHTML = '<div class="pv-loading">Não foi possível carregar a prévia. Use "Editar no CMS".</div>'; });
    }));

    @if($errors->has('slots')) bootstrap.Offcanvas.getOrCreateInstance($('#pt-config')).show(); @endif
})();
</script>
@endpush
@endsection

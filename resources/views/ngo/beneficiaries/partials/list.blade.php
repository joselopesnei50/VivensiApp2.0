{{--
    Lista de beneficiários (nova, "opção A"). Recebe do index:
      $beneficiaries (paginado, com attendances_count e attendances_max_date),
      $f (filtros), $stats, $ordem, $listOrders, $projectsByBenef, $letters, $shortcuts.
    A seleção em massa usa os mesmos ids do script do index (#bulk-*, .bulk-check).
--}}
@php
    $BLV = \App\Support\BeneficiaryListView::class;

    $qs = request()->except(['page']);
    $listUrl = function (array $set = [], array $unset = []) use ($qs) {
        $params = array_merge(\Illuminate\Support\Arr::except($qs, $unset), $set);
        $params = array_filter($params, fn ($v) => $v !== '' && $v !== null);
        return url('/ngo/beneficiaries') . ($params ? '?' . http_build_query($params) : '') . '#lista';
    };
    $curStatus = $f['status'] ?? '';
    $tabs = [
        ''          => ['Todos', $stats['total'] ?? 0],
        'active'    => ['Ativos', $stats['active'] ?? 0],
        'inactive'  => ['Inativos', $stats['inactive'] ?? 0],
        'graduated' => ['Graduados', $stats['graduated'] ?? 0],
    ];
    $semOn   = ($f['sem_atend'] ?? '') === '90';
    $termoOn = ($f['consent'] ?? '') === 'pendente';
    $novosOn = (string) ($f['novo_dias'] ?? '') === '30';
    $chips = [
        ['Sem atendimento há 90+ dias', $shortcuts['sem_atend'] ?? 0, $semOn,
            $semOn ? $listUrl([], ['sem_atend']) : $listUrl(['sem_atend' => '90', 'status' => 'active']), 'alerta'],
        ['Termo LGPD pendente', $shortcuts['termo'] ?? 0, $termoOn,
            $termoOn ? $listUrl([], ['consent']) : $listUrl(['consent' => 'pendente']), ''],
        ['Novos (30 dias)', $shortcuts['novos'] ?? 0, $novosOn,
            $novosOn ? $listUrl([], ['novo_dias']) : $listUrl(['novo_dias' => '30']), ''],
    ];
    $statusInfo = ['active' => ['Ativo', 'ok'], 'inactive' => ['Inativo', 'off'], 'graduated' => ['Graduado', 'grad']];
    $groupByLetter = $ordem === 'nome' && !empty($letters);
    $from = $beneficiaries->firstItem() ?? 0;
    $to   = $beneficiaries->lastItem() ?? 0;
    $novoCut = now()->subDays(30);
@endphp

<style>
    .bl-card{padding:0!important;overflow:visible}
    .bl-bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:14px 18px;border-bottom:1px solid var(--ds-border)}
    .bl-tabs{display:flex;flex-wrap:wrap;gap:4px;background:var(--vv-surface-soft);border-radius:12px;padding:4px}
    .bl-tabs a{padding:7px 14px;border-radius:9px;font-weight:600;font-size:.9rem;color:var(--ds-text-muted);text-decoration:none}
    .bl-tabs a b{font-weight:700;margin-left:2px}
    .bl-tabs a.on{background:var(--ds-surface);color:var(--ds-text);box-shadow:0 1px 3px rgba(15,23,42,.14)}
    .bl-tabs a.on b{color:var(--vv-link)}
    .bl-sort{display:flex;align-items:center;gap:8px;font-size:.88rem;color:var(--ds-text-muted);margin:0}
    .bl-sort select{font:inherit;font-size:.88rem;border:1px solid var(--ds-border);border-radius:10px;padding:7px 10px;background:var(--ds-surface);color:var(--ds-text)}
    .bl-chips{display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:12px 18px;border-bottom:1px solid var(--ds-border)}
    .bl-chips span.lbl{font-size:.85rem;font-weight:600;color:var(--ds-text-muted);margin-right:2px}
    .bl-chip{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--ds-border);border-radius:999px;padding:5px 12px;font-size:.85rem;font-weight:600;color:var(--ds-text);text-decoration:none;background:var(--ds-surface)}
    .bl-chip:hover{border-color:#a5b4fc;color:var(--ds-text)}
    .bl-chip.alerta{border-color:rgba(217,119,6,.35);background:rgba(245,158,11,.08);color:#92400e}
    .bl-chip.on{background:#4f46e5;border-color:#4f46e5;color:#fff}
    .bl-chip .x{font-weight:800;opacity:.8}
    .bl-body{display:flex}
    .bl-list{flex:1;min-width:0}
    .bl-top{display:flex;align-items:center;gap:10px;padding:10px 18px;font-size:.85rem;color:var(--ds-text-muted);border-bottom:1px solid var(--ds-border-light, var(--ds-border))}
    .bl-letter{display:flex;align-items:center;gap:10px;padding:14px 18px 6px;scroll-margin-top:90px}
    .bl-letter span{font-size:.8rem;font-weight:800;color:var(--vv-link);background:rgba(79,70,229,.1);border-radius:8px;width:28px;height:28px;display:flex;align-items:center;justify-content:center}
    .bl-letter small{font-size:.8rem;color:var(--ds-text-muted)}
    .bl-letter i{flex:1;height:1px;background:var(--ds-border)}
    .bl-row{display:grid;grid-template-columns:28px 44px minmax(0,1fr) 170px 118px auto;align-items:center;gap:14px;padding:12px 18px;border-bottom:1px solid var(--ds-border-light, var(--ds-border))}
    .bl-row:hover{background:var(--vv-surface-soft)}
    .bl-row input[type=checkbox]{width:18px;height:18px;accent-color:#4f46e5;margin:0;cursor:pointer}
    .bl-av{width:44px;height:44px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:.95rem;text-decoration:none}
    .bl-av.t0{background:rgba(79,70,229,.12);color:#4338ca}.bl-av.t1{background:rgba(219,39,119,.12);color:#be185d}
    .bl-av.t2{background:rgba(13,148,136,.14);color:#0f766e}.bl-av.t3{background:rgba(245,158,11,.16);color:#92400e}
    .bl-av.t4{background:rgba(14,165,233,.14);color:#0369a1}.bl-av.t5{background:rgba(124,58,237,.12);color:#6d28d9}
    .bl-main{min-width:0}
    .bl-l1{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
    .bl-name{font-weight:700;font-size:1rem;color:var(--ds-text)!important;text-decoration:none}
    .bl-name:hover{color:var(--vv-link)!important}
    .bl-cod{font:600 .72rem/1 ui-monospace,SFMono-Regular,Menlo,monospace;color:var(--ds-text-muted);background:var(--vv-surface-soft);border:1px solid var(--ds-border);border-radius:6px;padding:3px 6px;letter-spacing:.02em}
    .bl-tag{font-size:.7rem;font-weight:800;border-radius:6px;padding:2px 7px;letter-spacing:.02em}
    .bl-tag.novo{color:#047857;background:rgba(16,185,129,.16)}
    .bl-tag.termo{color:#92400e;background:rgba(245,158,11,.18);font-weight:700;letter-spacing:0}
    .bl-meta{font-size:.86rem;color:var(--ds-text-muted);margin-top:3px;display:flex;gap:6px;flex-wrap:wrap;align-items:center}
    .bl-proj{color:#4338ca;background:rgba(79,70,229,.1);border-radius:6px;padding:0 7px;font-size:.8rem;font-weight:600;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .bl-side{display:contents}
    .bl-when{font-size:.88rem;line-height:1.3}
    .bl-when b{display:block;color:var(--ds-text)}
    .bl-when.alerta b{color:#b45309}.bl-when.nunca b{color:var(--ds-text-muted)}
    .bl-when small{color:var(--ds-text-muted);font-size:.84rem}
    .bl-st{display:inline-flex;align-items:center;gap:6px;font-size:.8rem;font-weight:700;border-radius:999px;padding:4px 10px;white-space:nowrap;justify-self:start}
    .bl-st::before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor}
    .bl-st.ok{background:rgba(22,163,74,.12);color:#15803d}.bl-st.off{background:var(--vv-surface-soft);color:var(--ds-text-muted)}.bl-st.grad{background:rgba(37,99,235,.12);color:#1d4ed8}
    .bl-act{display:flex;gap:6px;align-items:center;justify-content:flex-end}
    .bl-att{height:38px;border-radius:10px;background:#4f46e5;color:#fff!important;font-weight:700;font-size:.86rem;padding:0 12px;display:inline-flex;align-items:center;gap:6px;text-decoration:none;white-space:nowrap}
    .bl-att:hover{background:#4338ca}
    .bl-ico{width:38px;height:38px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;color:var(--ds-text-muted)!important;border:1px solid var(--ds-border);background:var(--ds-surface);text-decoration:none;cursor:pointer;list-style:none}
    .bl-ico:hover{background:rgba(79,70,229,.08);color:var(--vv-link)!important}
    .bl-menu{position:relative}
    .bl-menu>summary::-webkit-details-marker{display:none}
    .bl-menu-box{position:absolute;right:0;top:calc(100% + 6px);z-index:40;min-width:220px;padding:6px;background:var(--ds-surface);border:1px solid var(--ds-border);border-radius:12px;box-shadow:0 12px 32px rgba(0,0,0,.18)}
    .bl-menu-box a,.bl-menu-box button{display:flex;width:100%;align-items:center;gap:10px;padding:9px 12px;border-radius:8px;color:var(--ds-text);text-decoration:none;font:inherit;font-size:.9rem;background:none;border:0;cursor:pointer;text-align:left}
    .bl-menu-box a:hover,.bl-menu-box button:hover{background:var(--vv-surface-soft)}
    .bl-menu-box i{width:16px;color:var(--ds-text-muted)}
    .bl-menu-box .danger,.bl-menu-box .danger i{color:#dc2626}
    .bl-menu-box form{margin:0}
    .bl-az{width:38px;flex-shrink:0;border-left:1px solid var(--ds-border-light, var(--ds-border));padding:10px 0;display:flex;flex-direction:column;align-items:center;gap:1px}
    .bl-az a,.bl-az span{font-size:.72rem;font-weight:700;width:26px;height:21px;border-radius:6px;display:flex;align-items:center;justify-content:center;text-decoration:none}
    .bl-az a{color:var(--vv-link)}.bl-az a:hover{background:rgba(79,70,229,.1)}
    .bl-az span{color:var(--ds-text-muted);opacity:.55}
    .bl-foot{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;padding:14px 18px;font-size:.86rem;color:var(--ds-text-muted)}
    .bl-foot nav{margin:0}
    #bulk-bar{display:none;padding:10px 18px;background:rgba(79,70,229,.08);border-bottom:1px solid rgba(79,70,229,.2)}
    #bulk-bar .bb-in{display:flex;flex-wrap:wrap;align-items:center;gap:10px;justify-content:space-between}
    #bulk-bar .bb-n{font-weight:700;color:var(--vv-link)}
    #bulk-bar .bb-btn{border:1px solid rgba(79,70,229,.3);background:var(--ds-surface);border-radius:9px;padding:6px 12px;font:inherit;font-size:.85rem;font-weight:600;color:var(--vv-link);cursor:pointer}
    #bulk-bar .bb-btn.danger{color:#dc2626;border-color:rgba(220,38,38,.35)}
    [data-theme="dark"] .bl-av.t0{color:#a5b4fc}[data-theme="dark"] .bl-av.t1{color:#f9a8d4}[data-theme="dark"] .bl-av.t2{color:#5eead4}
    [data-theme="dark"] .bl-av.t3{color:#fcd34d}[data-theme="dark"] .bl-av.t4{color:#7dd3fc}[data-theme="dark"] .bl-av.t5{color:#c4b5fd}
    [data-theme="dark"] .bl-tag.novo{color:#6ee7b7}[data-theme="dark"] .bl-tag.termo,[data-theme="dark"] .bl-chip.alerta{color:#fcd34d}
    [data-theme="dark"] .bl-proj{color:#c7d2fe}[data-theme="dark"] .bl-when.alerta b{color:#fbbf24}
    [data-theme="dark"] .bl-st.ok{color:#4ade80}[data-theme="dark"] .bl-st.grad{color:#93c5fd}
    @media (max-width: 1100px){.bl-row{grid-template-columns:28px 44px minmax(0,1fr) 150px 108px auto}.bl-att span{display:none}.bl-att{width:38px;padding:0;justify-content:center}}
    @media (max-width: 760px){
        .bl-az,.bl-sort label{display:none}
        .bl-row{grid-template-columns:22px 40px minmax(0,1fr) 38px;gap:4px 12px;padding:12px 14px;align-items:start}
        .bl-row>input{grid-column:1;grid-row:1/3;align-self:center}
        .bl-av{width:40px;height:40px;border-radius:12px;grid-column:2;grid-row:1/3;align-self:center}
        .bl-main{grid-column:3;grid-row:1}
        .bl-act{grid-column:4;grid-row:1/3;align-self:center}
        .bl-side{display:flex;grid-column:3;grid-row:2;align-items:center;gap:8px;flex-wrap:wrap}
        .bl-when{font-size:.82rem}.bl-when small{font-size:.8rem}
        .bl-st{font-size:.72rem;padding:2px 8px}.bl-st.ok{display:none}
        .bl-meta .bl-proj{display:none}
        .bl-tabs,.bl-chips{flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none}
        .bl-tabs a,.bl-chip{flex-shrink:0;white-space:nowrap}
        .bl-chips span.lbl{display:none}
        .bl-bar{padding:12px 14px}.bl-chips{padding:10px 14px}
        .bl-when b{display:inline}.bl-when small::before{content:" · "}
        .bl-act .bl-att,.bl-act a.bl-ico{display:none}
        .bl-meta .bl-doc{display:none}
        .bl-letter{padding:12px 14px 4px}
    }
</style>

<div class="vivensi-card bl-card" id="lista">
    <div class="bl-bar">
        <nav class="bl-tabs" aria-label="Situação">
            @foreach($tabs as $key => [$label, $count])
                <a href="{{ $listUrl(['status' => $key]) }}" class="{{ $curStatus === $key ? 'on' : '' }}" @if($curStatus === $key) aria-current="page" @endif>{{ $label }} <b>{{ number_format($count, 0, ',', '.') }}</b></a>
            @endforeach
        </nav>
        <form method="GET" action="{{ url('/ngo/beneficiaries') }}" class="bl-sort">
            @foreach(\Illuminate\Support\Arr::except($qs, ['ordem']) as $k => $v)
                @if(is_scalar($v) && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <label for="bl-ordem">Ordenar</label>
            <select id="bl-ordem" name="ordem" onchange="this.form.submit()">
                @foreach($listOrders as $k => $label)
                    <option value="{{ $k }}" @selected($ordem === $k)>{{ $label }}</option>
                @endforeach
            </select>
            <noscript><button type="submit">OK</button></noscript>
        </form>
    </div>

    <div class="bl-chips">
        <span class="lbl">Atalhos:</span>
        @foreach($chips as [$label, $count, $on, $href, $tone])
            <a href="{{ $href }}" class="bl-chip {{ $on ? 'on' : $tone }}" @if($on) title="Tirar este atalho" @endif>{{ $label }} · {{ number_format($count, 0, ',', '.') }} @if($on)<span class="x" aria-hidden="true">×</span>@endif</a>
        @endforeach
    </div>

    <div id="bulk-bar">
        <div class="bb-in">
            <div><span class="bb-n"><span id="bulk-count">0</span> selecionado(s)</span> <span style="color:var(--ds-text-muted);font-size:.82rem;">· a seleção reinicia ao mudar de página</span></div>
            <form method="POST" action="{{ url('/ngo/beneficiaries/bulk') }}" id="bulk-form" style="display:flex; gap:8px; flex-wrap:wrap; margin:0;">
                @csrf
                <input type="hidden" name="action" id="bulk-action">
                <input type="hidden" name="value"  id="bulk-value">
                <div id="bulk-ids-container"></div>
                <button type="button" onclick="bulkStatus('active','Ativo')" class="bb-btn">Marcar ativo</button>
                <button type="button" onclick="bulkStatus('inactive','Inativo')" class="bb-btn">Marcar inativo</button>
                <button type="button" onclick="bulkStatus('graduated','Graduado')" class="bb-btn">Marcar graduado</button>
                @can('delete-beneficiaries')
                <button type="button" onclick="bulkDelete()" class="bb-btn danger">Remover</button>
                @endcan
            </form>
        </div>
    </div>

    <div class="bl-body">
        <div class="bl-list">
            @if($beneficiaries->count() > 0)
                <div class="bl-top">
                    <input type="checkbox" id="bulk-check-all" title="Selecionar todos desta página" aria-label="Selecionar todos desta página" style="width:18px;height:18px;accent-color:#4f46e5;margin:0 6px 0 0;">
                    <span>{{ number_format($beneficiaries->total(), 0, ',', '.') }} {{ $beneficiaries->total() === 1 ? 'pessoa' : 'pessoas' }} neste filtro</span>
                </div>
            @endif

            @php $lastLetter = null; @endphp
            @foreach($beneficiaries as $b)
                @php
                    $letter = $BLV::letter($b->name);
                    $when = $BLV::lastAttendance($b->attendances_max_date);
                    $st = $statusInfo[$b->status] ?? $statusInfo['inactive'];
                    $projs = $projectsByBenef[$b->id] ?? [];
                    $bairro = trim((string) $b->address_neighborhood);
                    $show = url('/ngo/beneficiaries/' . $b->id);
                    $n = (int) $b->attendances_count;
                @endphp
                @if($groupByLetter && $letter !== $lastLetter)
                    <div class="bl-letter" id="letra-{{ $letter === '#' ? 'outros' : $letter }}">
                        <span>{{ $letter }}</span>
                        <small>{{ number_format($letters[$letter]['count'] ?? 0, 0, ',', '.') }} {{ ($letters[$letter]['count'] ?? 0) === 1 ? 'pessoa' : 'pessoas' }}</small>
                        <i></i>
                    </div>
                    @php $lastLetter = $letter; @endphp
                @endif
                <div class="bl-row">
                    <input type="checkbox" class="bulk-check" value="{{ $b->id }}" aria-label="Selecionar {{ $b->name }}">
                    <a href="{{ $show }}" class="bl-av t{{ $BLV::tone($b->name) }}" aria-hidden="true" tabindex="-1">{{ $BLV::initials($b->name) }}</a>
                    <div class="bl-main">
                        <div class="bl-l1">
                            <a href="{{ $show }}" class="bl-name">{{ $b->name }}</a>
                            @if($b->codigo)<span class="bl-cod" title="Código do beneficiário">{{ $b->codigo }}</span>@endif
                            @if($b->created_at && $b->created_at->gte($novoCut))<span class="bl-tag novo">NOVO</span>@endif
                            @if(is_null($b->consent_at))<span class="bl-tag termo" title="Termo de consentimento LGPD ainda não registrado">Termo pendente</span>@endif
                        </div>
                        <div class="bl-meta">
                            @php
                                $bits = array_values(array_filter([
                                    $b->birth_date ? \Carbon\Carbon::parse($b->birth_date)->age . ' anos' : null,
                                    $bairro !== '' ? $bairro : null,
                                ]));
                                $doc = $b->maskedDocument();
                            @endphp
                            @foreach($bits as $i => $bit)
                                @if($i)<span aria-hidden="true">·</span>@endif<span>{{ $bit }}</span>
                            @endforeach
                            @if($doc)
                                @if($bits)<span class="bl-doc" aria-hidden="true">·</span>@endif<span class="bl-doc">{{ $doc }}</span>
                            @endif
                            @if(!$bits && !$doc)<span>Cadastro sem idade e bairro</span>@endif
                            @if($projs)
                                <span class="bl-proj" title="{{ implode(', ', $projs) }}">{{ $projs[0] }}@if(count($projs) > 1) +{{ count($projs) - 1 }}@endif</span>
                            @endif
                        </div>
                    </div>
                    <div class="bl-side">
                        <div class="bl-when {{ $when['tone'] }}">
                            <b>{{ $when['text'] }}</b>
                            <small>{{ $n }} {{ $n === 1 ? 'atendimento' : 'atendimentos' }}</small>
                        </div>
                        <span class="bl-st {{ $st[1] }}">{{ $st[0] }}</span>
                    </div>
                    <div class="bl-act">
                        <a href="{{ $show }}#novo-atendimento" class="bl-att" title="Registrar atendimento"><i class="fas fa-plus" aria-hidden="true"></i><span>Atendimento</span></a>
                        <a href="{{ $show }}" class="bl-ico" title="Abrir ficha" aria-label="Abrir ficha de {{ $b->name }}"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                        <details class="bl-menu">
                            <summary class="bl-ico" title="Mais ações" aria-label="Mais ações para {{ $b->name }}"><i class="fas fa-ellipsis-h" aria-hidden="true"></i></summary>
                            <div class="bl-menu-box">
                                <a href="{{ $show }}"><i class="fas fa-id-card"></i> Abrir ficha</a>
                                <a href="{{ $show }}#novo-atendimento"><i class="fas fa-plus"></i> Registrar atendimento</a>
                                @can('delete-beneficiaries')
                                <form method="POST" action="{{ $show }}" onsubmit="return confirm('Remover este beneficiário e todo o histórico?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="danger"><i class="fas fa-trash"></i> Excluir</button>
                                </form>
                                @endcan
                            </div>
                        </details>
                    </div>
                </div>
            @endforeach

            @if($beneficiaries->count() === 0)
                <x-empty-state
                    icon="fa-people-roof"
                    title="Nenhum beneficiário encontrado"
                    description="Ajuste os filtros ou cadastre novos beneficiários para começar a registrar atendimentos."
                    action_label="Cadastrar Beneficiário"
                    action_url="{{ url('/ngo/beneficiaries/create') }}"
                />
            @endif
        </div>

        @if($groupByLetter && $beneficiaries->total() > 0)
            <nav class="bl-az" aria-label="Ir para a letra">
                @foreach(range('A', 'Z') as $l)
                    @if(($letters[$l]['count'] ?? 0) > 0)
                        <a href="{{ preg_replace('/#lista$/', '', $listUrl(['page' => $letters[$l]['page'] > 1 ? $letters[$l]['page'] : null])) }}#letra-{{ $l }}" title="{{ $letters[$l]['count'] }} com {{ $l }}">{{ $l }}</a>
                    @else
                        <span aria-hidden="true">{{ $l }}</span>
                    @endif
                @endforeach
            </nav>
        @endif
    </div>

    @if($beneficiaries->total() > 0)
        <div class="bl-foot">
            <span>Mostrando {{ $from }}–{{ $to }} de {{ number_format($beneficiaries->total(), 0, ',', '.') }}</span>
            {{ $beneficiaries->fragment('lista')->links() }}
        </div>
    @endif
</div>

<script>
    // Fecha o menu "⋯" de uma linha ao clicar fora, abrir outro ou apertar Esc
    document.addEventListener('click', function (e) {
        document.querySelectorAll('details.bl-menu[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') document.querySelectorAll('details.bl-menu[open]').forEach(function (d) { d.removeAttribute('open'); });
    });
</script>

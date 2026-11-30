{{--
    Perfil dos beneficiários (gráficos agregados). Recebe:
      $profile  — BeneficiaryProfileService::build()
      $f        — filtros atuais da lista (project_id e status definem o escopo)
      $fo       — opções dos filtros (projetos)
    Cada fatia/barra é um link para a lista já filtrada.
--}}
@php
    $T = (int) ($profile['total'] ?? 0);
    $scope = array_filter(['project_id' => $f['project_id'] ?? '', 'status' => $f['status'] ?? ''], fn ($v) => $v !== '' && $v !== null);
    $link = fn (string $param, ?string $value) => $value === null ? null
        : url('/ngo/beneficiaries') . '?' . http_build_query($scope + [$param => $value]) . '#lista';
    // porcentagem para exibir: "<1" quando há alguém, mas arredondaria para 0
    $pct = fn ($v) => !$T ? 0 : (($v > 0 && round($v / $T * 100) < 1) ? '<1' : (int) round($v / $T * 100));

    $projName = null;
    if (!empty($scope['project_id'])) {
        $projName = optional(collect($fo['projects'] ?? [])->firstWhere('id', (int) $scope['project_id']))->name;
    }
    $statusName = ['active' => 'ativos', 'inactive' => 'inativos', 'graduated' => 'graduados'][$scope['status'] ?? ''] ?? null;
    $scopeText = trim(($projName ? 'Projeto ' . $projName : 'Todos os projetos') . ' · ' . ($statusName ? 'só ' . $statusName : 'todas as situações'));

    // Rosca do sexo
    $sexColors = ['#db2777', '#0ea5e9', '#7c3aed', '#94a3b8'];
    $arcs = [];
    $a0 = -M_PI / 2; $R = 62; $r = 40; $cx = 80; $cy = 80;
    foreach ($profile['sexo'] ?? [] as $i => $row) {
        if ($row['value'] <= 0) continue;
        $a1 = $a0 + $row['value'] / max(1, $T) * 2 * M_PI;
        if ($row['value'] >= $T) { $a1 = $a0 + 2 * M_PI - 0.0001; }
        $big = ($a1 - $a0) > M_PI ? 1 : 0;
        $p = fn ($rad, $ang) => sprintf('%.2f %.2f', $cx + $rad * cos($ang), $cy + $rad * sin($ang));
        $arcs[] = ['d' => "M{$p($R, $a0)} A$R $R 0 $big 1 {$p($R, $a1)} L{$p($r, $a1)} A$r $r 0 $big 0 {$p($r, $a0)} Z", 'color' => $sexColors[$i], 'row' => $row];
        $a0 = $a1;
    }

    $raceColors = ['parda' => '#f59e0b', 'preta' => '#92400e', 'branca' => '#fcd34d', 'indigena' => '#0d9488', 'amarela' => '#eab308'];
    $max = fn (array $rows) => max(1, ...array_map(fn ($r) => $r['value'], $rows ?: [['value' => 1]]));

    // Linha dos novos cadastros
    $meses = $profile['meses'] ?? [];
    $mMax = max(1, ...array_column($meses ?: [['value' => 1]], 'value')) * 1.15;
    $W = 420; $H = 120; $st = count($meses) > 1 ? $W / (count($meses) - 1) : $W;
    $pts = [];
    foreach ($meses as $i => $m) { $pts[] = [$i * $st, $H - $m['value'] / $mMax * $H]; }
    $line = collect($pts)->map(fn ($p, $i) => ($i ? 'L' : 'M') . round($p[0], 1) . ' ' . round($p[1], 1))->implode(' ');
    $novosMes = end($meses)['value'] ?? 0;
    $novosAno = array_sum(array_column($meses, 'value'));

    $eduRows = array_values(array_filter($profile['escolaridade'] ?? [], fn ($r) => $r['value'] > 0));
    $bairros = $profile['bairros'] ?? [];
@endphp

<style>
    .pb-wrap{margin-bottom:18px}
    .pb-wrap>summary{list-style:none;cursor:pointer;display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
    .pb-wrap>summary::-webkit-details-marker{display:none}
    .pb-wrap h4{margin:0;font-size:1.05rem;font-weight:800;color:var(--ds-text)}
    .pb-sub{color:var(--ds-text-muted);font-size:.82rem;margin-top:2px}
    .pb-toggle{font-size:.78rem;font-weight:700;color:var(--ds-text-muted);border:1px solid var(--ds-border);border-radius:999px;padding:4px 12px;white-space:nowrap}
    .pb-wrap:not([open]) .pb-toggle .pb-hide,.pb-wrap[open] .pb-toggle .pb-show{display:none}
    .pb-hi{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:14px 0}
    .pb-hic{border-radius:14px;padding:12px 14px;display:flex;align-items:center;gap:12px}
    .pb-hic b{font-size:1.5rem;font-weight:800;line-height:1}
    .pb-hic span{font-size:.8rem;color:var(--ds-text);line-height:1.25}
    .pb-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    .pb-card{background:var(--ds-surface);border:1px solid var(--ds-border-light, var(--ds-border));border-radius:16px;padding:16px 18px;min-width:0}
    .pb-card h5{margin:0 0 10px;font-size:.76rem;text-transform:uppercase;letter-spacing:.05em;color:var(--ds-text-muted);font-weight:800}
    .pb-row{display:flex;align-items:center;gap:18px}
    .pb-legs{flex:1;min-width:0}
    .pb-item{display:flex;align-items:center;gap:8px;font-size:.85rem;color:var(--ds-text);padding:4px 6px;margin:0 -6px;border-radius:8px;text-decoration:none}
    a.pb-item:hover{background:var(--vv-surface-soft)}
    .pb-dot{width:10px;height:10px;border-radius:3px;flex-shrink:0}
    .pb-lab{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .pb-item strong{min-width:28px;text-align:right}
    .pb-pct{color:var(--ds-text-faint, var(--ds-text-muted));font-size:.78rem;width:36px;text-align:right}
    .pb-hl{width:150px;flex:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .pb-track{flex:1;height:12px;background:var(--vv-surface-soft);border-radius:6px;overflow:hidden;min-width:40px}
    .pb-track i{display:block;height:100%;border-radius:6px}
    .pb-vb{display:flex;align-items:flex-end;justify-content:space-between;gap:10px;height:170px;padding:0 4px}
    .pb-vcol{flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;text-decoration:none;border-radius:8px;padding-top:4px}
    a.pb-vcol:hover .pb-vbar{filter:brightness(1.15)}
    .pb-vbar{width:100%;max-width:46px;min-height:3px;border-radius:8px 8px 3px 3px;background:linear-gradient(180deg,#6366f1,#4f46e5)}
    .pb-vv{font-size:.8rem;font-weight:800;color:var(--ds-text)}
    .pb-vl{font-size:.76rem;color:var(--ds-text-muted)}
    .pb-note{font-size:.74rem;color:var(--ds-text-faint, var(--ds-text-muted));margin-top:8px}
    .pb-svgtxt{fill:var(--ds-text)}
    .pb-svgmut{fill:var(--ds-text-muted)}
    @media (max-width: 900px){.pb-grid,.pb-hi{grid-template-columns:1fr}.pb-hl{width:110px}}
    @media (max-width: 600px){.pb-row{flex-direction:column;align-items:stretch;gap:8px}.pb-row svg{align-self:center}}
</style>

<details class="vivensi-card pb-wrap" id="perfil-beneficiarios" open>
    <summary>
        <div>
            <h4><i class="fas fa-chart-pie me-1" style="color:#4f46e5;"></i> Perfil dos beneficiários</h4>
            <div class="pb-sub">{{ number_format($T, 0, ',', '.') }} {{ $T === 1 ? 'cadastro' : 'cadastros' }} · {{ $scopeText }} · clique num item para ver a lista</div>
        </div>
        <span class="pb-toggle"><span class="pb-hide">Ocultar gráficos</span><span class="pb-show">Mostrar gráficos</span></span>
    </summary>

    <div class="pb-hi">
        <div class="pb-hic" style="background:rgba(219,39,119,.09)"><b style="color:#db2777">{{ $profile['destaques']['mulheres'] }}%</b><span>são mulheres<br>e meninas</span></div>
        <div class="pb-hic" style="background:rgba(245,158,11,.11)"><b style="color:#d97706">{{ $profile['destaques']['negras'] }}%</b><span>são pessoas negras<br>(pretas e pardas)</span></div>
        <div class="pb-hic" style="background:rgba(79,70,229,.09)"><b style="color:#6366f1">{{ $profile['destaques']['ate17'] }}%</b><span>são crianças e<br>adolescentes (até 17 anos)</span></div>
    </div>

    <div class="pb-grid">
        {{-- Sexo --}}
        <div class="pb-card">
            <h5>Sexo</h5>
            <div class="pb-row">
                <svg viewBox="0 0 160 160" width="140" height="140" role="img" aria-label="Distribuição por sexo" style="flex-shrink:0">
                    <circle cx="80" cy="80" r="51" fill="none" stroke="var(--vv-surface-soft)" stroke-width="22"/>
                    @foreach($arcs as $arc)
                        @php($href = $link('gender', $arc['row']['key']))
                        @if($href)<a href="{{ $href }}">@endif
                        <path d="{{ $arc['d'] }}" fill="{{ $arc['color'] }}"><title>{{ $arc['row']['label'] }}: {{ $arc['row']['value'] }}</title></path>
                        @if($href)</a>@endif
                    @endforeach
                    <text x="80" y="80" text-anchor="middle" font-size="22" font-weight="800" class="pb-svgtxt">{{ number_format($T, 0, ',', '.') }}</text>
                    <text x="80" y="97" text-anchor="middle" font-size="10" class="pb-svgmut">cadastrados</text>
                </svg>
                <div class="pb-legs">
                    @foreach($profile['sexo'] as $i => $row)
                        @php($href = $link('gender', $row['value'] ? $row['key'] : null))
                        <{{ $href ? 'a' : 'div' }} class="pb-item" @if($href) href="{{ $href }}" @endif>
                            <span class="pb-dot" style="background:{{ $sexColors[$i] }}"></span>
                            <span class="pb-lab">{{ $row['label'] }}</span>
                            <strong>{{ $row['value'] }}</strong><span class="pb-pct">{{ $pct($row['value']) }}%</span>
                        </{{ $href ? 'a' : 'div' }}>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Cor ou raça --}}
        <div class="pb-card">
            <h5>Cor ou raça (categorias do IBGE)</h5>
            @php($m = $max($profile['cor']))
            @foreach($profile['cor'] as $row)
                @php($href = $link('race_color', $row['value'] ? $row['key'] : null))
                <{{ $href ? 'a' : 'div' }} class="pb-item" @if($href) href="{{ $href }}" @endif>
                    <span class="pb-hl">{{ $row['label'] }}</span>
                    <span class="pb-track"><i style="width:{{ $row['value'] / $m * 100 }}%;background:{{ $raceColors[$row['key']] ?? '#94a3b8' }}"></i></span>
                    <strong>{{ $row['value'] }}</strong><span class="pb-pct">{{ $pct($row['value']) }}%</span>
                </{{ $href ? 'a' : 'div' }}>
            @endforeach
        </div>

        {{-- Faixa etária --}}
        <div class="pb-card">
            <h5>Faixa etária</h5>
            @php($m = $max($profile['idade']))
            <div class="pb-vb">
                @foreach($profile['idade'] as $row)
                    @php($href = $link('age_bracket', $row['value'] ? $row['key'] : null))
                    <{{ $href ? 'a' : 'div' }} class="pb-vcol" @if($href) href="{{ $href }}" @endif title="{{ $row['label'] }} anos: {{ $row['value'] }}">
                        <span class="pb-vv">{{ $row['value'] }}</span>
                        <span class="pb-vbar" style="height:{{ round($row['value'] / $m * 120) }}px"></span>
                        <span class="pb-vl">{{ $row['label'] }}</span>
                    </{{ $href ? 'a' : 'div' }}>
                @endforeach
            </div>
            @if(($profile['destaques']['idade_sem_data'] ?? 0) > 0)
                <div class="pb-note">{{ $profile['destaques']['idade_sem_data'] }} sem data de nascimento no cadastro.</div>
            @endif
        </div>

        {{-- Novos cadastros --}}
        <div class="pb-card">
            <h5>Novos cadastros por mês</h5>
            <svg viewBox="-12 -16 {{ $W + 24 }} {{ $H + 42 }}" width="100%" height="170" role="img" aria-label="Novos cadastros nos últimos 12 meses">
                <defs><linearGradient id="pbArea" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#6366f1" stop-opacity=".28"/><stop offset="1" stop-color="#6366f1" stop-opacity="0"/></linearGradient></defs>
                @for($g = 0; $g <= 3; $g++)
                    <line x1="0" x2="{{ $W }}" y1="{{ $H * $g / 3 }}" y2="{{ $H * $g / 3 }}" stroke="var(--vv-surface-soft)"/>
                @endfor
                @if($line)
                    <path d="{{ $line }} L{{ $W }} {{ $H }} L0 {{ $H }} Z" fill="url(#pbArea)"/>
                    <path d="{{ $line }}" fill="none" stroke="#6366f1" stroke-width="3" stroke-linejoin="round"/>
                @endif
                @foreach($pts as $i => $pt)
                    <circle cx="{{ round($pt[0], 1) }}" cy="{{ round($pt[1], 1) }}" r="{{ $loop->last ? 5 : 3 }}" fill="{{ $loop->last ? '#6366f1' : 'var(--ds-surface)' }}" stroke="#6366f1" stroke-width="2"><title>{{ $meses[$i]['label'] }}: {{ $meses[$i]['value'] }}</title></circle>
                @endforeach
                @foreach($meses as $i => $mm)
                    <text x="{{ round($i * $st, 1) }}" y="{{ $H + 22 }}" text-anchor="middle" font-size="11" class="pb-svgmut">{{ $mm['label'] }}</text>
                @endforeach
            </svg>
            <div class="pb-note">{{ $novosMes }} {{ $novosMes === 1 ? 'novo' : 'novos' }} neste mês · {{ $novosAno }} nos últimos 12 meses</div>
        </div>

        {{-- Escolaridade --}}
        @if($eduRows)
            <div class="pb-card">
                <h5>Escolaridade</h5>
                @php($m = $max($eduRows))
                @foreach($eduRows as $row)
                    @php($href = $link('education', $row['key']))
                    <{{ $href ? 'a' : 'div' }} class="pb-item" @if($href) href="{{ $href }}" @endif>
                        <span class="pb-hl">{{ $row['label'] }}</span>
                        <span class="pb-track"><i style="width:{{ $row['value'] / $m * 100 }}%;background:#0ea5e9"></i></span>
                        <strong>{{ $row['value'] }}</strong><span class="pb-pct">{{ $pct($row['value']) }}%</span>
                    </{{ $href ? 'a' : 'div' }}>
                @endforeach
            </div>
        @endif

        {{-- Bairros --}}
        @if($bairros)
            <div class="pb-card">
                <h5>Bairros com mais cadastros</h5>
                @php($m = $max($bairros))
                @foreach($bairros as $row)
                    <a class="pb-item" href="{{ $link('neighborhood', $row['key']) }}">
                        <span class="pb-hl" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                        <span class="pb-track"><i style="width:{{ $row['value'] / $m * 100 }}%;background:#16a34a"></i></span>
                        <strong>{{ $row['value'] }}</strong><span class="pb-pct">{{ $pct($row['value']) }}%</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="pb-note">Os gráficos mostram só totais, sem dados pessoais. As porcentagens são sobre todos os cadastros do recorte, incluindo os campos não informados.</div>
</details>

<script>
    // Lembra se a pessoa escondeu os gráficos (só neste navegador)
    (function () {
        var el = document.getElementById('perfil-beneficiarios');
        if (!el) return;
        try { if (localStorage.getItem('vivensi-perfil-benef') === 'fechado') el.removeAttribute('open'); } catch (e) {}
        el.addEventListener('toggle', function () {
            try { localStorage.setItem('vivensi-perfil-benef', el.open ? 'aberto' : 'fechado'); } catch (e) {}
        });
    })();
</script>

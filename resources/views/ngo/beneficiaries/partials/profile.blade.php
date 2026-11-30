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
    $pct = fn ($v) => \App\Support\ProfileCharts::pct((int) $v, $T);

    $projName = null;
    if (!empty($scope['project_id'])) {
        $projName = optional(collect($fo['projects'] ?? [])->firstWhere('id', (int) $scope['project_id']))->name;
    }
    $statusName = ['active' => 'ativos', 'inactive' => 'inativos', 'graduated' => 'graduados'][$scope['status'] ?? ''] ?? null;
    $scopeText = trim(($projName ? 'Projeto ' . $projName : 'Todos os projetos') . ' · ' . ($statusName ? 'só ' . $statusName : 'todas as situações'));

    // Rosca do sexo
    $sexColors = ['#db2777', '#0ea5e9', '#7c3aed', '#94a3b8'];
    $arcs = \App\Support\ProfileCharts::donut(
        collect($profile['sexo'] ?? [])->values()->map(fn ($row, $i) => ['value' => $row['value'], 'color' => $sexColors[$i], 'row' => $row])->all(),
        $T,
    );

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

@include('ngo.beneficiaries.partials.charts_styles')

<details class="vivensi-card pb-wrap" id="perfil-beneficiarios" open>
    <summary>
        <div>
            <h4><i class="fas fa-chart-pie me-1" style="color:#4f46e5;"></i> Perfil dos beneficiários</h4>
            <div class="pb-sub">{{ number_format($T, 0, ',', '.') }} {{ $T === 1 ? 'cadastro' : 'cadastros' }} · {{ $scopeText }} · clique num item para ver a lista</div>
        </div>
        <span class="pb-actions">
            <button type="button" class="pb-pdf" data-url="{{ url('/ngo/beneficiaries/perfil/pdf') . ($scope ? '?' . http_build_query($scope) : '') }}" onclick="vvPerfilPdf(event, this)" title="Baixar estes gráficos em PDF, para reuniões, editais e prestação de contas"><i class="fas fa-file-pdf"></i> Baixar PDF</button>
            <span class="pb-toggle"><span class="pb-hide">Ocultar gráficos</span><span class="pb-show">Mostrar gráficos</span></span>
        </span>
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

    // PDF do perfil: gerado em fila, como os outros PDFs; acompanha até ficar pronto
    function vvPerfilPdf(ev, btn) {
        ev.preventDefault(); ev.stopPropagation();
        if (btn.disabled) return;
        var orig = btn.innerHTML;
        var reset = function () { btn.innerHTML = orig; btn.disabled = false; };
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Gerando...';
        var poll = function (url, n) {
            if (n > 36) { reset(); alert('A geração do PDF demorou demais. Tente novamente.'); return; }
            fetch(url, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
                if (d.status === 'done' && d.download_url) { window.location.href = d.download_url; reset(); }
                else if (d.status === 'failed') { reset(); alert('Não foi possível gerar o PDF. Tente novamente.'); }
                else setTimeout(function () { poll(url, n + 1); }, n < 3 ? 1500 : 4000);
            }).catch(function () { setTimeout(function () { poll(url, n + 1); }, 6000); });
        };
        fetch(btn.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (d.status_url) poll(d.status_url, 0); else { reset(); alert('Erro ao iniciar a geração do PDF.'); } })
            .catch(function () { reset(); alert('Falha na comunicação com o servidor.'); });
    }
</script>

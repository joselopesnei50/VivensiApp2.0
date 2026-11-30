{{--
    Perfil do público atendido (Relatório Anual), no visual dos gráficos da tela de
    Beneficiários. $profile vem do AudienceProfileService (label, count, pct).
--}}
@include('ngo.beneficiaries.partials.charts_styles')
@php
    $T  = (int) $profile['total'];
    $hl = \App\Services\AudienceProfileService::highlights($profile);
    $ni = [\App\Services\AudienceProfileService::NOT_INFORMED, \App\Services\AudienceProfileService::GENDERS['prefiro_nao_informar']];
    $pct = fn ($v) => \App\Support\ProfileCharts::pct((int) $v, $T);

    $genderColor = [
        \App\Services\AudienceProfileService::GENDERS['feminino'] => '#db2777', \App\Services\AudienceProfileService::GENDERS['masculino'] => '#0ea5e9',
        \App\Services\AudienceProfileService::GENDERS['nao_binario'] => '#7c3aed', \App\Services\AudienceProfileService::GENDERS['outro'] => '#a78bfa',
        \App\Services\AudienceProfileService::GENDERS['prefiro_nao_informar'] => '#cbd5e1', \App\Services\AudienceProfileService::NOT_INFORMED => '#94a3b8',
    ];
    $gender = collect($profile['gender'])->map(fn ($r) => $r + ['color' => $genderColor[$r['label']] ?? '#94a3b8'])->all();
    $arcs = \App\Support\ProfileCharts::donut(array_map(fn ($r) => ['value' => $r['count'], 'color' => $r['color'], 'label' => $r['label']], $gender), $T);

    $raceColor = [
        \App\Services\AudienceProfileService::RACES['parda'] => '#f59e0b', \App\Services\AudienceProfileService::RACES['preta'] => '#92400e', \App\Services\AudienceProfileService::RACES['branca'] => '#fcd34d',
        \App\Services\AudienceProfileService::RACES['indigena'] => '#0d9488', \App\Services\AudienceProfileService::RACES['amarela'] => '#eab308',
    ];
    // maiores primeiro; "não informado" e "prefere não informar" no fim
    $race = collect($profile['race'])->sortBy(fn ($r) => [in_array($r['label'], $ni, true) ? 1 : 0, -$r['count']])->values()->all();
    $raceMax = max(1, ...array_column($race, 'count'));

    $ages = collect($profile['age'])->reject(fn ($r) => $r['label'] === \App\Services\AudienceProfileService::NOT_INFORMED)->values()->all();
    $ageMax = max(1, ...array_column($ages ?: [['count' => 1]], 'count'));
    $ageNi = (int) (collect($profile['age'])->firstWhere('label', \App\Services\AudienceProfileService::NOT_INFORMED)['count'] ?? 0);
@endphp

<div class="pb-hi">
    <div class="pb-hic" style="background:rgba(219,39,119,.09)"><b style="color:#db2777">{{ $hl['mulheres'] }}%</b><span>são mulheres<br>e meninas</span></div>
    <div class="pb-hic" style="background:rgba(245,158,11,.11)"><b style="color:#d97706">{{ $hl['negras'] }}%</b><span>são pessoas negras<br>(pretas e pardas)</span></div>
    <div class="pb-hic" style="background:rgba(79,70,229,.09)"><b style="color:#6366f1">{{ $hl['ate17'] }}%</b><span>são crianças e<br>adolescentes (até 17 anos)</span></div>
</div>

<div class="pb-grid">
    <div class="pb-card">
        <h5>Gênero</h5>
        <div class="pb-row">
            <svg viewBox="0 0 160 160" width="140" height="140" role="img" aria-label="Distribuição por gênero" style="flex-shrink:0">
                <circle cx="80" cy="80" r="51" fill="none" stroke="var(--vv-surface-soft)" stroke-width="22"/>
                @foreach($arcs as $arc)
                    <path d="{{ $arc['d'] }}" fill="{{ $arc['color'] }}"><title>{{ $arc['label'] }}: {{ $arc['value'] }}</title></path>
                @endforeach
                <text x="80" y="80" text-anchor="middle" font-size="22" font-weight="800" class="pb-svgtxt">{{ number_format($T, 0, ',', '.') }}</text>
                <text x="80" y="97" text-anchor="middle" font-size="10" class="pb-svgmut">pessoas</text>
            </svg>
            <div class="pb-legs">
                @foreach($gender as $row)
                    <div class="pb-item">
                        <span class="pb-dot" style="background:{{ $row['color'] }}"></span>
                        <span class="pb-lab">{{ $row['label'] }}</span>
                        <strong>{{ number_format($row['count'], 0, ',', '.') }}</strong><span class="pb-pct">{{ $pct($row['count']) }}%</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="pb-card">
        <h5>Cor ou raça (categorias do IBGE)</h5>
        @foreach($race as $row)
            <div class="pb-item">
                <span class="pb-hl">{{ $row['label'] }}</span>
                <span class="pb-track"><i style="width:{{ $row['count'] / $raceMax * 100 }}%;background:{{ $raceColor[$row['label']] ?? '#94a3b8' }}"></i></span>
                <strong>{{ number_format($row['count'], 0, ',', '.') }}</strong><span class="pb-pct">{{ $pct($row['count']) }}%</span>
            </div>
        @endforeach
    </div>

    <div class="pb-card" style="grid-column: 1 / -1;">
        <h5>Faixa etária (idade em {{ $profile['referenceDate'] }})</h5>
        <div class="pb-vb">
            @foreach($ages as $i => $row)
                <div class="pb-vcol" title="{{ $row['label'] }}: {{ $row['count'] }}">
                    <span class="pb-vv">{{ number_format($row['count'], 0, ',', '.') }} <span class="pb-vp" style="font-weight:600;color:var(--ds-text-muted);">{{ $pct($row['count']) }}%</span></span>
                    <span class="pb-vbar" style="height:{{ round($row['count'] / $ageMax * 120) }}px"></span>
                    <span class="pb-vl">{{ \App\Services\AudienceProfileService::AGE_SHORT[$i] ?? $row['label'] }}</span>
                </div>
            @endforeach
        </div>
        @if($ageNi > 0)
            <div class="pb-note">{{ $ageNi }} sem data de nascimento no cadastro.</div>
        @endif
    </div>
</div>

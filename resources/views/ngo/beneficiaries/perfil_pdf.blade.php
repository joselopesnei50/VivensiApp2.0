<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <title>Perfil dos beneficiários</title>
    {{--
        PDF do perfil dos beneficiários (dompdf). $profile vem do
        BeneficiaryProfileService::build(). Barras em tabelas e divs: o dompdf
        desenha HTML com fidelidade e não lida bem com SVG.
        (Nome "perfil_pdf": o .gitignore ignora profile_*.php.)
    --}}
    <style>
        @page { margin: 22px; }
        body { font-family: DejaVu Sans, Arial, sans-serif; color: #0f172a; font-size: 11px; }
        h1 { margin: 0; font-size: 16px; }
        h2 { margin: 0 0 6px; font-size: 13px; }
        .muted { color: #64748b; }
        .small { font-size: 10px; }
        .box { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 0; vertical-align: top; }
        .right { text-align: right; }
        .center { text-align: center; }
        .hi td { width: 33%; padding: 8px 10px; }
        .hi .n { font-size: 20px; font-weight: bold; }
        .bars td { padding: 3px 4px; font-size: 10.5px; vertical-align: middle; }
        .track { height: 9px; background: #eef2f7; border-radius: 5px; }
        .track div { height: 9px; border-radius: 5px; }
        .title { font-size: 10px; text-transform: uppercase; color: #64748b; font-weight: bold; margin: 2px 0 4px; }
        .half { width: 50%; padding-right: 8px; }
        .half + .half { padding-right: 0; padding-left: 8px; }
    </style>
</head>
<body>
@php
    $T = (int) ($profile['total'] ?? 0);
    $pct = fn ($v) => \App\Support\ProfileCharts::pct((int) $v, $T);
    $mx = fn (array $rows) => max(1, ...array_map(fn ($r) => $r['value'], $rows ?: [['value' => 1]]));
    $statusName = ['active' => 'só ativos', 'inactive' => 'só inativos', 'graduated' => 'só graduados'][$status ?? ''] ?? 'todas as situações';
    $scopeText = ($projectName ? 'Projeto ' . $projectName : 'Todos os projetos') . ' · ' . $statusName;

    $sexColors = ['#db2777', '#0ea5e9', '#7c3aed', '#94a3b8'];
    $raceColors = ['parda' => '#f59e0b', 'preta' => '#92400e', 'branca' => '#fcd34d', 'indigena' => '#0d9488', 'amarela' => '#eab308'];
    $sexo = collect($profile['sexo'] ?? [])->values()->map(fn ($r, $i) => $r + ['color' => $sexColors[$i] ?? '#94a3b8'])->all();
    $cor = collect($profile['cor'] ?? [])
        ->sortBy(fn ($r) => [$r['key'] === null ? 1 : 0, -$r['value']])->values()
        ->map(fn ($r) => $r + ['color' => $raceColors[$r['key']] ?? '#94a3b8'])->all();
    $edu = collect($profile['escolaridade'] ?? [])->filter(fn ($r) => $r['value'] > 0)
        ->sortBy(fn ($r) => [$r['key'] === null ? 1 : 0, -$r['value']])->values()
        ->map(fn ($r) => $r + ['color' => $r['key'] === null ? '#94a3b8' : '#0d9488'])->all();
    $bairros = collect($profile['bairros'] ?? [])->map(fn ($r) => $r + ['color' => '#4f46e5'])->all();
    $idade = $profile['idade'] ?? [];
    $meses = $profile['meses'] ?? [];
@endphp

    <div class="box">
        <h1>Perfil dos beneficiários</h1>
        <div class="muted small">{{ $orgName }} · {{ $scopeText }}</div>
        <div class="muted small">Gerado em {{ $generatedAt }} · Emitido por {{ $emitter }}</div>
    </div>

    @if($T === 0)
        <div class="box"><span class="muted">Nenhum beneficiário cadastrado neste filtro.</span></div>
    @else
    <div class="box">
        <h2>{{ number_format($T, 0, ',', '.') }} {{ $T === 1 ? 'pessoa cadastrada' : 'pessoas cadastradas' }}</h2>
        <table class="hi">
            <tr>
                <td style="background:#fdf2f8;"><span class="n" style="color:#db2777;">{{ $profile['destaques']['mulheres'] }}%</span> <span class="small">mulheres e meninas</span></td>
                <td style="background:#fffbeb;"><span class="n" style="color:#b45309;">{{ $profile['destaques']['negras'] }}%</span> <span class="small">pessoas negras (pretas e pardas)</span></td>
                <td style="background:#eef2ff;"><span class="n" style="color:#4f46e5;">{{ $profile['destaques']['ate17'] }}%</span> <span class="small">crianças e adolescentes (até 17)</span></td>
            </tr>
        </table>
    </div>

    @php
        $bars = function (string $title, array $rows) use ($mx, $pct) {
            $m = $mx($rows);
            return compact('title', 'rows', 'm');
        };
        $pairs = [
            [$bars('Sexo', $sexo), $bars('Cor ou raça (IBGE)', $cor)],
            [$bars('Escolaridade', $edu), $bars('Bairros com mais cadastros', $bairros)],
        ];
    @endphp
    @foreach($pairs as $pair)
    <div class="box">
        <table>
            <tr>
                @foreach($pair as $blk)
                    <td class="half">
                        <div class="title">{{ $blk['title'] }}</div>
                        @if(empty($blk['rows']))
                            <div class="muted small">Sem informação nos cadastros.</div>
                        @else
                        <table class="bars">
                            @foreach($blk['rows'] as $row)
                                <tr>
                                    <td style="width:40%;">{{ $row['label'] }}</td>
                                    <td><div class="track"><div style="width:{{ round($row['value'] / $blk['m'] * 100, 1) }}%; background:{{ $row['color'] }};"></div></div></td>
                                    <td class="right" style="width:30px;"><strong>{{ number_format($row['value'], 0, ',', '.') }}</strong></td>
                                    <td class="right muted" style="width:32px;">{{ $pct($row['value']) }}%</td>
                                </tr>
                            @endforeach
                        </table>
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
    </div>
    @endforeach

    <div class="box">
        <table>
            <tr>
                <td class="half">
                    <div class="title">Faixa etária</div>
                    @php($m = $mx($idade))
                    <table>
                        <tr>
                            @foreach($idade as $row)
                                <td class="center" style="vertical-align:bottom; height:92px; padding:0 3px;">
                                    <div class="small"><strong>{{ number_format($row['value'], 0, ',', '.') }}</strong></div>
                                    <div class="small muted">{{ $pct($row['value']) }}%</div>
                                    <div style="height:{{ max(2, round($row['value'] / $m * 56)) }}px; background:#4f46e5; border-radius:4px 4px 0 0; margin:3px 4px 0;"></div>
                                </td>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach($idade as $row)
                                <td class="center small muted" style="border-top:1px solid #cbd5e1; padding-top:3px;">{{ $row['label'] }}</td>
                            @endforeach
                        </tr>
                    </table>
                    @if(($profile['destaques']['idade_sem_data'] ?? 0) > 0)
                        <div class="muted small" style="margin-top:4px;">{{ $profile['destaques']['idade_sem_data'] }} sem data de nascimento no cadastro.</div>
                    @endif
                </td>
                <td class="half">
                    <div class="title">Novos cadastros nos últimos 12 meses</div>
                    @php($m = $mx($meses))
                    <table>
                        <tr>
                            @foreach($meses as $row)
                                <td class="center" style="vertical-align:bottom; height:92px; padding:0 1px;">
                                    <div class="small"><strong>{{ $row['value'] }}</strong></div>
                                    <div style="height:{{ max(2, round($row['value'] / $m * 66)) }}px; background:#0ea5e9; border-radius:3px 3px 0 0; margin:3px 2px 0;"></div>
                                </td>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach($meses as $row)
                                <td class="center small muted" style="border-top:1px solid #cbd5e1; padding-top:3px; font-size:8.5px;">{{ $row['label'] }}</td>
                            @endforeach
                        </tr>
                    </table>
                    <div class="muted small" style="margin-top:4px;">{{ array_sum(array_column($meses, 'value')) }} novos cadastros no período.</div>
                </td>
            </tr>
        </table>
    </div>
    @endif

    <div class="muted small" style="margin-top:6px;">
        Somente contagens agregadas: este documento não traz nome nem dado pessoal de nenhum beneficiário.
        Faixas etárias calculadas pela data de nascimento em {{ now()->format('d/m/Y') }}.
    </div>
</body>
</html>

{{--
    Perfil do público no PDF do relatório anual (dompdf). $profile vem do
    AudienceProfileService. Barras feitas com tabelas e divs: o dompdf desenha
    HTML com fidelidade e não lida bem com SVG.
--}}
@php
    $APS = \App\Services\AudienceProfileService::class;
    $T   = (int) $profile['total'];
    $hl  = $APS::highlights($profile);
    $ni  = [$APS::NOT_INFORMED, $APS::GENDERS['prefiro_nao_informar']];
    $fmtPct = fn ($row) => $row['pct'] === null ? '—' : number_format($row['pct'], 1, ',', '.') . '%';

    $genderColor = [
        $APS::GENDERS['feminino'] => '#db2777', $APS::GENDERS['masculino'] => '#0ea5e9',
        $APS::GENDERS['nao_binario'] => '#7c3aed', $APS::GENDERS['outro'] => '#a78bfa',
    ];
    $raceColor = [
        $APS::RACES['parda'] => '#f59e0b', $APS::RACES['preta'] => '#92400e', $APS::RACES['branca'] => '#fcd34d',
        $APS::RACES['indigena'] => '#0d9488', $APS::RACES['amarela'] => '#eab308',
    ];
    $race = collect($profile['race'])->sortBy(fn ($r) => [in_array($r['label'], $ni, true) ? 1 : 0, -$r['count']])->values()->all();
    $ages = collect($profile['age'])->reject(fn ($r) => $r['label'] === $APS::NOT_INFORMED)->values()->all();
    $ageNi = (int) (collect($profile['age'])->firstWhere('label', $APS::NOT_INFORMED)['count'] ?? 0);
    $mx = fn (array $rows) => max(1, ...array_map(fn ($r) => $r['count'], $rows ?: [['count' => 1]]));
@endphp
<style>
    .pp-hi td { width:33%; padding:8px 10px; border-bottom:none; }
    .pp-hi .n { font-size:20px; font-weight:bold; }
    .pp-bar td { border-bottom:none; padding:3px 4px; font-size:10.5px; vertical-align:middle; }
    .pp-track { height:9px; background:#eef2f7; border-radius:5px; }
    .pp-track div { height:9px; border-radius:5px; }
    .pp-title { font-size:10px; text-transform:uppercase; color:#64748b; font-weight:bold; margin:2px 0 4px; }
</style>
<div class="box">
    <h2>Perfil do público atendido</h2>
    <div class="muted small" style="margin-bottom:8px;">
        {{ number_format($T, 0, ',', '.') }} pessoa(s), titulares dos cadastros com atendimento no período. Idade em {{ $profile['referenceDate'] }}.
    </div>

    @if($T > 0)
    <table class="pp-hi" style="margin-bottom:8px;">
        <tr>
            <td style="background:#fdf2f8;"><span class="n" style="color:#db2777;">{{ $hl['mulheres'] }}%</span> <span class="small">mulheres e meninas</span></td>
            <td style="background:#fffbeb;"><span class="n" style="color:#b45309;">{{ $hl['negras'] }}%</span> <span class="small">pessoas negras (pretas e pardas)</span></td>
            <td style="background:#eef2ff;"><span class="n" style="color:#4f46e5;">{{ $hl['ate17'] }}%</span> <span class="small">crianças e adolescentes (até 17)</span></td>
        </tr>
    </table>

    <table>
        <tr>
            @foreach([['Gênero', $profile['gender'], $genderColor], ['Cor ou raça (IBGE)', $race, $raceColor]] as [$title, $rows, $colors])
                @php($m = $mx($rows))
                <td style="width:50%; border-bottom:none; padding:0 8px 0 0; vertical-align:top;">
                    <div class="pp-title">{{ $title }}</div>
                    <table class="pp-bar">
                        @foreach($rows as $row)
                            <tr>
                                <td style="width:38%;">{{ $row['label'] }}</td>
                                <td><div class="pp-track"><div style="width:{{ round($row['count'] / $m * 100, 1) }}%; background:{{ $colors[$row['label']] ?? '#94a3b8' }};"></div></div></td>
                                <td class="right" style="width:30px;"><strong>{{ number_format($row['count'], 0, ',', '.') }}</strong></td>
                                <td class="right muted" style="width:38px;">{{ $fmtPct($row) }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            @endforeach
        </tr>
    </table>

    <div class="pp-title" style="margin-top:10px;">Faixa etária</div>
    @php($m = $mx($ages))
    <table>
        <tr>
            @foreach($ages as $row)
                <td class="center" style="border-bottom:none; vertical-align:bottom; height:96px; padding:0 6px;">
                    <div class="small"><strong>{{ number_format($row['count'], 0, ',', '.') }}</strong> <span class="muted">{{ $fmtPct($row) }}</span></div>
                    <div style="height:{{ max(2, round($row['count'] / $m * 70)) }}px; background:#4f46e5; border-radius:4px 4px 0 0; margin:3px 10px 0;"></div>
                </td>
            @endforeach
        </tr>
        <tr>
            @foreach($ages as $i => $row)
                <td class="center muted" style="border-top:1px solid #cbd5e1; border-bottom:none; padding-top:4px; font-size:9.5px;">{{ $row['label'] }}</td>
            @endforeach
        </tr>
    </table>
    @if($ageNi > 0)
        <div class="muted small" style="margin-top:4px;">{{ $ageNi }} pessoa(s) sem data de nascimento no cadastro.</div>
    @endif
    @endif
</div>

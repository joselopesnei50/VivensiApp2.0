@extends('layouts.app')
@section('title', 'Custos de IA')

@section('content')
@php
    $int = fn ($n) => number_format((int) $n, 0, ',', '.');
    // valores pequenos ganham mais casas: US$ 0,0021 em vez de US$ 0,00
    $usd = fn ($v) => 'US$ ' . number_format($v, $v > 0 && $v < 0.01 ? 4 : 2, ',', '.');
    $brl = fn ($v) => 'R$ ' . number_format($v * $m['rate'], 2, ',', '.');
    $tok = fn ($n) => $n >= 1000000 ? number_format($n / 1000000, 1, ',', '.') . ' mi' : ($n >= 1000 ? number_format($n / 1000, 0, ',', '.') . ' mil' : $int($n));
    $modelNames = ['deepseek-flash' => 'DeepSeek Flash', 'deepseek-v4-pro' => 'DeepSeek Pro', 'gemini-2.5-flash' => 'Gemini 2.5 Flash'];
    $colors = ['deepseek-flash' => '#0ea5e9', 'deepseek-v4-pro' => '#4f46e5', 'gemini-2.5-flash' => '#f59e0b'];
    $b = $m['balance'];
@endphp

<div class="d-flex align-items-start gap-3 mb-4 flex-wrap">
    <div class="flex-grow-1" style="min-width:0;">
        <h2 class="fw-800 mb-0" style="font-size:1.6rem;color:#0f172a;line-height:1.2;">Custos de IA</h2>
        <p class="text-muted mb-0 mt-1" style="font-size:.88rem;">{{ $m['start']->format('d/m/Y') }} a {{ $m['end']->format('d/m/Y') }}. Só números: o conteúdo das conversas não é guardado aqui.</p>
    </div>
    <div class="ac-periods flex-shrink-0" role="group" aria-label="Período">
        @foreach($periods as $k => $label)
            <a href="{{ route('admin.ai-costs.index', ['periodo' => $k]) }}" class="{{ $m['period'] === (string) $k ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
</div>

@foreach(['success' => 'success', 'error' => 'danger'] as $key => $type)
    @if(session($key))<div class="alert alert-{{ $type }} rounded-3">{{ session($key) }}</div>@endif
@endforeach
@if($errors->any())<div class="alert alert-danger rounded-3">{{ $errors->first() }}</div>@endif

@if($b['low'])
    <div class="alert alert-warning rounded-3 d-flex align-items-center gap-3 flex-wrap">
        <span class="flex-grow-1"><strong>Saldo baixo na DeepSeek.</strong> Sem saldo, o Bruno e as outras funções com IA param.</span>
        <a href="https://platform.deepseek.com/top_up" target="_blank" rel="noopener" class="btn btn-sm btn-dark">Recarregar</a>
    </div>
@endif
@if($m['outside'])
    <div class="alert alert-danger rounded-3"><strong>Cerca de {{ $usd($m['outside']) }} saíram da DeepSeek sem passar pela Vivensi.</strong> Pode ser outro programa usando a mesma conta, como o DeepSeek Harness. Se não reconhecer, troque a chave da API.</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm rounded-4 p-3 h-100">
        <div class="ac-label">Gasto no período</div>
        <div class="ac-value">{{ $usd($m['cost']) }}</div>
        <div class="ac-sub">cerca de {{ $brl($m['cost']) }}</div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm rounded-4 p-3 h-100">
        <div class="ac-label">Gasto hoje</div>
        <div class="ac-value">{{ $usd($m['today']) }}</div>
        <div class="ac-sub">cerca de {{ $brl($m['today']) }}</div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm rounded-4 p-3 h-100">
        <div class="ac-label">Chamadas de IA</div>
        <div class="ac-value">{{ $int($m['calls']) }}</div>
        <div class="ac-sub">{{ $tok($m['tokens']) }} tokens{!! $m['failures'] ? ' · <strong style="color:#b91c1c;">' . $int($m['failures']) . ' com erro</strong>' : '' !!}</div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm rounded-4 p-3 h-100">
        <div class="ac-label">Saldo na DeepSeek</div>
        @if($b['last'])
            <div class="ac-value" @if($b['low']) style="color:#b45309;" @endif>{{ $b['last']->currency === 'USD' ? 'US$' : $b['last']->currency }} {{ number_format($b['last']->balance, 2, ',', '.') }}</div>
            <div class="ac-sub">{{ $b['days_left'] !== null ? ($b['days_left'] > 365 ? 'dura mais de um ano' : 'dura cerca de ' . $b['days_left'] . ' ' . ($b['days_left'] === 1 ? 'dia' : 'dias')) . ' nesse ritmo' : 'ainda sem base para prever' }}</div>
        @else
            <div class="ac-value">—</div>
            <div class="ac-sub">ainda não consultado</div>
        @endif
        <form method="POST" action="{{ route('admin.ai-costs.balance') }}" class="mt-1">@csrf
            <button class="ac-link">Atualizar saldo</button>@if($b['last'])<span class="ac-sub"> · {{ $b['last']->created_at->format('d/m H:i') }}</span>@endif
        </form>
    </div></div>
</div>

@if(!$m['since'] || $m['since']->gt($m['start']))
    <p class="ac-note">O registro {{ $m['since'] ? 'começou em ' . $m['since']->format('d/m/Y') . '. O gasto anterior está' : 'começa na próxima chamada de IA. O gasto anterior está' }} só no painel da DeepSeek.</p>
@endif
@if($m['unpriced']->isNotEmpty())
    <p class="ac-note">Sem preço cadastrado, contado como zero: {{ $m['unpriced']->implode(', ') }}.</p>
@endif

<div class="card border-0 shadow-sm rounded-4 p-3 p-md-4 mb-4">
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <h3 class="ac-h">Gasto por dia, em dólar</h3>
        <div class="ac-legend">@foreach(array_keys($m['daily']['series']) as $k)<span><i style="background:{{ $colors[$k] ?? '#94a3b8' }}"></i>{{ $modelNames[$k] ?? $k }}</span>@endforeach</div>
    </div>
    <div style="position:relative;height:250px;"><canvas id="acDaily" role="img" aria-label="Gasto com IA por dia"></canvas></div>
</div>

<div class="row g-3 mb-4">
    @foreach(['features' => 'Onde a IA é usada', 'orgs' => 'Por organização'] as $key => $title)
    <div class="col-lg-6"><div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
        <h3 class="ac-h p-3 p-md-4 pb-2 pb-md-2">{{ $title }}</h3>
        @if($m[$key]->isEmpty())
            <p class="text-muted px-3 px-md-4 pb-3" style="font-size:.88rem;">Nenhuma chamada no período.</p>
        @else
        <div class="table-responsive"><table class="table align-middle mb-0 ac-table">
            <thead><tr><th class="ps-3 ps-md-4">{{ $key === 'orgs' ? 'Organização' : 'Função' }}</th><th class="text-end">Chamadas</th><th class="text-end">Custo</th><th class="text-end pe-3 pe-md-4">%</th></tr></thead>
            <tbody>
            @foreach($m[$key] as $r)
                <tr>
                    <td class="ps-3 ps-md-4">{{ $r['label'] }}@if($r['failures'])<span class="ac-fail">{{ $int($r['failures']) }} com erro</span>@endif</td>
                    <td class="text-end">{{ $int($r['calls']) }}</td>
                    <td class="text-end fw-bold text-nowrap">{{ $usd($r['cost']) }}</td>
                    <td class="text-end pe-3 pe-md-4">{{ number_format($r['pct'], 0, ',', '.') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div></div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
        <h3 class="ac-h p-3 p-md-4 pb-2 pb-md-2">Por modelo</h3>
        @if($m['models']->isEmpty())
            <p class="text-muted px-3 px-md-4 pb-3" style="font-size:.88rem;">Nenhuma chamada no período.</p>
        @else
        <div class="table-responsive"><table class="table align-middle mb-0 ac-table">
            <thead><tr><th class="ps-3 ps-md-4">Modelo</th><th class="text-end">Chamadas</th><th class="text-end">Tokens</th><th class="text-end">Custo</th><th class="text-end pe-3 pe-md-4">Por chamada</th></tr></thead>
            <tbody>
            @foreach($m['models'] as $r)
                <tr>
                    <td class="ps-3 ps-md-4">{{ $modelNames[$r['key']] ?? $r['key'] }}</td>
                    <td class="text-end">{{ $int($r['calls']) }}</td>
                    <td class="text-end text-nowrap">{{ $tok($r['tokens']) }}</td>
                    <td class="text-end fw-bold text-nowrap">{{ $usd($r['cost']) }}</td>
                    <td class="text-end text-nowrap pe-3 pe-md-4">{{ $usd($r['cost'] / max(1, $r['calls'])) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div></div>
    <div class="col-lg-6"><div class="card border-0 shadow-sm rounded-4 p-3 p-md-4 h-100">
        <h3 class="ac-h mb-3">Configurações</h3>
        <form method="POST" action="{{ route('admin.ai-costs.settings') }}">@csrf
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label" for="acLimite">Avisar com saldo abaixo de (US$)</label>
                    <input id="acLimite" name="limite" class="form-control" inputmode="decimal" required value="{{ old('limite', number_format($b['threshold'], 2, ',', '')) }}">
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="acCotacao">Cotação do dólar (R$)</label>
                    <input id="acCotacao" name="cotacao" class="form-control" inputmode="decimal" required value="{{ old('cotacao', number_format($m['rate'], 2, ',', '')) }}">
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="acGemini" name="gemini_gratis" value="1" @checked($m['gemini_free'])>
                        <label class="form-check-label" for="acGemini">O Gemini está na faixa gratuita do Google (custo zero)</label>
                    </div>
                </div>
            </div>
            <button class="btn btn-primary mt-3">Salvar</button>
        </form>
        <p class="ac-sub mt-3 mb-0">O aviso vai por e-mail e pelo sino para os super admins. O custo é calculado pela tabela de preços da DeepSeek e pode ter diferença de centavos para a cobrança real.</p>
    </div></div>
</div>

@push('styles')
<style>
.ac-periods { display:inline-flex;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:3px;gap:2px;flex-wrap:wrap; }
.ac-periods a { padding:7px 12px;border-radius:8px;font-size:.82rem;font-weight:700;color:#475569;text-decoration:none;white-space:nowrap; }
.ac-periods a.active { background:#eef2ff;color:#4338ca; }
.ac-label { font-size:.8rem;color:#64748b;font-weight:700; }
.ac-value { font-size:1.6rem;font-weight:800;color:#0f172a;line-height:1.2;margin:4px 0;font-variant-numeric:tabular-nums; }
.ac-sub { font-size:.8rem;color:#64748b; }
.ac-h { font-size:1rem;font-weight:800;color:#0f172a;margin:0; }
.ac-link { background:none;border:0;padding:4px 0;font-size:.8rem;font-weight:700;color:#4338ca; }
.ac-note { font-size:.82rem;color:#475569;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:9px 13px;margin-bottom:16px; }
.ac-legend { display:flex;gap:14px;flex-wrap:wrap;font-size:.8rem;color:#475569; }
.ac-legend i { display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px; }
.ac-table th { font-size:.78rem;color:#64748b;font-weight:700;background:#f8fafc;border-bottom:1px solid #e2e8f0;white-space:nowrap; }
.ac-table td { font-size:.88rem;font-variant-numeric:tabular-nums; }
.ac-fail { display:inline-block;margin-left:6px;padding:0 7px;border-radius:10px;font-size:.72rem;font-weight:700;background:#fee2e2;color:#991b1b; }
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function () {
    var el = document.getElementById('acDaily');
    if (!el || typeof Chart === 'undefined') return;
    var series = @json((object) $m['daily']['series']), colors = @json($colors), names = @json($modelNames);
    var usd = function (v) { return 'US$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 4 }); };
    new Chart(el, {
        type: 'bar',
        data: { labels: @json($m['daily']['labels']), datasets: Object.keys(series).map(function (k) {
            return { label: names[k] || k, data: series[k], backgroundColor: colors[k] || '#94a3b8', borderRadius: 3, maxBarThickness: 34 };
        }) },
        options: {
            responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + usd(c.parsed.y); } } } },
            scales: {
                x: { stacked: true, grid: { display: false }, ticks: { color: '#64748b', maxTicksLimit: 10 } },
                y: { stacked: true, beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { color: '#64748b', callback: usd } }
            }
        }
    });
})();
</script>
@endpush
@endsection

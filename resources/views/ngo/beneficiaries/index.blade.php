@extends('layouts.app')

@section('content')
<div data-theme-scope>
<style>
    .ben-head { margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; }
    .ben-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
    .ben-btn-outline { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 12px; font-weight: 600; font-size: .9rem;
        border: 1px solid var(--ds-border); color: var(--ds-text); background: var(--ds-surface); text-decoration: none; cursor: pointer; }
    .ben-btn-outline:hover { background: var(--vv-surface-soft); color: var(--ds-text); }
    .ben-more { position: relative; }
    .ben-more > summary { list-style: none; }
    .ben-more > summary::-webkit-details-marker { display: none; }
    .ben-more-menu { position: absolute; right: 0; top: calc(100% + 6px); z-index: 30; min-width: 240px; padding: 6px;
        background: var(--ds-surface); border: 1px solid var(--ds-border); border-radius: 12px; box-shadow: 0 12px 32px rgba(0,0,0,.18); }
    .ben-more-menu a { display: flex; align-items: center; gap: 10px; padding: 9px 12px; border-radius: 8px; color: var(--ds-text); text-decoration: none; font-size: .9rem; }
    .ben-more-menu a:hover { background: var(--vv-surface-soft); }
    .ben-more-menu a i { width: 16px; color: var(--ds-text-muted); }
    .ben-more-menu hr { margin: 4px 6px; border-color: var(--ds-border); }
    .ben-filters-adv > summary { cursor: pointer; color: var(--vv-link); font-weight: 600; font-size: .88rem; list-style: none; padding: 4px 0; }
    .ben-filters-adv > summary::-webkit-details-marker { display: none; }
    @media (max-width: 640px) {
        .ben-actions { width: 100%; }
        .ben-actions > * { flex: 1; justify-content: center; }
        .ben-more-menu { left: 0; right: auto; }
    }
</style>

<div class="ben-head">
    <div>
        <h2 style="margin: 0; color: var(--ds-text);">Beneficiários</h2>
        <p style="color: var(--ds-text-muted); margin: 5px 0 0 0;">Gestão de famílias atendidas e histórico de evolução.</p>
    </div>
    {{-- Uma ação principal; o resto em "Mais" (antes eram 7 botões coloridos) --}}
    <div class="ben-actions">
        <details class="ben-more">
            <summary class="ben-btn-outline"><i class="fas fa-ellipsis-h"></i> Mais <i class="fas fa-chevron-down" style="font-size:.7rem"></i></summary>
            <div class="ben-more-menu">
                @if(\App\Support\TeamAccess::canSee(url('/ngo/beneficiaries/insights')))
                <a href="{{ url('/ngo/beneficiaries/insights') }}"><i class="fas fa-chart-line"></i> Indicadores</a>
                @endif
                <a href="{{ url('/ngo/beneficiaries/reports/annual') }}"><i class="fas fa-file-alt"></i> Relatório anual</a>
                <hr>
                <a href="{{ url('/ngo/beneficiaries/export') . '?' . http_build_query(request()->query()) }}"><i class="fas fa-file-csv"></i> Exportar lista (CSV)</a>
                <a href="{{ url('/ngo/beneficiaries/attendances/export') . '?' . http_build_query(request()->query()) }}"><i class="fas fa-file-csv"></i> Exportar atendimentos (CSV)</a>
                <a href="{{ url('/ngo/beneficiaries/print') . '?' . http_build_query(request()->query()) }}"><i class="fas fa-print"></i> Imprimir lista</a>
            </div>
        </details>
        <a href="{{ url('/ngo/beneficiaries/acompanhamento') }}" class="ben-btn-outline" @if(($casosAlerta ?? 0) > 0) style="border-color:#f59e0b; color:#b45309;" @endif>
            <i class="fas fa-bell"></i> Casos para acompanhar @if(($casosAlerta ?? 0) > 0)<strong>({{ $casosAlerta }})</strong>@endif
        </a>
        <a href="{{ url('/ngo/beneficiaries/create') }}#importar" class="ben-btn-outline">
            <i class="fas fa-file-import"></i> Importar planilha
        </a>
        <a href="{{ url('/ngo/beneficiaries/create') }}" class="btn-premium">
            <i class="fas fa-plus"></i> Novo beneficiário
        </a>
    </div>
</div>
<script>
    // Fecha o menu "Mais" ao clicar fora ou apertar Esc
    document.addEventListener('click', function (e) {
        document.querySelectorAll('details.ben-more[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') document.querySelectorAll('details.ben-more[open]').forEach(function (d) { d.removeAttribute('open'); });
    });
</script>

@php
    $total = (int) ($stats['total'] ?? 0);
    $active = (int) ($stats['active'] ?? 0);
    $inactive = (int) ($stats['inactive'] ?? 0);
    $graduated = (int) ($stats['graduated'] ?? 0);
    $monthAttendances = (int) ($stats['monthAttendances'] ?? 0);
@endphp

<div class="grid-2" style="margin-bottom: 18px; grid-template-columns: 1fr 1fr; gap: 16px;">
    <div class="vivensi-card" style="border-left: 5px solid #4f46e5;">
        <p style="text-transform: uppercase; font-size: 0.75rem; color: var(--ds-text-muted); font-weight: 800;">Famílias / Beneficiários</p>
        <h3 style="margin: 10px 0; font-size: 1.9rem;">{{ number_format($total) }}</h3>
        <p style="font-size: 0.9rem; color: var(--ds-text-muted); margin:0;">
            Ativos: <strong>{{ number_format($active) }}</strong> · Inativos: <strong>{{ number_format($inactive) }}</strong> · Graduados: <strong>{{ number_format($graduated) }}</strong>
        </p>
    </div>
    <div class="vivensi-card" style="border-left: 5px solid #16a34a;">
        <p style="text-transform: uppercase; font-size: 0.75rem; color: var(--ds-text-muted); font-weight: 800;">Atendimentos (mês atual)</p>
        <h3 style="margin: 10px 0; font-size: 1.9rem;">{{ number_format($monthAttendances) }}</h3>
        <p style="font-size: 0.9rem; color: var(--ds-text-muted); margin:0;">Indicador operacional para acompanhamento.</p>
    </div>
</div>

@php
    $f = ($filters ?? []) + ['q'=>$q ?? '', 'status'=>$status ?? '', 'gender'=>'', 'education'=>'', 'age_bracket'=>'', 'project_id'=>'', 'novo_dias'=>'', 'consent'=>'', 'race_color'=>'', 'neighborhood'=>'', 'sem_atend'=>''];
    $fo = ($filterOptions ?? []) + ['genders'=>[], 'educations'=>[], 'ageBrackets'=>[], 'novoDias'=>[], 'projects'=>collect(), 'races'=>[]];
@endphp

@if(($profile['total'] ?? 0) > 0)
    @include('ngo.beneficiaries.partials.profile')
@endif

<div class="vivensi-card" style="margin-bottom: 14px;">
    <form method="GET" action="{{ url('/ngo/beneficiaries') }}" style="display:flex; gap: 10px; flex-wrap: wrap; align-items: end;">
        <div class="form-group" style="min-width: 260px; margin:0; flex:1;">
            <label>Busca</label>
            <input class="form-control-vivensi" type="text" name="q" value="{{ $f['q'] }}" placeholder="Nome, código, CPF, NIS, telefone...">
        </div>
        <div class="form-group" style="min-width: 160px; margin:0;">
            <label>Status</label>
            <select class="form-control-vivensi" name="status">
                <option value="">Todos</option>
                <option value="active" @if($f['status']==='active') selected @endif>Ativo</option>
                <option value="inactive" @if($f['status']==='inactive') selected @endif>Inativo</option>
                <option value="graduated" @if($f['status']==='graduated') selected @endif>Graduado</option>
            </select>
        </div>
        @php
            $advAtivos = collect(['age_bracket','gender','race_color','education','project_id','novo_dias','consent','neighborhood'])->filter(fn ($k) => ($f[$k] ?? '') !== '' && $f[$k] !== null)->count();
        @endphp
        <details class="ben-filters-adv" style="flex-basis: 100%; order: 3;" @if($advAtivos) open @endif>
            <summary><i class="fas fa-sliders-h me-1"></i> Mais filtros @if($advAtivos)({{ $advAtivos }} ativo{{ $advAtivos > 1 ? 's' : '' }})@endif</summary>
            <div style="display:flex; gap: 10px; flex-wrap: wrap; margin-top: 8px;">
        <div class="form-group" style="min-width: 200px; margin:0;">
            <label>Faixa etária</label>
            <select class="form-control-vivensi" name="age_bracket">
                <option value="">Todas as idades</option>
                @foreach($fo['ageBrackets'] as $key => $label)
                    <option value="{{ $key }}" @if($f['age_bracket']===$key) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="min-width: 180px; margin:0;">
            <label>Gênero</label>
            <select class="form-control-vivensi" name="gender">
                <option value="">Todos</option>
                @foreach($fo['genders'] as $key => $label)
                    <option value="{{ $key }}" @if($f['gender']===$key) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="min-width: 170px; margin:0;">
            <label>Cor ou raça</label>
            <select class="form-control-vivensi" name="race_color">
                <option value="">Todas</option>
                @foreach($fo['races'] as $key => $label)
                    <option value="{{ $key }}" @if($f['race_color']===$key) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="min-width: 220px; margin:0;">
            <label>Escolaridade</label>
            <select class="form-control-vivensi" name="education">
                <option value="">Todas</option>
                @foreach($fo['educations'] as $key => $label)
                    <option value="{{ $key }}" @if($f['education']===$key) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="min-width: 220px; margin:0;">
            <label>Projeto vinculado</label>
            <select class="form-control-vivensi" name="project_id">
                <option value="">Todos os projetos</option>
                @foreach($fo['projects'] as $p)
                    <option value="{{ $p->id }}" @if((string) $f['project_id'] === (string) $p->id) selected @endif>{{ $p->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="min-width: 210px; margin:0;">
            <label>Cadastro</label>
            <select class="form-control-vivensi" name="novo_dias">
                <option value="">Qualquer época</option>
                @foreach($fo['novoDias'] as $key => $label)
                    <option value="{{ $key }}" @if((string) $f['novo_dias'] === (string) $key) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="min-width: 210px; margin:0;">
            <label>Termo LGPD</label>
            <select class="form-control-vivensi" name="consent">
                <option value="">Todos</option>
                <option value="pendente" @selected(($f['consent'] ?? '') === 'pendente')>Termo pendente</option>
                <option value="assinado" @selected(($f['consent'] ?? '') === 'assinado')>Termo assinado</option>
                <option value="sem_imagem" @selected(($f['consent'] ?? '') === 'sem_imagem')>Sem autorização de imagem</option>
            </select>
        </div>
        @if($f['neighborhood'] !== '')
        <div class="form-group" style="min-width: 200px; margin:0;">
            <label>Bairro</label>
            <input type="hidden" name="neighborhood" value="{{ $f['neighborhood'] }}">
            <div class="form-control-vivensi" style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                <span>{{ $f['neighborhood'] }}</span>
                <a href="{{ url('/ngo/beneficiaries') . '?' . http_build_query(array_filter(\Illuminate\Support\Arr::except($f, ['neighborhood']), fn ($v) => $v !== '' && $v !== null)) }}" title="Remover filtro de bairro" style="color:var(--ds-text-muted);text-decoration:none;">&times;</a>
            </div>
        </div>
        @endif
            </div>
        </details>
        <div style="display:flex; gap: 10px;">
            @if(($ordem ?? 'nome') !== 'nome')<input type="hidden" name="ordem" value="{{ $ordem }}">@endif
            @if(($f['sem_atend'] ?? '') !== '')<input type="hidden" name="sem_atend" value="{{ $f['sem_atend'] }}">@endif
            <button class="btn-premium" type="submit"><i class="fas fa-filter"></i> Filtrar</button>
            <a class="btn-premium" style="background: var(--vv-surface-soft) !important; color: var(--ds-text) !important;" href="{{ url('/ngo/beneficiaries') }}">Limpar</a>
        </div>
    </form>
</div>

@include('ngo.beneficiaries.partials.list')

<script>
(function () {
    function selectedIds() {
        return Array.from(document.querySelectorAll('.bulk-check:checked')).map(function (c) { return c.value; });
    }
    function fillIds() {
        var box = document.getElementById('bulk-ids-container');
        box.innerHTML = '';
        selectedIds().forEach(function (id) {
            var el = document.createElement('input');
            el.type = 'hidden'; el.name = 'ids[]'; el.value = id;
            box.appendChild(el);
        });
    }
    function refreshBar() {
        var n = selectedIds().length;
        document.getElementById('bulk-count').textContent = n;
        document.getElementById('bulk-bar').style.display = n > 0 ? 'block' : 'none';
    }
    window.bulkStatus = function (value, label) {
        var n = selectedIds().length;
        if (!n) return;
        if (!confirm('Marcar ' + n + ' beneficiário(s) como "' + label + '"?')) return;
        document.getElementById('bulk-action').value = 'status';
        document.getElementById('bulk-value').value = value;
        fillIds();
        document.getElementById('bulk-form').submit();
    };
    window.bulkDelete = function () {
        var n = selectedIds().length;
        if (!n) return;
        if (!confirm('Remover ' + n + ' beneficiário(s) e todo o histórico?')) return;
        if (!confirm('Esta ação NÃO pode ser desfeita. Confirma?')) return;
        document.getElementById('bulk-action').value = 'delete';
        document.getElementById('bulk-value').value = '';
        fillIds();
        document.getElementById('bulk-form').submit();
    };
    document.addEventListener('change', function (e) {
        if (e.target.id === 'bulk-check-all') {
            document.querySelectorAll('.bulk-check').forEach(function (c) { c.checked = e.target.checked; });
            refreshBar();
        } else if (e.target.classList.contains('bulk-check')) {
            refreshBar();
        }
    });
})();
</script>
</div>
@endsection

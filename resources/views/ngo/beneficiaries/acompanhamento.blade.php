@extends('layouts.app')

@section('content')
@php
    $CA = \App\Services\Beneficiaries\CaseAlertService::class;
    $estilos = [
        $CA::VIOLACAO        => ['icon' => 'fa-child-reaching', 'cor' => '#dc2626', 'fundo' => 'rgba(220,38,38,.08)'],
        $CA::SEM_RETORNO     => ['icon' => 'fa-arrows-rotate',  'cor' => '#d97706', 'fundo' => 'rgba(217,119,6,.08)'],
        $CA::SEM_ATENDIMENTO => ['icon' => 'fa-calendar-xmark', 'cor' => '#2563eb', 'fundo' => 'rgba(37,99,235,.08)'],
    ];
@endphp
<style>
    .ca-resumo { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: 18px; }
    .ca-resumo .vivensi-card { margin: 0; }
    .ca-kpi { display: flex; gap: 14px; align-items: center; text-decoration: none; }
    .ca-kpi-ico { width: 44px; height: 44px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.1rem; flex-shrink: 0; }
    .ca-kpi-n { font-size: 1.6rem; font-weight: 800; color: var(--ds-text); line-height: 1; }
    .ca-kpi-t { color: var(--ds-text-muted); font-size: .84rem; line-height: 1.3; margin-top: 3px; }
    .ca-grupo { margin-bottom: 18px; }
    .ca-grupo h3 { margin: 0 0 4px; font-size: 1.05rem; color: var(--ds-text); display: flex; gap: 10px; align-items: center; }
    .ca-grupo .ca-sub { color: var(--ds-text-muted); font-size: .85rem; margin: 0 0 14px; }
    .ca-caso { display: grid; grid-template-columns: minmax(180px, 1.1fr) 2fr auto; gap: 16px; align-items: center; padding: 14px 0; border-top: 1px solid var(--ds-border); }
    .ca-caso:first-of-type { border-top: none; }
    .ca-nome { font-weight: 700; color: var(--ds-text); }
    .ca-cod { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .8rem; color: var(--ds-text-muted); }
    .ca-desc { color: var(--ds-text); font-size: .9rem; line-height: 1.45; }
    .ca-passo { color: var(--ds-text-muted); font-size: .85rem; line-height: 1.45; margin-top: 4px; }
    .ca-passo strong { color: var(--ds-text); }
    .ca-vazio { color: var(--ds-text-muted); font-size: .9rem; padding: 6px 0; }
    @media (max-width: 900px) {
        .ca-resumo { grid-template-columns: 1fr; }
        .ca-caso { grid-template-columns: 1fr; gap: 6px; }
    }
</style>

<div data-theme-scope>
<div class="header-page" style="margin-bottom: 20px; display:flex; justify-content: space-between; align-items:center; flex-wrap: wrap; gap: 10px;">
    <div>
        <h2 style="margin: 0; color: var(--ds-text);">Casos para acompanhar</h2>
        <p style="color: var(--ds-text-muted); margin: 5px 0 0 0; max-width: 760px;">Alertas calculados pelo sistema a partir dos atendimentos registrados. São indícios para a equipe técnica olhar, não conclusões.</p>
    </div>
    <a class="btn-ds btn-ds-ghost" href="{{ url('/ngo/beneficiaries') }}"><i class="fas fa-arrow-left"></i> Voltar</a>
</div>

<div class="ca-resumo">
    @foreach($grupos as $tipo => $linhas)
        <a href="#{{ $tipo }}" class="vivensi-card ca-kpi">
            <span class="ca-kpi-ico" style="background: {{ $estilos[$tipo]['fundo'] }}; color: {{ $estilos[$tipo]['cor'] }};"><i class="fas {{ $estilos[$tipo]['icon'] }}"></i></span>
            <span>
                <span class="ca-kpi-n">{{ $linhas->count() }}</span>
                <span class="ca-kpi-t" style="display:block;">{{ $CA::titulo($tipo) }}</span>
            </span>
        </a>
    @endforeach
</div>

@if($total === 0)
    <div class="vivensi-card" style="text-align: center; padding: 36px;">
        <i class="fas fa-circle-check" style="font-size: 2rem; color: #16a34a;"></i>
        <div style="font-weight: 800; color: var(--ds-text); margin-top: 10px;">Acompanhamento em dia</div>
        <div style="color: var(--ds-text-muted); font-size: .9rem; margin-top: 4px;">Nenhum caso com alerta agora.</div>
    </div>
@endif

@foreach($grupos as $tipo => $linhas)
    @continue($linhas->isEmpty())
    <div class="vivensi-card ca-grupo" id="{{ $tipo }}">
        <h3><i class="fas {{ $estilos[$tipo]['icon'] }}" style="color: {{ $estilos[$tipo]['cor'] }};"></i> {{ $CA::titulo($tipo) }} <span style="color: var(--ds-text-muted); font-weight: 600;">({{ $linhas->count() }})</span></h3>
        <p class="ca-sub">
            @if($tipo === $CA::VIOLACAO)
                Criança ou adolescente com atendimento de PAEFI, abordagem social ou acolhimento nos últimos {{ $CA::DIAS_JANELA_VIOLACAO }} dias, sem encaminhamento ao Conselho Tutelar registrado nesse período.
            @elseif($tipo === $CA::SEM_RETORNO)
                Encaminhamentos à rede que ainda não tiveram o retorno registrado.
            @else
                Beneficiários ativos sem atendimento registrado há mais de {{ $CA::DIAS_SEM_ATENDIMENTO }} dias.
            @endif
        </p>
        @foreach($linhas as $row)
            <div class="ca-caso">
                <div>
                    <div class="ca-nome">{{ $nomes[$row['beneficiary_id']] ?? 'Beneficiário' }}</div>
                    <div class="ca-cod">{{ $row['codigo'] }}</div>
                </div>
                <div>
                    <div class="ca-desc">{{ $CA::descricao($row) }}</div>
                    <div class="ca-passo"><strong>Próximo passo:</strong> {{ $CA::proximoPasso($row) }}</div>
                </div>
                <a class="btn-ds btn-ds-outline" href="{{ url('/ngo/beneficiaries/' . $row['beneficiary_id']) }}{{ isset($row['attendance_id']) ? '#att-' . $row['attendance_id'] : '#acompanhamento' }}">
                    Abrir caso <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        @endforeach
    </div>
@endforeach
</div>
@endsection

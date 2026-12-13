{{-- Acompanhamento do caso: alertas do sistema e orientação da Noêmia (etapa 3). --}}
@php $CA = \App\Services\Beneficiaries\CaseAlertService::class; @endphp
<div class="vivensi-card" id="acompanhamento" style="margin-bottom: 20px; border-left: 4px solid {{ $alertasCaso->isNotEmpty() ? '#f59e0b' : '#14b8a6' }};">
    <div style="display:flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap;">
        <div style="display:flex; gap: 12px; align-items: center;">
            <span style="width: 40px; height: 40px; border-radius: 12px; background: linear-gradient(135deg, #2dd4bf, #0f766e); color: #fff; display:inline-flex; align-items:center; justify-content:center; font-weight: 800;">N</span>
            <div>
                <h4 style="margin: 0; color: var(--ds-text); font-size: 1.02rem;">Acompanhamento do caso</h4>
                <div style="color: var(--ds-text-muted); font-size: .82rem;">
                    @if($alertasCaso->isEmpty())
                        Sem alertas do sistema para este caso.
                    @else
                        {{ $alertasCaso->count() }} {{ $alertasCaso->count() === 1 ? 'alerta' : 'alertas' }} do sistema
                    @endif
                </div>
            </div>
        </div>
        @if(config('strategy_room.enabled'))
            <form method="POST" action="{{ route('ngo.beneficiaries.case_review', $beneficiary->id) }}" style="margin:0;"
                  onsubmit="var b=this.querySelector('button'); b.disabled=true; b.innerHTML='<i class=\'fas fa-spinner fa-spin\'></i> A Noêmia está analisando…';">
                @csrf
                <button type="submit" class="btn-ds btn-ds-outline" style="border-color:#14b8a6; color:#0f766e;">
                    <i class="fas fa-hand-holding-heart"></i> {{ $orientacao ? 'Pedir nova orientação' : 'Pedir orientação da Noêmia' }}
                </button>
            </form>
        @endif
    </div>

    @foreach($alertasCaso as $row)
        <div style="margin-top: 14px; padding: 12px 14px; border-radius: 12px; background: var(--vv-surface-soft); border: 1px solid var(--ds-border);">
            <div style="font-weight: 700; color: var(--ds-text); font-size: .9rem;">
                <i class="fas fa-triangle-exclamation" style="color: {{ $row['tipo'] === $CA::VIOLACAO ? '#dc2626' : '#d97706' }};"></i>
                {{ $CA::titulo($row['tipo']) }}
            </div>
            <div style="color: var(--ds-text); font-size: .88rem; margin-top: 4px;">{{ $CA::descricao($row) }}</div>
            <div style="color: var(--ds-text-muted); font-size: .85rem; margin-top: 4px;"><strong style="color: var(--ds-text);">Próximo passo:</strong> {{ $CA::proximoPasso($row) }}</div>
        </div>
    @endforeach

    @if($orientacao)
        <div style="margin-top: 14px; padding: 14px 16px; border-radius: 12px; border: 1px solid rgba(20,184,166,.35); background: rgba(20,184,166,.07);">
            <div style="font-weight: 800; color: #0f766e; font-size: .8rem; letter-spacing: .04em; text-transform: uppercase;">Orientação da Noêmia</div>
            <div style="color: var(--ds-text); font-size: .92rem; line-height: 1.55; margin-top: 6px;">{{ $orientacao->orientacao }}</div>
            @if(!empty($orientacao->passos))
                <ol style="margin: 10px 0 0; padding-left: 20px; color: var(--ds-text); font-size: .9rem; line-height: 1.5;">
                    @foreach($orientacao->passos as $passo)
                        <li>{{ $passo }}</li>
                    @endforeach
                </ol>
            @endif
            @if($orientacao->atencao)
                <div style="margin-top: 10px; color: #b45309; font-size: .86rem;"><i class="fas fa-circle-exclamation"></i> {{ $orientacao->atencao }}</div>
            @endif
            <div style="margin-top: 10px; color: var(--ds-text-muted); font-size: .78rem;">
                Pedida por {{ $orientacao->user->name ?? 'alguém da equipe' }} em {{ $orientacao->created_at?->timezone(config('app.timezone'))->format('d/m/Y \à\s H:i') }}.
                Orientação de apoio: a decisão é da equipe técnica.
            </div>
        </div>
    @endif

    @if(config('strategy_room.enabled'))
        <div style="margin-top: 12px; color: var(--ds-text-muted); font-size: .78rem;">
            <i class="fas fa-user-shield"></i> Para a IA vão só o código {{ $beneficiary->codigo }}, a faixa etária e as datas, tipificações e encaminhamentos dos atendimentos. Nome, documentos, endereço e o texto das evoluções não saem do Vivensi.
        </div>
    @endif
</div>

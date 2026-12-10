@extends('layouts.app')
@section('title', 'Campanhas de E-mail')

@section('content')
<div class="header-page" style="margin-bottom: 32px;">
    <div style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:16px;">
        <div>
            <div style="display:flex; align-items:center; gap:10px; margin-bottom:8px;">
                <span style="background:#6366f1; width:12px; height:3px; border-radius:2px;"></span>
                <h6 style="color:#6366f1; font-weight:800; text-transform:uppercase; margin:0; letter-spacing:2px; font-size:0.7rem;">E-mail Marketing</h6>
            </div>
            <h2 style="margin:0; color:#1e293b; font-weight:900; font-size:2.2rem; letter-spacing:-1px;">Campanhas</h2>
            <p style="color:#64748b; margin:6px 0 0; font-size:1rem;">Disparos em massa com métricas de entregabilidade via Brevo.</p>
        </div>
        <a href="{{ route('admin.email_campaigns.create') }}"
           style="display:inline-flex; align-items:center; gap:8px; background:#6366f1; color:white; padding:14px 24px; border-radius:14px; font-weight:800; font-size:0.9rem; text-decoration:none;">
            <i class="fas fa-plus"></i> Nova Campanha
        </a>
    </div>
</div>

@if(session('success'))
    <div style="background:#ecfdf5; color:#065f46; padding:16px 20px; border-radius:12px; margin-bottom:24px; border:1px solid #a7f3d0; font-weight:700; display:flex; align-items:center; gap:10px;">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
@endif
@if(session('error'))
    <div style="background:#fef2f2; color:#991b1b; padding:16px 20px; border-radius:12px; margin-bottom:24px; border:1px solid #fca5a5; font-weight:700; display:flex; align-items:center; gap:10px;">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
@endif

@php
    $filtroAtivo = ($org ?? 0) > 0 || in_array($origem ?? null, ['vivensi', 'clientes'], true);
    $chip = fn ($on) => 'padding:8px 16px; border-radius:999px; font-weight:800; font-size:0.8rem; text-decoration:none; border:1px solid ' . ($on ? '#6366f1; background:#6366f1; color:#fff;' : '#e2e8f0; background:#fff; color:#475569;');
@endphp
<form method="GET" action="{{ route('admin.email_campaigns.index') }}" class="ec-filtro" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:18px;">
    <span style="font-size:0.75rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:1px; margin-right:4px;">Mostrar</span>
    <a href="{{ route('admin.email_campaigns.index') }}" style="{{ $chip(!$filtroAtivo) }}">Todas</a>
    <a href="{{ route('admin.email_campaigns.index', ['origem' => 'vivensi']) }}" style="{{ $chip(($origem ?? null) === 'vivensi' && !($org ?? 0)) }}">Vivensi</a>
    <a href="{{ route('admin.email_campaigns.index', ['origem' => 'clientes']) }}" style="{{ $chip(($origem ?? null) === 'clientes' && !($org ?? 0)) }}">Clientes</a>
    @if(isset($orgs) && $orgs->isNotEmpty())
        <label for="ec-org" class="visually-hidden">Organização</label>
        <select id="ec-org" name="org" onchange="this.form.submit()" style="padding:8px 12px; border-radius:999px; border:1px solid {{ ($org ?? 0) ? '#6366f1' : '#e2e8f0' }}; font-weight:700; font-size:0.8rem; color:#475569; background:#fff; max-width:260px;">
            <option value="">Uma organização...</option>
            @foreach($orgs as $o)
                <option value="{{ $o->id }}" @selected(($org ?? 0) === (int) $o->id)>{{ $o->name }}</option>
            @endforeach
        </select>
        <noscript><button type="submit">Filtrar</button></noscript>
    @endif
</form>

<div class="vivensi-card" style="border-radius:20px; overflow:hidden; border:1px solid #f1f5f9;">
    @if($campaigns->isEmpty() && $filtroAtivo)
        <div style="text-align:center; padding:60px 20px; color:#94a3b8;">
            <i class="fas fa-filter" style="font-size:2.4rem; margin-bottom:14px; display:block; opacity:0.3;"></i>
            <p style="font-weight:700; font-size:1rem; margin:0;">Nenhuma campanha neste filtro.</p>
        </div>
    @elseif($campaigns->isEmpty())
        <div style="text-align:center; padding:80px 20px; color:#94a3b8;">
            <i class="fas fa-envelope-open" style="font-size:3rem; margin-bottom:16px; display:block; opacity:0.3;"></i>
            <p style="font-weight:700; font-size:1rem; margin:0 0 16px;">Nenhuma campanha criada ainda.</p>
            <a href="{{ route('admin.email_campaigns.create') }}"
               style="background:#6366f1; color:white; padding:12px 24px; border-radius:12px; font-weight:700; text-decoration:none; font-size:0.9rem;">
                Criar primeira campanha
            </a>
        </div>
    @else
        <table style="width:100%; border-collapse:collapse;">
            <thead>
                <tr style="background:#f8fafc; border-bottom:1px solid #e2e8f0;">
                    <th style="padding:14px 20px; text-align:left; font-size:0.75rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:1px;">Campanha</th>
                    <th style="padding:14px 20px; text-align:left; font-size:0.75rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:1px;">Organização</th>
                    <th style="padding:14px 20px; text-align:left; font-size:0.75rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:1px;">Público</th>
                    <th style="padding:14px 20px; text-align:center; font-size:0.75rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:1px;">Destinatários</th>
                    <th style="padding:14px 20px; text-align:center; font-size:0.75rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:1px;">Abertura</th>
                    <th style="padding:14px 20px; text-align:center; font-size:0.75rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:1px;">Cliques</th>
                    <th style="padding:14px 20px; text-align:center; font-size:0.75rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:1px;">Status</th>
                    <th style="padding:14px 20px; text-align:right; font-size:0.75rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:1px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($campaigns as $c)
                @php
                    $statusConfig = [
                        'draft'    => ['bg'=>'#f1f5f9','color'=>'#64748b','label'=>'Rascunho','icon'=>'fa-pen'],
                        'sending'  => ['bg'=>'#fffbeb','color'=>'#d97706','label'=>'Enviando','icon'=>'fa-spinner fa-spin'],
                        'sent'     => ['bg'=>'#ecfdf5','color'=>'#059669','label'=>'Enviada','icon'=>'fa-check'],
                        'error'    => ['bg'=>'#fef2f2','color'=>'#dc2626','label'=>'Erro','icon'=>'fa-circle-exclamation'],
                        'scheduled'=> ['bg'=>'#eff6ff','color'=>'#3b82f6','label'=>'Agendada','icon'=>'fa-clock'],
                        'paused'   => ['bg'=>'#fffbeb','color'=>'#b45309','label'=>'Pausada','icon'=>'fa-pause'],
                    ];
                    $sc = $statusConfig[$c->status] ?? $statusConfig['draft'];
                    $own = $c->tenant_id === null || (int) $c->tenant_id === (int) ($ownTenantId ?? 0);
                @endphp
                <tr style="border-bottom:1px solid #f1f5f9;" onmouseover="this.style.background='#fafafa'" onmouseout="this.style.background=''">
                    <td style="padding:16px 20px;">
                        <div style="font-weight:800; color:#1e293b; font-size:0.9rem; margin-bottom:3px;">
                            {{ $c->name }}
                            @if($c->usesOwnDelivery())
                                <span style="display:inline-block; background:#eef2ff; color:#4f46e5; font-size:0.62rem; font-weight:800; padding:2px 7px; border-radius:6px; margin-left:4px; vertical-align:middle;">SES</span>
                            @endif
                        </div>
                        <div style="color:#64748b; font-size:0.78rem;">{{ Str::limit($c->subject, 50) }}</div>
                        <div style="color:#94a3b8; font-size:0.72rem; margin-top:2px;">
                            {{ $c->created_at->format('d/m/Y') }}
                            @if($c->sent_at) · Enviada {{ $c->sent_at->format('d/m H:i') }} @endif
                        </div>
                    </td>
                    <td style="padding:16px 20px;">
                        @if($own)
                            <span style="display:inline-block; background:#eef2ff; color:#4f46e5; font-size:0.72rem; font-weight:800; padding:4px 10px; border-radius:20px;">Vivensi</span>
                        @else
                            <a href="{{ route('admin.email_campaigns.index', ['org' => $c->tenant_id]) }}" title="Ver só as campanhas desta organização"
                               style="font-size:0.8rem; color:#0f766e; font-weight:800; text-decoration:none;">{{ optional($c->tenant)->name ?? ('Organização #' . $c->tenant_id) }}</a>
                            <div style="color:#94a3b8; font-size:0.68rem; margin-top:2px;"><i class="fas fa-lock" style="font-size:0.6rem;"></i> Só consulta</div>
                        @endif
                    </td>
                    <td style="padding:16px 20px;">
                        <span style="font-size:0.78rem; color:#475569; font-weight:600;">{{ $c->audienceLabel() }}</span>
                    </td>
                    <td style="padding:16px 20px; text-align:center;">
                        <span style="font-weight:800; color:#1e293b; font-size:0.95rem;">{{ $c->recipient_count ?: '—' }}</span>
                    </td>
                    <td style="padding:16px 20px; text-align:center;">
                        @if($c->openRate() !== null)
                            <span style="font-weight:800; color:#059669; font-size:0.95rem;">{{ $c->openRate() }}%</span>
                            <div style="color:#94a3b8; font-size:0.7rem;">{{ number_format($c->stat_opens) }} aberturas</div>
                        @else
                            <span style="color:#cbd5e1;">—</span>
                        @endif
                    </td>
                    <td style="padding:16px 20px; text-align:center;">
                        @if($c->clickRate() !== null)
                            <span style="font-weight:800; color:#3b82f6; font-size:0.95rem;">{{ $c->clickRate() }}%</span>
                            <div style="color:#94a3b8; font-size:0.7rem;">{{ number_format($c->stat_clicks) }} cliques</div>
                        @else
                            <span style="color:#cbd5e1;">—</span>
                        @endif
                    </td>
                    <td style="padding:16px 20px; text-align:center;">
                        <span style="background:{{ $sc['bg'] }}; color:{{ $sc['color'] }}; font-weight:800; font-size:0.72rem; padding:5px 12px; border-radius:20px; white-space:nowrap;">
                            <i class="fas {{ $sc['icon'] }} me-1"></i>{{ $sc['label'] }}
                        </span>
                    </td>
                    <td style="padding:16px 20px; text-align:right;">
                        <div style="display:flex; gap:6px; justify-content:flex-end; align-items:center;">
                            <a href="{{ route('admin.email_campaigns.show', $c) }}"
                               style="padding:7px 12px; border-radius:8px; background:#f1f5f9; color:#475569; font-size:0.78rem; font-weight:700; text-decoration:none;">
                                <i class="fas fa-eye"></i>
                            </a>
                            @if($c->status === 'draft' && $own)
                                <form id="formEnviar{{ $c->id }}" action="{{ route('admin.email_campaigns.send', $c) }}" method="POST">
                                    @csrf
                                    <button type="button"
                                            onclick="abrirModalDisparar({{ $c->id }}, '{{ addslashes($c->name) }}', '{{ $c->audienceLabel() }}', {{ $c->recipient_count ?: 'null' }})"
                                            style="padding:7px 14px; border-radius:8px; background:#6366f1; color:white; font-size:0.78rem; font-weight:800; border:none; cursor:pointer;">
                                        <i class="fas fa-paper-plane me-1"></i>Disparar
                                    </button>
                                </form>
                                <form id="formExcluir{{ $c->id }}" action="{{ route('admin.email_campaigns.destroy', $c) }}" method="POST">
                                    @csrf @method('DELETE')
                                    <button type="button"
                                            onclick="abrirModalExcluir({{ $c->id }}, '{{ addslashes($c->name) }}')"
                                            style="padding:7px 10px; border-radius:8px; background:#fef2f2; color:#dc2626; font-size:0.78rem; border:none; cursor:pointer;">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            @endif
                            @if($c->status === 'sent')
                                <form action="{{ route('admin.email_campaigns.stats', $c) }}" method="POST">
                                    @csrf
                                    <button type="submit"
                                            style="padding:7px 12px; border-radius:8px; background:#eff6ff; color:#3b82f6; font-size:0.78rem; font-weight:700; border:none; cursor:pointer;">
                                        <i class="fas fa-arrow-rotate-right me-1"></i>Métricas
                                    </button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @if($campaigns->hasPages())
            <div style="padding:20px 24px; border-top:1px solid #f1f5f9;">
                {{ $campaigns->links() }}
            </div>
        @endif
    @endif
</div>
{{-- Modal: Confirmar disparo --}}
<div id="modalDisparar" style="display:none; position:fixed; inset:0; z-index:9999; align-items:center; justify-content:center;">
    <div onclick="fecharModalDisparar()" style="position:absolute; inset:0; background:rgba(15,23,42,0.55); backdrop-filter:blur(4px);"></div>
    <div style="position:relative; background:#fff; border-radius:24px; padding:40px; max-width:460px; width:90%; box-shadow:0 25px 50px rgba(0,0,0,0.15); border:1px solid #e2e8f0;">
        <div style="width:64px; height:64px; background:#fef3c7; border-radius:18px; display:flex; align-items:center; justify-content:center; margin:0 auto 24px; font-size:1.6rem;">
            <i class="fas fa-paper-plane" style="color:#d97706;"></i>
        </div>
        <h3 style="text-align:center; margin:0 0 8px; font-size:1.25rem; font-weight:900; color:#0f172a;">Confirmar disparo</h3>
        <p style="text-align:center; color:#64748b; font-size:0.88rem; margin:0 0 28px; line-height:1.6;">
            Esta ação é <strong>irreversível</strong>. O e-mail será enviado imediatamente a todos os destinatários.
        </p>
        <div style="background:#f8fafc; border-radius:14px; padding:16px 20px; margin-bottom:28px; border:1px solid #e2e8f0;">
            <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid #f1f5f9; font-size:0.83rem;">
                <span style="color:#64748b; font-weight:600;">Campanha</span>
                <span id="dNome" style="color:#1e293b; font-weight:800; text-align:right; max-width:60%;"></span>
            </div>
            <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid #f1f5f9; font-size:0.83rem;">
                <span style="color:#64748b; font-weight:600;">Público</span>
                <span id="dPublico" style="color:#1e293b; font-weight:800;"></span>
            </div>
            <div style="display:flex; justify-content:space-between; padding:6px 0; font-size:0.83rem;">
                <span style="color:#64748b; font-weight:600;">Destinatários est.</span>
                <span id="dDestinatarios" style="color:#6366f1; font-weight:800;"></span>
            </div>
        </div>
        <div style="display:flex; gap:12px;">
            <button onclick="fecharModalDisparar()"
                    style="flex:1; padding:14px; border:2px solid #e2e8f0; border-radius:12px; background:white; color:#64748b; font-weight:800; font-size:0.9rem; cursor:pointer;">
                Cancelar
            </button>
            <button id="btnConfirmarDisparar" onclick="confirmarDisparar()"
                    style="flex:1; padding:14px; border:none; border-radius:12px; background:#6366f1; color:white; font-weight:800; font-size:0.9rem; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:8px;">
                <i class="fas fa-paper-plane"></i> Disparar agora
            </button>
        </div>
    </div>
</div>

{{-- Modal: Confirmar exclusão --}}
<div id="modalExcluir" style="display:none; position:fixed; inset:0; z-index:9999; align-items:center; justify-content:center;">
    <div onclick="fecharModalExcluir()" style="position:absolute; inset:0; background:rgba(15,23,42,0.55); backdrop-filter:blur(4px);"></div>
    <div style="position:relative; background:#fff; border-radius:24px; padding:40px; max-width:420px; width:90%; box-shadow:0 25px 50px rgba(0,0,0,0.15); border:1px solid #e2e8f0;">
        <div style="width:64px; height:64px; background:#fef2f2; border-radius:18px; display:flex; align-items:center; justify-content:center; margin:0 auto 24px; font-size:1.6rem;">
            <i class="fas fa-trash" style="color:#dc2626;"></i>
        </div>
        <h3 style="text-align:center; margin:0 0 8px; font-size:1.2rem; font-weight:900; color:#0f172a;">Excluir campanha?</h3>
        <p style="text-align:center; color:#64748b; font-size:0.88rem; margin:0 0 6px;">
            A campanha <strong id="eNome" style="color:#1e293b;"></strong> será removida permanentemente.
        </p>
        <p style="text-align:center; color:#94a3b8; font-size:0.8rem; margin:0 0 28px;">Esta ação não pode ser desfeita.</p>
        <div style="display:flex; gap:12px;">
            <button onclick="fecharModalExcluir()"
                    style="flex:1; padding:14px; border:2px solid #e2e8f0; border-radius:12px; background:white; color:#64748b; font-weight:800; font-size:0.9rem; cursor:pointer;">
                Cancelar
            </button>
            <button id="btnConfirmarExcluir" onclick="confirmarExcluir()"
                    style="flex:1; padding:14px; border:none; border-radius:12px; background:#dc2626; color:white; font-weight:800; font-size:0.9rem; cursor:pointer;">
                <i class="fas fa-trash me-1"></i> Excluir
            </button>
        </div>
    </div>
</div>

<script>
let _formDisparar = null;
let _formExcluir  = null;

function abrirModalDisparar(id, nome, publico, destinatarios) {
    _formDisparar = document.getElementById('formEnviar' + id);
    document.getElementById('dNome').textContent        = nome;
    document.getElementById('dPublico').textContent     = publico;
    document.getElementById('dDestinatarios').textContent = destinatarios ? destinatarios.toLocaleString('pt-BR') + ' contatos' : 'a calcular no envio';
    const btn = document.getElementById('btnConfirmarDisparar');
    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-paper-plane"></i> Disparar agora';
    document.getElementById('modalDisparar').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function fecharModalDisparar() {
    document.getElementById('modalDisparar').style.display = 'none';
    document.body.style.overflow = '';
}
function confirmarDisparar() {
    const btn = document.getElementById('btnConfirmarDisparar');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Enviando...';
    _formDisparar.submit();
}

function abrirModalExcluir(id, nome) {
    _formExcluir = document.getElementById('formExcluir' + id);
    document.getElementById('eNome').textContent = nome;
    document.getElementById('modalExcluir').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function fecharModalExcluir() {
    document.getElementById('modalExcluir').style.display = 'none';
    document.body.style.overflow = '';
}
function confirmarExcluir() {
    const btn = document.getElementById('btnConfirmarExcluir');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Excluindo...';
    _formExcluir.submit();
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { fecharModalDisparar(); fecharModalExcluir(); }
});
</script>
@endsection

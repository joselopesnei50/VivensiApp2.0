@extends('layouts.app')

@section('content')
<div class="header-page" style="margin-bottom: 30px;">
    <div>
        <h6 style="color: #6366f1; font-weight: 700; text-transform: uppercase; margin: 0 0 5px 0; letter-spacing: 1px;">Auditoria de Comunicação</h6>
        <h2 style="margin: 0; color: #111827; font-weight: 800; font-size: 2rem;">Logs de E-mail</h2>
        <p style="color: #6b7280; margin: 5px 0 0 0;">Histórico completo de disparos e entregabilidade.</p>
    </div>
</div>

@php
    $tipo = $tipo ?? 'automaticos';
    $aba = fn ($on) => 'padding:9px 16px; border-radius:10px; font-weight:800; font-size:0.85rem; text-decoration:none; ' . ($on ? 'background:#6366f1; color:#fff;' : 'background:#fff; color:#475569; border:1px solid #e2e8f0;');
@endphp
<nav aria-label="Tipo de e-mail" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
    <a href="{{ route('admin.email_logs') }}" style="{{ $aba($tipo === 'automaticos') }}" @if($tipo === 'automaticos') aria-current="page" @endif>
        <i class="fas fa-robot me-1"></i> E-mails automáticos
    </a>
    <a href="{{ route('admin.email_logs', ['tipo' => 'campanhas']) }}" style="{{ $aba($tipo === 'campanhas') }}" @if($tipo === 'campanhas') aria-current="page" @endif>
        <i class="fas fa-bullhorn me-1"></i> Campanhas (todas as organizações)
    </a>
</nav>

@if($tipo === 'campanhas')
<div class="vivensi-card" style="padding: 0; overflow: hidden;">
    <div style="padding: 20px 25px; border-bottom: 1px solid #f1f5f9; background: #f8fafc;">
        <h4 style="margin: 0; font-size: 1rem; color: #334155;">Campanhas de e-mail disparadas</h4>
        <p style="margin: 4px 0 0; font-size: 0.82rem; color: #64748b;">Das campanhas dos clientes, a Vivensi vê só o operacional: organização, data, quantidade e status. Nome, assunto, conteúdo e destinatários são da organização.</p>
    </div>
    <div class="table-responsive">
        <table class="table" style="width: 100%; border-collapse: collapse; margin-bottom: 0;">
            <thead style="background: white; border-bottom: 1px solid #e2e8f0;">
                <tr>
                    <th style="padding: 15px 25px; text-align: left; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Data/Hora</th>
                    <th style="padding: 15px 25px; text-align: left; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Organização</th>
                    <th style="padding: 15px 25px; text-align: left; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Campanha / Assunto</th>
                    <th style="padding: 15px 25px; text-align: center; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Destinatários</th>
                    <th style="padding: 15px 25px; text-align: center; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Status</th>
                    <th style="padding: 15px 25px; text-align: right; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @forelse($campaigns as $c)
                @php
                    $own = $c->tenant_id === null || (int) $c->tenant_id === (int) ($ownTenantId ?? 0);
                    $st = [
                        'sending' => ['#fffbeb', '#d97706', 'ENVIANDO'],
                        'sent'    => ['#f0fdf4', '#16a34a', 'ENVIADA'],
                        'paused'  => ['#fffbeb', '#b45309', 'PAUSADA'],
                        'error'   => ['#fef2f2', '#dc2626', 'ERRO'],
                        'scheduled' => ['#eff6ff', '#3b82f6', 'AGENDADA'],
                    ][$c->status] ?? ['#f1f5f9', '#64748b', mb_strtoupper((string) $c->status)];
                    $quando = $c->sent_at ?? $c->updated_at;
                @endphp
                <tr style="border-bottom: 1px solid #f1f5f9;">
                    <td style="padding: 15px 25px; color: #64748b; font-size: 0.85rem; white-space: nowrap;">{{ $quando ? $quando->format('d/m/Y H:i') : '—' }}</td>
                    <td style="padding: 15px 25px;">
                        <span style="background: {{ $own ? '#eef2ff' : '#e0f2fe' }}; color: {{ $own ? '#4f46e5' : '#0284c7' }}; padding: 3px 10px; border-radius: 12px; font-size: 0.75rem; font-weight: 600;">
                            {{ $own ? 'Vivensi' : (optional($c->tenant)->name ?? ('Organização #' . $c->tenant_id)) }}
                        </span>
                    </td>
                    <td style="padding: 15px 25px;">
                        @if($own)
                            <a href="{{ route('admin.email_campaigns.show', $c) }}" style="color: #1e293b; font-weight: 700; font-size: 0.9rem; text-decoration: none;">{{ $c->name }}</a>
                            <div style="color: #64748b; font-size: 0.8rem;">{{ \Illuminate\Support\Str::limit($c->subject, 70) }}</div>
                        @else
                            <span style="color: #94a3b8; font-size: 0.82rem;"><i class="fas fa-lock me-1"></i> Conteúdo da organização</span>
                        @endif
                    </td>
                    <td style="padding: 15px 25px; text-align: center; color: #1e293b; font-weight: 700;">{{ $c->recipient_count ? number_format($c->recipient_count, 0, ',', '.') : '—' }}</td>
                    <td style="padding: 15px 25px; text-align: center;">
                        <span style="background: {{ $st[0] }}; color: {{ $st[1] }}; padding: 4px 12px; border-radius: 8px; font-size: 0.75rem; font-weight: 700;">{{ $st[2] }}</span>
                    </td>
                    <td style="padding: 15px 25px; text-align: right; white-space: nowrap;">
                        @if(!$own && $c->usesOwnDelivery() && $c->status === 'sending')
                            <form method="POST" action="{{ route('admin.email_campaigns.pause', $c) }}" style="margin:0;"
                                  onsubmit="return confirm('Pausar o envio desta campanha do cliente? Use só em emergência (spam, abuso ou erro grave). A ação fica registrada no log do admin.');">
                                @csrf
                                <button type="submit" style="padding: 6px 12px; border-radius: 8px; border: none; background: #fffbeb; color: #b45309; font-size: 0.75rem; font-weight: 700; cursor: pointer;">
                                    <i class="fas fa-pause me-1"></i> Pausa de emergência
                                </button>
                            </form>
                        @elseif(!$own && $c->usesOwnDelivery() && $c->status === 'paused')
                            <form method="POST" action="{{ route('admin.email_campaigns.resume', $c) }}" style="margin:0;"
                                  onsubmit="return confirm('Retomar o envio desta campanha do cliente? A ação fica registrada no log do admin.');">
                                @csrf
                                <button type="submit" style="padding: 6px 12px; border-radius: 8px; border: none; background: #eef2ff; color: #4f46e5; font-size: 0.75rem; font-weight: 700; cursor: pointer;">
                                    <i class="fas fa-play me-1"></i> Retomar
                                </button>
                            </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="padding: 40px; text-align: center; color: #94a3b8;">Nenhuma campanha disparada ainda.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($campaigns->hasPages())
    <div style="padding: 20px; border-top: 1px solid #f1f5f9;">
        {{ $campaigns->links() }}
    </div>
    @endif
</div>
@else
<div class="vivensi-card" style="padding: 0; overflow: hidden;">
    <div style="padding: 20px 25px; border-bottom: 1px solid #f1f5f9; background: #f8fafc;">
        <h4 style="margin: 0; font-size: 1rem; color: #334155;">Monitoramento de Disparos</h4>
        <p style="margin: 4px 0 0; font-size: 0.82rem; color: #64748b;">E-mails automáticos do sistema, um por destinatário (relatórios, avisos, convites).</p>
    </div>
    
    <div class="table-responsive">
        <table class="table" style="width: 100%; border-collapse: collapse; margin-bottom: 0;">
            <thead style="background: white; border-bottom: 1px solid #e2e8f0;">
                <tr>
                    <th style="padding: 15px 25px; text-align: left; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Data/Hora</th>
                    <th style="padding: 15px 25px; text-align: left; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Organização</th>
                    <th style="padding: 15px 25px; text-align: left; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Destinatário</th>
                    <th style="padding: 15px 25px; text-align: left; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Assunto</th>
                    <th style="padding: 15px 25px; text-align: center; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Status</th>
                    <th style="padding: 15px 25px; text-align: right; font-size: 0.8rem; color: #64748b; font-weight: 700; text-transform: uppercase;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                <tr style="border-bottom: 1px solid #f1f5f9;">
                    <td style="padding: 15px 25px; color: #64748b; font-size: 0.85rem;">
                        {{ \Carbon\Carbon::parse($log->created_at)->format('d/m/Y H:i') }}
                    </td>
                    <td style="padding: 15px 25px;">
                        <span style="background: #e0f2fe; color: #0284c7; padding: 3px 10px; border-radius: 12px; font-size: 0.75rem; font-weight: 600;">
                            {{ $log->tenant_name ?? 'Sistema' }}
                        </span>
                    </td>
                    <td style="padding: 15px 25px; color: #1e293b; font-weight: 600; font-size: 0.9rem;">
                        {{ $log->to_email }}
                    </td>
                    <td style="padding: 15px 25px; color: #64748b; font-size: 0.85rem;">
                        {{ $log->subject }}
                    </td>
                    <td style="padding: 15px 25px; text-align: center;">
                        @if($log->status === 'sent')
                            <span style="background: #f0fdf4; color: #16a34a; padding: 4px 12px; border-radius: 8px; font-size: 0.75rem; font-weight: 700;">
                                <i class="fas fa-check-circle me-1"></i> ENVIADO
                            </span>
                        @else
                            <span style="background: #fef2f2; color: #dc2626; padding: 4px 12px; border-radius: 8px; font-size: 0.75rem; font-weight: 700;">
                                <i class="fas fa-times-circle me-1"></i> FALHOU
                            </span>
                        @endif
                    </td>
                    <td style="padding: 15px 25px; text-align: right;">
                        @if($log->response)
                        <button class="btn-view-response btn-outline" data-response="{{ json_encode($log->response) }}" style="padding: 6px 12px; border-radius: 6px; font-size: 0.75rem;">
                            Ver Resposta
                        </button>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="padding: 40px; text-align: center; color: #94a3b8;">
                        Nenhum registro de e-mail encontrado.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($logs->hasPages())
    <div style="padding: 20px; border-top: 1px solid #f1f5f9;">
        {{ $logs->links() }}
    </div>
    @endif
</div>
@endif

<!-- Modal com Design Premium -->
<div class="modal fade" id="responseModal" role="dialog" aria-modal="true" aria-labelledby="responseModalLabel" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header border-0 bg-light p-4">
                <h5 class="modal-title font-weight-bold" id="responseModalLabel" style="color: #1e293b;">Resposta da API Brevo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div style="background: #1e293b; color: #f8fafc; padding: 20px; border-radius: 12px; font-family: 'Courier New', monospace; font-size: 0.85rem; max-height: 400px; overflow-y: auto;">
                    <pre id="responseBody" style="margin: 0; white-space: pre-wrap; word-break: break-all; color: inherit;"></pre>
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <button type="button" class="btn-premium" data-bs-dismiss="modal" style="background: #6366f1;">Fechar</button>
            </div>
        </div>
    </div>
</div>

<script>
    function viewResponse(response) {
        try {
            const formatted = JSON.stringify(JSON.parse(response), null, 4);
            document.getElementById('responseBody').innerText = formatted;
        } catch (e) {
            document.getElementById('responseBody').innerText = response;
        }
        const myModal = new bootstrap.Modal(document.getElementById('responseModal'));
        myModal.show();
    }
    document.querySelectorAll('.btn-view-response').forEach(function(btn) {
        btn.addEventListener('click', function() {
            viewResponse(this.getAttribute('data-response'));
        });
    });
</script>
@endsection

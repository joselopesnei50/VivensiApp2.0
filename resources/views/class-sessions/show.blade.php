@extends('layouts.app')

@section('content')
<div data-theme-scope>
@php
    $basePath = rtrim(request()->getBaseUrl(), '/');
    $canWrite = in_array(auth()->user()->role, ['manager','super_admin','ngo']);
@endphp

<div style="margin-bottom:30px;">
    <div style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:15px;">
        <div>
            <div style="display:flex; align-items:center; gap:10px; margin-bottom:8px;">
                <span style="background: var(--primary-color); width:12px; height:3px; border-radius:2px;"></span>
                <h6 style="color: var(--primary-color); font-weight:800; text-transform:uppercase; margin:0; letter-spacing:2px; font-size:0.7rem;">{{ $project->name }}</h6>
            </div>
            <h2 style="margin:0; color: var(--ds-text); font-weight:900; font-size:2rem; letter-spacing:-1px;">{{ $session->title }}</h2>
            <p style="color: var(--ds-text-muted); margin:6px 0 0 0;">
                {{ $session->date->format('d/m/Y') }}
                @if($session->start_time) — {{ substr($session->start_time,0,5) }}@endif
                @if($session->end_time) até {{ substr($session->end_time,0,5) }}@endif
                &nbsp;·&nbsp;Modo: <strong>{{ ucfirst($session->mode) }}</strong>
            </p>
        </div>
        <a href="{{ $basePath . '/projects/' . $project->id . '/class-sessions' }}" class="btn-ds btn-ds-ghost" style="text-decoration:none; font-weight:700;">
            <i class="fas fa-arrow-left me-2"></i> Voltar
        </a>
    </div>
</div>

@if(session('success'))
    <div style="background:#ecfdf5; color:#065f46; padding:14px 18px; border-radius:12px; margin-bottom:20px; border:1px solid #a7f3d0; font-weight:600;">
        {{ session('success') }}
    </div>
@endif

{{-- Painel de Link Publico (Fase 3) --}}
@if($canWrite)
    @php
        $hasToken = !empty($session->public_token_bidx);
        $publicUrl = $hasToken ? url('/chamada/' . $session->public_token) : null;
        $isExpired = $hasToken && $session->public_enabled_until && $session->public_enabled_until->isPast();
    @endphp
    <div class="vivensi-card" style="background: var(--ds-surface); padding:22px 26px; border-radius:18px; box-shadow:0 8px 24px rgba(0,0,0,0.03); margin-bottom:24px; border:1px solid #eef2ff;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px;">
            <div>
                <h4 style="margin:0 0 6px; color: var(--ds-text); font-weight:900; font-size:1.05rem;">
                    <i class="fas fa-link" style="color: var(--vv-link);"></i>&nbsp; Link Público de Chamada
                </h4>
                <p style="margin:0; color: var(--ds-text-muted); font-size:0.85rem;">
                    Alunos marcam presença pelo celular. Modo <strong>{{ ucfirst($session->mode) }}</strong>{{ $session->mode === 'aberta' ? ' — permite autocadastro.' : ' — só matriculados ativos.' }}
                </p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <form method="POST" action="{{ $basePath . '/projects/' . $project->id . '/class-sessions/' . $session->id . '/token/generate' }}" style="margin:0;">
                    @csrf
                    <button type="submit" class="btn-ds btn-ds-primary" style="font-weight:800; font-size:0.85rem;">
                        <i class="fas fa-{{ $hasToken ? 'sync-alt' : 'plus' }}"></i>&nbsp; {{ $hasToken ? 'Regerar' : 'Gerar Link' }}
                    </button>
                </form>
                @if($hasToken)
                    <form method="POST" action="{{ $basePath . '/projects/' . $project->id . '/class-sessions/' . $session->id . '/token/revoke' }}" style="margin:0;" onsubmit="return confirm('Revogar o link público? Novos check-ins serão bloqueados.');">
                        @csrf
                        <button type="submit" class="btn-ds btn-ds-ghost" style="font-weight:700; font-size:0.85rem; color:#dc2626;">
                            <i class="fas fa-ban"></i>&nbsp; Revogar
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if($hasToken)
            <div style="margin-top:16px; padding:14px 16px; background: var(--vv-surface-soft); border-radius:12px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <input type="text" readonly value="{{ $publicUrl }}"
                       id="public-url"
                       style="flex:1; min-width:250px; padding:10px 14px; border: 1px solid var(--ds-border); border-radius:8px; background: var(--ds-surface); font-family:monospace; font-size:0.85rem;">
                <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('public-url').value); this.innerText='Copiado!';"
                        class="btn-ds btn-ds-ghost" style="font-size:0.8rem; font-weight:700;">
                    <i class="fas fa-copy"></i>&nbsp; Copiar
                </button>
            </div>
            @unless($isExpired)
                {{-- QR da chamada: os alunos apontam a câmera do celular e marcam presença --}}
                <div style="margin-top:12px; display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="button" id="qr-abrir" class="btn-ds btn-ds-primary" style="font-weight:800; font-size:0.9rem;">
                        <i class="fas fa-qrcode"></i>&nbsp; Mostrar QR na tela
                    </button>
                    <button type="button" id="qr-baixar" class="btn-ds btn-ds-ghost" style="font-weight:700; font-size:0.85rem;">
                        <i class="fas fa-download"></i>&nbsp; Baixar QR para imprimir
                    </button>
                </div>
            @endunless
            <div style="margin-top:10px; font-size:0.8rem; color:{{ $isExpired ? '#b91c1c' : '#64748b' }};">
                @if($isExpired)
                    <i class="fas fa-exclamation-triangle"></i>&nbsp; Expirou em {{ $session->public_enabled_until->format('d/m/Y H:i') }} — clique em "Regerar" para novo link.
                @else
                    <i class="fas fa-clock"></i>&nbsp; Ativo até {{ $session->public_enabled_until->format('d/m/Y H:i') }}.
                @endif
            </div>
        @endif
    </div>
    @if($hasToken && !$isExpired)
    <div id="qr-tela" hidden role="dialog" aria-modal="true" aria-label="QR da chamada"
         style="position:fixed; inset:0; z-index:10070; background:#fff; color:#0f172a; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:14px; padding:24px; text-align:center;">
        <button type="button" id="qr-fechar" style="position:absolute; top:16px; right:16px; border:0; background:#f1f5f9; color:#334155; font-weight:800; border-radius:12px; padding:10px 16px; font-size:.95rem;">
            <i class="fas fa-times"></i>&nbsp; Fechar
        </button>
        <div style="font-size:.85rem; font-weight:800; letter-spacing:3px; text-transform:uppercase; color:#4f46e5;">{{ $project->name }}</div>
        <div style="font-size:clamp(1.4rem, 3.4vw, 2.4rem); font-weight:900; line-height:1.15; max-width:900px;">{{ $session->title }}</div>
        <div style="color:#64748b; font-weight:600;">{{ $session->date->format('d/m/Y') }}@if($session->start_time) · {{ substr($session->start_time,0,5) }}@endif</div>
        <div id="qr-box" style="background:#fff; padding:14px; border-radius:24px; border:3px solid #e2e8f0; line-height:0;"></div>
        <div style="font-size:clamp(1.05rem, 2.2vw, 1.5rem); font-weight:700; max-width:720px;">Aponte a câmera do celular para o código e marque sua presença</div>
        <div style="display:inline-flex; align-items:center; gap:10px; background:#ecfdf5; color:#065f46; border-radius:999px; padding:10px 22px; font-weight:800; font-size:1.15rem;">
            <i class="fas fa-user-check"></i>
            <span><span id="qr-n">0</span><span id="qr-total"></span> presenças</span>
        </div>
    </div>
    <script src="{{ asset('js/vendor/qrcode-1.4.4.min.js') }}"></script>
    <script>
    (function () {
        var URL_CHAMADA = @json($publicUrl);
        var URL_CONTA = @json($basePath . '/projects/' . $project->id . '/class-sessions/' . $session->id . '/presencas');
        var TITULO = @json($session->title), PROJETO = @json($project->name), DATA = @json($session->date->format('d/m/Y'));
        var tela = document.getElementById('qr-tela'), box = document.getElementById('qr-box');
        var timer = null, lock = null;

        function lado() { return Math.max(200, Math.min(window.innerWidth * 0.78, window.innerHeight * 0.52, 640)); }
        function desenha() {
            box.innerHTML = '';
            var c = document.createElement('canvas'); box.appendChild(c);
            QRCode.toCanvas(c, URL_CHAMADA, { width: Math.round(lado()), margin: 1, errorCorrectionLevel: 'M' }, function () {});
        }
        function conta() {
            fetch(URL_CONTA, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) return;
                    document.getElementById('qr-n').textContent = d.presentes;
                    document.getElementById('qr-total').textContent = d.total ? ' de ' + d.total : '';
                }).catch(function () {});
        }
        function abrir() {
            tela.hidden = false; document.body.style.overflow = 'hidden';
            desenha(); conta(); timer = setInterval(conta, 4000);
            try { if (tela.requestFullscreen) tela.requestFullscreen().catch(function () {}); } catch (e) {}
            try { if (navigator.wakeLock) navigator.wakeLock.request('screen').then(function (l) { lock = l; }).catch(function () {}); } catch (e) {}
        }
        function fechar() {
            tela.hidden = true; document.body.style.overflow = '';
            clearInterval(timer); timer = null;
            try { if (document.fullscreenElement) document.exitFullscreen(); } catch (e) {}
            try { if (lock) { lock.release(); lock = null; } } catch (e) {}
        }
        // folha A4 para imprimir e deixar na porta da sala
        function baixar() {
            var W = 1240, H = 1754, cv = document.createElement('canvas'); cv.width = W; cv.height = H;
            var g = cv.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, W, H);
            var f = '"Poppins", Arial, sans-serif'; g.textAlign = 'center';
            g.fillStyle = '#4f46e5'; g.font = '800 34px ' + f; g.fillText(PROJETO.toUpperCase().slice(0, 48), W / 2, 150);
            g.fillStyle = '#0f172a'; g.font = '900 64px ' + f;
            var t = TITULO.length > 34 ? TITULO.slice(0, 33) + '…' : TITULO; g.fillText(t, W / 2, 240);
            g.fillStyle = '#64748b'; g.font = '600 38px ' + f; g.fillText(DATA, W / 2, 300);
            var q = document.createElement('canvas');
            QRCode.toCanvas(q, URL_CHAMADA, { width: 900, margin: 1, errorCorrectionLevel: 'M' }, function () {
                g.drawImage(q, (W - 900) / 2, 380);
                g.fillStyle = '#0f172a'; g.font = '700 44px ' + f;
                g.fillText('Aponte a câmera do celular', W / 2, 1380);
                g.fillText('para marcar sua presença', W / 2, 1440);
                g.fillStyle = '#94a3b8'; g.font = '500 28px ' + f; g.fillText('Vale só para ' + DATA, W / 2, 1560);
                var a = document.createElement('a'); a.download = 'chamada-' + DATA.replace(/\//g, '-') + '.png'; a.href = cv.toDataURL('image/png'); a.click();
            });
        }
        document.getElementById('qr-abrir').addEventListener('click', abrir);
        document.getElementById('qr-fechar').addEventListener('click', fechar);
        document.getElementById('qr-baixar').addEventListener('click', baixar);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !tela.hidden) fechar(); });
        document.addEventListener('fullscreenchange', function () { if (!document.fullscreenElement && !tela.hidden) desenha(); });
        window.addEventListener('resize', function () { if (!tela.hidden) desenha(); });
    })();
    </script>
    @endif
@endif

<div class="vivensi-card" style="background: var(--ds-surface); padding:0; border-radius:20px; box-shadow:0 10px 30px rgba(0,0,0,0.03); overflow:hidden;">
    @if($students->isEmpty())
        <div style="padding:60px 30px; text-align:center; color: var(--ds-text-muted);">
            <i class="fas fa-users" style="font-size:3rem; color:#cbd5e1; margin-bottom:15px;"></i>
            <p style="margin:0; font-weight:600;">Nenhum aluno ativo neste projeto.</p>
            <p style="margin:6px 0 0; font-size:0.9rem;">Cadastre pessoas no projeto para poder registrar chamada.</p>
        </div>
    @else
        <form method="POST" action="{{ $basePath . '/projects/' . $project->id . '/class-sessions/' . $session->id . '/attendance' }}">
            @csrf
            <table style="width:100%; border-collapse:collapse;">
                <thead style="background: var(--vv-surface-soft);">
                    <tr>
                        <th style="text-align:left; padding:16px 20px; font-size:0.75rem; font-weight:800; color: var(--ds-text-muted); text-transform:uppercase; letter-spacing:1px;">Aluno</th>
                        <th style="text-align:left; padding:16px 20px; font-size:0.75rem; font-weight:800; color: var(--ds-text-muted); text-transform:uppercase; letter-spacing:1px;">Status</th>
                        <th style="text-align:left; padding:16px 20px; font-size:0.75rem; font-weight:800; color: var(--ds-text-muted); text-transform:uppercase; letter-spacing:1px;">Justificativa (se falta justificada)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($students as $student)
                        @php
                            $prev = $existing[$student->id] ?? null;
                            // Decisão 1: pré-popula com 'presente'; se ja tem registro, usa o valor salvo.
                            $status = $prev?->status ?? 'presente';
                            $inactive = $student->enrollment_status === 'inativo';
                        @endphp
                        <tr style="border-top: 1px solid var(--ds-border);">
                            <td style="padding:14px 20px; font-weight:700; color: var(--ds-text);">
                                {{ $student->name }}
                                @if($inactive)
                                    <span style="margin-left:8px; padding:2px 8px; border-radius:6px; font-size:0.7rem; background:#fef2f2; color:#b91c1c; font-weight:700;">inativo</span>
                                @endif
                            </td>
                            <td style="padding:14px 20px;">
                                <select name="attendance[{{ $student->id }}][status]"
                                        {{ $canWrite ? '' : 'disabled' }}
                                        onchange="toggleJustificativa(this, {{ $student->id }})"
                                        style="padding:10px 14px; border: 2px solid var(--ds-border); border-radius:10px; background: var(--ds-surface); font-weight:600;">
                                    <option value="presente" {{ $status === 'presente' ? 'selected' : '' }}>Presente</option>
                                    <option value="falta" {{ $status === 'falta' ? 'selected' : '' }}>Falta</option>
                                    <option value="falta_justificada" {{ $status === 'falta_justificada' ? 'selected' : '' }}>Falta justificada</option>
                                </select>
                            </td>
                            <td style="padding:14px 20px;">
                                <input type="text" name="attendance[{{ $student->id }}][justification]"
                                       id="just-{{ $student->id }}"
                                       value="{{ $prev?->justification }}"
                                       maxlength="500"
                                       placeholder="Motivo da ausência"
                                       {{ $canWrite ? '' : 'disabled' }}
                                       style="width:100%; padding:10px 14px; border: 2px solid var(--ds-border); border-radius:10px; background:{{ $status === 'falta_justificada' ? '#fffbeb' : '#f8fafc' }}; font-weight:500; display:{{ $status === 'falta_justificada' ? 'block' : 'none' }};">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if($canWrite)
                <div style="padding:20px; display:flex; justify-content:flex-end;">
                    <button type="submit" class="btn-ds btn-ds-primary" style="font-weight:800;">
                        <i class="fas fa-save me-2"></i> Salvar Chamada
                    </button>
                </div>
            @endif
        </form>
    @endif
</div>

<script>
function toggleJustificativa(sel, personId) {
    var input = document.getElementById('just-' + personId);
    if (!input) return;
    if (sel.value === 'falta_justificada') {
        input.style.display = 'block';
        input.style.background = '#fffbeb';
    } else {
        input.style.display = 'none';
        input.value = '';
    }
}
</script>
</div>
@endsection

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

@if($canWrite)
{{-- Chamada pela carteirinha: a equipe lê o QR da carteirinha com a câmera --}}
<div class="vivensi-card" style="background: var(--ds-surface); padding:18px 22px; border-radius:20px; margin-bottom:20px; display:flex; align-items:center; gap:14px; flex-wrap:wrap;">
    <div style="flex:1; min-width:220px;">
        <div style="font-weight:800; color:var(--ds-text);"><i class="fas fa-id-card" style="color:#4f46e5;"></i>&nbsp; Chamada pela carteirinha</div>
        <div style="font-size:0.85rem; color:var(--ds-text-muted); margin-top:4px;">Para quem não tem celular: leia o QR da carteirinha com a câmera e a presença é marcada na hora.</div>
    </div>
    <button type="button" id="cart-abrir" class="btn-ds btn-ds-primary" style="font-weight:800;"><i class="fas fa-camera"></i>&nbsp; Ler carteirinhas</button>
    <a href="{{ $basePath . '/projects/' . $project->id . '/carteirinhas' . ($session->project_class_id ? '?turma=' . $session->project_class_id : '') }}" class="btn-ds btn-ds-ghost" style="font-weight:700; text-decoration:none;"><i class="fas fa-print"></i>&nbsp; Imprimir carteirinhas</a>
</div>

<div id="cart-tela" hidden role="dialog" aria-modal="true" aria-label="Ler carteirinhas"
     style="position:fixed; inset:0; z-index:10070; background:#0b1220; color:#fff; display:flex; flex-direction:column;">
    <div style="display:flex; align-items:center; gap:10px; padding:14px 16px;">
        <div style="flex:1; min-width:0;">
            <div style="font-weight:800; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $session->title }}</div>
            <div style="font-size:.85rem; opacity:.8;"><span id="cart-n">0</span> presentes</div>
        </div>
        <button type="button" id="cart-fechar" style="border:0; background:rgba(255,255,255,.12); color:#fff; font-weight:800; border-radius:12px; padding:10px 16px;"><i class="fas fa-times"></i>&nbsp; Concluir</button>
    </div>
    <div style="position:relative; flex:1; min-height:0; overflow:hidden; background:#000;">
        <video id="cart-video" playsinline muted style="width:100%; height:100%; object-fit:cover;"></video>
        <div style="position:absolute; left:50%; top:50%; width:min(70vw, 60vh); height:min(70vw, 60vh); transform:translate(-50%,-50%); border:4px solid rgba(255,255,255,.85); border-radius:28px; box-shadow:0 0 0 9999px rgba(0,0,0,.35); pointer-events:none;"></div>
        <div id="cart-msg" style="position:absolute; left:16px; right:16px; bottom:18px; text-align:center; font-weight:700; text-shadow:0 1px 3px rgba(0,0,0,.6);">Aponte para o QR da carteirinha</div>
        <div id="cart-res" style="position:absolute; left:16px; right:16px; top:16px; display:none; padding:14px 16px; border-radius:16px; font-weight:800; font-size:1.05rem; text-align:center;"></div>
    </div>
    <div id="cart-lista" style="max-height:28vh; overflow:auto; padding:10px 16px 18px; font-size:.92rem;"></div>
</div>
<script>
(function () {
    var URL_MARCAR = @json($basePath . '/projects/' . $project->id . '/class-sessions/' . $session->id . '/carteirinha');
    var JSQR = @json(asset('js/vendor/jsqr-1.4.0.js'));
    var CSRF = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var tela = document.getElementById('cart-tela'), video = document.getElementById('cart-video');
    var res = document.getElementById('cart-res'), msg = document.getElementById('cart-msg'), lista = document.getElementById('cart-lista');
    var stream = null, det = null, rodando = false, ultimo = {}, feitos = {}, erros = {}, mudou = false, enviando = false, cv = document.createElement('canvas'), ctx = cv.getContext('2d', { willReadFrequently: true });

    function som(ok) {
        try {
            var a = new (window.AudioContext || window.webkitAudioContext)(), o = a.createOscillator(), g = a.createGain();
            o.frequency.value = ok ? 880 : 220; o.connect(g); g.connect(a.destination); g.gain.value = 0.15; o.start(); o.stop(a.currentTime + (ok ? 0.12 : 0.3));
        } catch (e) {}
        try { if (navigator.vibrate) navigator.vibrate(ok ? 60 : [80, 60, 80]); } catch (e) {}
    }
    function mostra(txt, cor) {
        res.textContent = txt; res.style.background = cor; res.style.display = 'block';
        clearTimeout(mostra.t); mostra.t = setTimeout(function () { res.style.display = 'none'; }, 2600);
    }
    function anota(txt, ok) {
        var li = document.createElement('div'); li.style.cssText = 'padding:8px 0;border-bottom:1px solid rgba(255,255,255,.08);';
        li.innerHTML = '<i class="fas ' + (ok ? 'fa-check-circle' : 'fa-exclamation-circle') + '" style="color:' + (ok ? '#34d399' : '#fbbf24') + '"></i>&nbsp; ';
        li.appendChild(document.createTextNode(txt)); lista.insertBefore(li, lista.firstChild);
    }
    function lido(raw) {
        var m = /\/carteirinha\/(\d{1,10}-[a-f0-9]{12})/.exec(raw || '') || /^(\d{1,10}-[a-f0-9]{12})$/.exec(raw || '');
        var cod = m ? m[1] : null, agora = Date.now();
        if (!cod) { if (!ultimo.x || agora - ultimo.x > 3000) { ultimo.x = agora; mostra('Este QR não é de uma carteirinha da Vivensi', '#b45309'); som(false); } return; }
        if (feitos[cod] || enviando || (ultimo[cod] && agora - ultimo[cod] < 4000)) return;  // já lida nesta leitura: ignora
        ultimo[cod] = agora; enviando = true;
        fetch(URL_MARCAR, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify({ codigo: raw }) })
            .then(function (r) { return r.json().catch(function () { return { ok: false, erro: 'Não deu para marcar agora. Tente de novo.' }; }); })
            .then(function (d) {
                if (d.ok) {
                    mudou = true; feitos[cod] = true; document.getElementById('cart-n').textContent = d.presentes;
                    var t = d.ja ? d.nome + ' já estava presente' : '✓ ' + d.nome;
                    mostra(t, d.ja ? '#1d4ed8' : '#059669'); anota(d.ja ? d.nome + ' (já estava)' : d.nome, true); som(true);
                } else {
                    mostra(d.erro || 'Não deu para marcar.', '#b91c1c'); som(false);
                    if (!erros[cod]) { erros[cod] = true; anota(d.erro || 'Não deu para marcar.', false); }  // na lista, uma vez só
                }
            })
            .catch(function () { mostra('Sem conexão. Tente de novo.', '#b91c1c'); som(false); })
            .then(function () { enviando = false; });
    }
    function quadro() {
        if (!rodando) return;
        if (video.readyState < 2) return setTimeout(quadro, 150);
        if (det) {
            det.detect(video).then(function (c) { if (c && c[0]) lido(c[0].rawValue); }).catch(function () {}).then(function () { setTimeout(quadro, 120); });
            return;
        }
        var w = 480, h = Math.round(video.videoHeight * w / (video.videoWidth || w)) || 360;
        cv.width = w; cv.height = h; ctx.drawImage(video, 0, 0, w, h);
        var c = window.jsQR && window.jsQR(ctx.getImageData(0, 0, w, h).data, w, h, { inversionAttempts: 'dontInvert' });
        if (c && c.data) lido(c.data);
        setTimeout(quadro, 150);
    }
    function leitor() {
        if ('BarcodeDetector' in window) {
            return window.BarcodeDetector.getSupportedFormats().then(function (f) { if (f.indexOf('qr_code') >= 0) det = new window.BarcodeDetector({ formats: ['qr_code'] }); }).catch(function () {}).then(function () { return det || carregaJsqr(); });
        }
        return carregaJsqr();
    }
    function carregaJsqr() {
        if (window.jsQR) return Promise.resolve();
        return new Promise(function (ok, fail) { var s = document.createElement('script'); s.src = JSQR; s.onload = ok; s.onerror = fail; document.head.appendChild(s); });
    }
    function abrir() {
        tela.hidden = false; document.body.style.overflow = 'hidden'; msg.textContent = 'Abrindo a câmera…';
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { msg.textContent = 'Este navegador não abre a câmera. Use o app Vivensi ou o Chrome.'; return; }
        leitor().then(function () {
            return navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
        }).then(function (s) {
            stream = s; video.srcObject = s; return video.play();
        }).then(function () {
            msg.textContent = 'Aponte para o QR da carteirinha'; rodando = true; quadro();
        }).catch(function (e) {
            msg.textContent = (e && e.name === 'NotAllowedError') ? 'Permita o uso da câmera para ler as carteirinhas.' : 'Não deu para abrir a câmera neste aparelho.';
        });
    }
    function fechar() {
        rodando = false; tela.hidden = true; document.body.style.overflow = '';
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
        // a lista da chamada abaixo foi carregada antes: recarrega para não salvar por cima
        if (mudou) location.reload();
    }
    document.getElementById('cart-abrir').addEventListener('click', abrir);
    document.getElementById('cart-fechar').addEventListener('click', fechar);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !tela.hidden) fechar(); });
})();
</script>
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

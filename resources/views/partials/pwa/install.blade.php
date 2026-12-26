{{--
    Convite para instalar o app Vivensi.
    - Android / Chrome / Edge: usa o pedido de instalação do navegador.
    - iPhone / iPad (Safari): mostra como "Adicionar à Tela de Início".
    Não aparece com o app já instalado; "Agora não" esconde por 30 dias.
--}}
<div id="pwa-install" class="pwa-install" role="dialog" aria-labelledby="pwa-install-title" hidden>
    <button type="button" class="pwa-x" data-pwa-later aria-label="Fechar">&times;</button>
    <div class="pwa-top">
        <img src="{{ asset('img/app/icon-192.png') }}" alt="" class="pwa-icon">
        <div>
            <div class="pwa-title" id="pwa-install-title">Instale o app Vivensi</div>
            <div class="pwa-sub">Abra direto da tela do celular ou do computador, em tela cheia, sem procurar o site.</div>
        </div>
    </div>
    <div class="pwa-ios" hidden>
        <ol>
            <li>Toque em <b>Compartilhar</b> <span class="pwa-share" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="M8 7l4-4 4 4"/><path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg></span> na barra do Safari.</li>
            <li>Escolha <b>Adicionar à Tela de Início</b>.</li>
            <li>Toque em <b>Adicionar</b>.</li>
        </ol>
    </div>
    <div class="pwa-actions">
        <button type="button" class="pwa-btn-ghost" data-pwa-later>Agora não</button>
        <button type="button" class="pwa-btn" data-pwa-install>Instalar</button>
    </div>
</div>

<style>
    .pwa-install { position: fixed; left: 24px; bottom: 24px; z-index: 10050; width: 360px; max-width: calc(100vw - 32px);
        background: #fff; color: #0f172a; border: 1px solid #e2e8f0; border-radius: 20px; padding: 18px 18px 16px;
        box-shadow: 0 24px 60px -18px rgba(15,23,42,.35); font-family: inherit; animation: pwaIn .25s ease-out; }
    @keyframes pwaIn { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
    .pwa-x { position: absolute; top: 8px; right: 10px; border: 0; background: transparent; font-size: 1.4rem; line-height: 1; color: #94a3b8; padding: 4px 8px; border-radius: 8px; }
    .pwa-x:hover { color: #0f172a; background: #f1f5f9; }
    .pwa-top { display: flex; gap: 14px; align-items: flex-start; padding-right: 18px; }
    .pwa-icon { width: 52px; height: 52px; border-radius: 14px; border: 1px solid #e2e8f0; flex: none; }
    .pwa-title { font-weight: 800; font-size: 1rem; margin-bottom: 3px; }
    .pwa-sub { font-size: .84rem; color: #64748b; line-height: 1.45; }
    .pwa-ios ol { margin: 14px 0 0; padding-left: 20px; font-size: .86rem; color: #334155; line-height: 1.6; }
    .pwa-share { display: inline-flex; vertical-align: -3px; color: #2563eb; }
    .pwa-actions { display: flex; gap: 8px; justify-content: flex-end; margin-top: 16px; }
    .pwa-btn, .pwa-btn-ghost { border-radius: 999px; font-weight: 800; font-size: .88rem; padding: 10px 18px; border: 0; }
    .pwa-btn { background: #08347a; color: #fff; }
    .pwa-btn:hover { background: #0b4aa8; }
    .pwa-btn-ghost { background: transparent; color: #64748b; }
    .pwa-btn-ghost:hover { background: #f1f5f9; color: #0f172a; }
    .pwa-install.is-ios [data-pwa-install] { display: none; }
    .pwa-install.is-ios .pwa-btn-ghost { background: #08347a; color: #fff; }
    .pwa-install.is-ios .pwa-btn-ghost:hover { background: #0b4aa8; color: #fff; }
    [data-theme="dark"] .pwa-install { background: #0f172a; color: #f1f5f9; border-color: #1e293b; }
    [data-theme="dark"] .pwa-sub, [data-theme="dark"] .pwa-ios ol { color: #cbd5e1; }
    [data-theme="dark"] .pwa-icon { border-color: #1e293b; }
    [data-theme="dark"] .pwa-btn-ghost:hover, [data-theme="dark"] .pwa-x:hover { background: #1e293b; color: #fff; }
    @media (max-width: 640px) {
        .pwa-install { left: 12px; right: 12px; bottom: 12px; width: auto; max-width: none; }
    }
</style>

<script>
(function () {
    var KEY = 'vivensi-pwa-later';
    var box = document.getElementById('pwa-install');
    if (!box) return;
    var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (standalone) return;
    try { var until = parseInt(localStorage.getItem(KEY) || '0', 10); if (until && Date.now() < until) return; } catch (e) {}

    var ua = navigator.userAgent || '';
    var isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var isSafari = /safari/i.test(ua) && !/crios|fxios|edgios|chrome|android/i.test(ua);
    var deferred = null;

    // espera 4s e não aparece por cima de uma janela aberta (boas-vindas, tour...)
    function show(tries) {
        tries = tries || 0;
        setTimeout(function () {
            var busy = document.querySelector('.modal.show, .shepherd-element, .offcanvas.show');
            if (busy && tries < 12) return show(tries + 1);
            if (!busy) box.hidden = false;
        }, tries ? 5000 : 4000);
    }
    function later() {
        box.hidden = true;
        try { localStorage.setItem(KEY, String(Date.now() + 30 * 24 * 3600 * 1000)); } catch (e) {}
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferred = e;
        show();
    });
    window.addEventListener('appinstalled', function () { box.hidden = true; });

    if (isIOS && isSafari) {
        box.classList.add('is-ios');
        box.querySelector('.pwa-ios').hidden = false;
        box.querySelector('[data-pwa-later].pwa-btn-ghost').textContent = 'Entendi';
        box.querySelector('.pwa-sub').textContent = 'Abra direto da tela de início do iPhone, em tela cheia, sem procurar o site.';
        show();
    }

    box.querySelectorAll('[data-pwa-later]').forEach(function (b) { b.addEventListener('click', later); });
    box.querySelector('[data-pwa-install]').addEventListener('click', function () {
        if (!deferred) return;
        deferred.prompt();
        deferred.userChoice.then(function (choice) {
            if (choice.outcome !== 'accepted') later(); else box.hidden = true;
            deferred = null;
        });
    });
})();
</script>

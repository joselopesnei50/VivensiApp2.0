{{--
    "Nova versão disponível": com o app aberto, confere a versão no ar
    (/app-versao) a cada 10 minutos e quando a pessoa volta para o app.
    Se mudou desde que a página abriu, mostra o aviso. Não recarrega sozinho
    (para ninguém perder um formulário pela metade).
--}}
<div id="vv-update" role="status" style="display:none;position:fixed;left:12px;right:12px;top:calc(12px + env(safe-area-inset-top));z-index:10065;background:#08347a;color:#fff;border-radius:18px;padding:12px 14px;align-items:center;gap:12px;box-shadow:0 16px 40px rgba(8,52,122,.35);max-width:520px;margin:0 auto">
    <div style="width:40px;height:40px;border-radius:12px;background:rgba(255,255,255,.14);display:flex;align-items:center;justify-content:center;flex:none"><i class="fas fa-wand-magic-sparkles"></i></div>
    <div style="flex:1;min-width:0"><b style="display:block;font-size:.92rem">Nova versão da Vivensi</b><span style="font-size:.8rem;opacity:.85">Atualize para usar as novidades.</span></div>
    <button type="button" data-go style="border:0;background:#10b981;color:#fff;font-weight:800;font-size:.85rem;padding:9px 14px;border-radius:12px;flex:none">Atualizar</button>
    <button type="button" data-x aria-label="Depois" style="border:0;background:none;color:rgba(255,255,255,.7);font-size:1.05rem;padding:4px;flex:none">✕</button>
</div>
<script>
(function () {
    var V = @json(\App\Support\AppVersion::current()), bar = document.getElementById('vv-update'), ultima = 0, fechado = null;
    function checa() {
        if (!navigator.onLine || Date.now() - ultima < 60000) return;
        ultima = Date.now();
        fetch('/app-versao', { cache: 'no-store', credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (d && d.v && d.v !== V && d.v !== fechado) bar.style.display = 'flex';
            }).catch(function () {});
    }
    bar.querySelector('[data-go]').addEventListener('click', function () {
        var fim = function () { location.reload(); };
        try {
            if (navigator.serviceWorker) navigator.serviceWorker.getRegistration().then(function (r) { return r && r.update(); }).catch(function () {}).then(fim);
            else fim();
        } catch (e) { fim(); }
    });
    // "Depois": some até sair outra versão
    bar.querySelector('[data-x]').addEventListener('click', function () {
        bar.style.display = 'none';
        fetch('/app-versao', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) { fechado = d.v; }).catch(function () {});
    });
    setInterval(checa, 10 * 60 * 1000);
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') checa(); });
    window.addEventListener('online', checa);
})();
</script>

{{--
    Compartilhar para a Vivensi: quando a pessoa escolhe um destino na tela
    /compartilhar, o formulário abre com ?compartilhado=1 e aqui o arquivo
    guardado no aparelho entra no campo de anexo. Foto que não é JPEG/PNG
    vira JPEG. Depois de anexado, o arquivo sai da caixa do aparelho.
    Ao sair da conta, a caixa é apagada.
--}}
<div id="sh-toast" style="display:none;position:fixed;left:50%;bottom:calc(170px + env(safe-area-inset-bottom));transform:translateX(-50%);z-index:10060;background:#0f172a;color:#fff;padding:12px 18px;border-radius:14px;font-size:.9rem;font-weight:600;box-shadow:0 12px 30px rgba(0,0,0,.3);max-width:calc(100vw - 32px);text-align:center"></div>
<div id="sh-wait" style="display:none;position:fixed;left:12px;right:12px;bottom:calc(92px + env(safe-area-inset-bottom));z-index:10055;background:#fff;color:#0f172a;border:1px solid #e2e8f0;border-radius:18px;padding:12px 14px;align-items:center;gap:12px;box-shadow:0 16px 40px rgba(15,23,42,.25);max-width:520px;margin:0 auto">
    <div style="width:42px;height:42px;border-radius:12px;background:#eef2ff;color:#4f46e5;display:flex;align-items:center;justify-content:center;flex:none"><i class="fas fa-share-nodes"></i></div>
    <div style="flex:1;min-width:0"><b style="display:block;font-size:.9rem"></b><span style="font-size:.8rem;color:#64748b">Escolha onde ele entra.</span></div>
    <a href="/compartilhar" style="background:#4f46e5;color:#fff;font-weight:800;font-size:.85rem;padding:9px 14px;border-radius:12px;text-decoration:none;flex:none">Escolher</a>
    <button type="button" data-x aria-label="Descartar" style="border:0;background:none;color:#94a3b8;font-size:1.1rem;padding:4px;flex:none">✕</button>
</div>
<script>
(function () {
    var CACHE = 'share-inbox';
    if (!('caches' in window)) return;

    // sair da conta apaga os arquivos compartilhados que ficaram no aparelho
    document.addEventListener('click', function (e) {
        if (e.target.closest('[onclick*="global-logout-form"], form[action$="/logout"] button')) caches.delete(CACHE);
    }, true);

    var q = new URLSearchParams(location.search);
    if (q.get('compartilhado') !== '1') {
        // arquivo compartilhado esperando (ex.: a pessoa precisou entrar na conta antes)
        if (location.pathname === '/compartilhar') return;
        caches.open(CACHE).then(function (c) { return c.match('/compartilhar/meta'); }).then(function (r) { return r ? r.json() : null; }).then(function (m) {
            if (!m || !m.files || !m.files.length) return;
            if (Date.now() - m.at > 30 * 60 * 1000) { caches.delete(CACHE); return; }
            var n = m.files.length, bar = document.getElementById('sh-wait');
            bar.querySelector('b').textContent = n > 1 ? n + ' arquivos compartilhados esperando' : 'Arquivo compartilhado esperando';
            bar.style.display = 'flex';
            bar.querySelector('[data-x]').addEventListener('click', function () { caches.delete(CACHE); bar.style.display = 'none'; });
        }).catch(function () {});
        return;
    }
    var idx = parseInt(q.get('arquivo') || '0', 10) || 0;

    function toast(msg) {
        var t = document.getElementById('sh-toast'); t.textContent = msg; t.style.display = 'block';
        setTimeout(function () { t.style.display = 'none'; }, 5000);
    }
    function toJpeg(file) {
        return new Promise(function (resolve) {
            if (!/^image\//.test(file.type) || /^image\/(jpeg|png)$/.test(file.type)) return resolve(file);
            var url = URL.createObjectURL(file), img = new Image();
            img.onload = function () {
                var k = Math.min(1, 2000 / Math.max(img.naturalWidth, img.naturalHeight));
                var cv = document.createElement('canvas'); cv.width = Math.round(img.naturalWidth * k); cv.height = Math.round(img.naturalHeight * k);
                cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height); URL.revokeObjectURL(url);
                cv.toBlob(function (b) { resolve(b ? new File([b], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.85);
            };
            img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
            img.src = url;
        });
    }
    function attach() {
        caches.open(CACHE).then(function (c) {
            return c.match('/compartilhar/meta').then(function (r) { return r ? r.json() : null; }).then(function (m) {
                if (!m || !m.files || !m.files[idx]) return;
                var info = m.files[idx];
                return c.match('/compartilhar/arquivo/' + idx).then(function (r) { return r ? r.blob() : null; }).then(function (b) {
                    if (!b) return;
                    return toJpeg(new File([b], info.name, { type: info.type || b.type })).then(function (file) {
                        var input = document.querySelector('input[type="file"][data-camera]') || document.querySelector('.main-content input[type="file"]');
                        if (!input) return;
                        if (input.dataset.camReady) {
                            input.dispatchEvent(new CustomEvent('vivensi:file', { detail: file }));
                        } else {
                            try { var dt = new DataTransfer(); dt.items.add(file); input.files = dt.files; input.dispatchEvent(new Event('change', { bubbles: true })); }
                            catch (e) { toast('Não deu para anexar aqui. Use o botão Escolher arquivo.'); return; }
                        }
                        caches.delete(CACHE);
                        q.delete('compartilhado'); q.delete('arquivo');
                        history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : '') + location.hash);
                        (input.closest('.cam-on') || input).scrollIntoView({ block: 'center' });
                        toast('Arquivo anexado. Confira os dados e salve.');
                    });
                });
            });
        });
    }
    // espera o campo com câmera ficar pronto
    if (document.readyState === 'complete') setTimeout(attach, 50); else window.addEventListener('load', function () { setTimeout(attach, 50); });
})();
</script>

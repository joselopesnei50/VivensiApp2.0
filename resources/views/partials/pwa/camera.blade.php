{{--
    Foto pela câmera nos campos de arquivo marcados com data-camera.
    No celular (tela de toque) aparecem dois botões: "Tirar foto" (abre a câmera
    traseira) e "Escolher arquivo". A foto é reduzida no próprio aparelho
    (até 2000 px, JPEG) para caber no limite do envio e subir rápido.
    No computador, o campo continua como sempre.
--}}
<style>
    .cam-box { display: none; }
    .cam-on .cam-box { display: block; }
    .cam-on .cam-native { position: absolute !important; width: 1px !important; height: 1px !important; opacity: 0 !important; pointer-events: none !important; }
    .cam-btns { display: flex; gap: 10px; flex-wrap: wrap; }
    .cam-btn { flex: 1 1 130px; display: inline-flex; align-items: center; justify-content: center; gap: 10px; padding: 14px 16px; border-radius: 16px;
        border: 0; background: #4f46e5; color: #fff; font-weight: 800; font-size: .92rem; cursor: pointer; box-shadow: 0 10px 22px -12px rgba(79,70,229,.9); }
    .cam-btn.alt { background: #fff; color: #1e293b; border: 1.5px solid #cbd5e1; box-shadow: none; }
    .cam-btn i { font-size: 1.1rem; }
    .cam-prev { display: none; align-items: center; gap: 12px; margin-top: 10px; padding: 10px; border-radius: 14px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; }
    .cam-prev.show { display: flex; }
    .cam-prev .th { width: 56px; height: 56px; border-radius: 10px; flex: none; background: #f1f5f9 center/cover no-repeat; display: flex; align-items: center; justify-content: center; color: #64748b; font-size: 1.4rem; }
    .cam-prev .nm { flex: 1; min-width: 0; font-size: .82rem; color: #0f172a; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .cam-prev .sz { display: block; font-size: .74rem; color: #64748b; font-weight: 600; }
    .cam-prev button { border: 0; background: #f1f5f9; color: #334155; border-radius: 999px; padding: 7px 12px; font-size: .76rem; font-weight: 800; }
    .cam-wait { display: none; font-size: .78rem; color: #6366f1; font-weight: 700; margin-top: 8px; }
    .cam-wait.show { display: block; }
</style>
<script>
(function () {
    var touch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
    var canSwap = (function () { try { return !!new DataTransfer(); } catch (e) { return false; } })();
    var MAX_SIDE = 2000, QUALITY = 0.85, SHRINK_FROM = 900 * 1024;

    function fmt(b) { return b > 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

    // reduz a foto no aparelho; devolve o arquivo original se não der ou não precisar
    function shrink(file) {
        return new Promise(function (resolve) {
            if (!/^image\/(jpeg|png|webp|heic|heif)$/i.test(file.type) || file.size < SHRINK_FROM) return resolve(file);
            var url = URL.createObjectURL(file), img = new Image();
            img.onload = function () {
                var w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, MAX_SIDE / Math.max(w, h));
                var c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
                var ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); ctx.drawImage(img, 0, 0, c.width, c.height);
                URL.revokeObjectURL(url);
                c.toBlob(function (blob) {
                    if (!blob || blob.size >= file.size) return resolve(file);
                    var name = (file.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg';
                    resolve(new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() }));
                }, 'image/jpeg', QUALITY);
            };
            img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
            img.src = url;
        });
    }

    function enhance(input) {
        if (input.dataset.camReady) return;
        input.dataset.camReady = '1';
        var wasRequired = input.required;
        var wrap = document.createElement('div');
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        wrap.classList.add('cam-on');
        input.classList.add('cam-native');

        var cam = document.createElement('input');
        cam.type = 'file'; cam.accept = 'image/*'; cam.setAttribute('capture', 'environment'); cam.hidden = true;

        var box = document.createElement('div'); box.className = 'cam-box';
        box.innerHTML = '<div class="cam-btns">'
            + '<button type="button" class="cam-btn" data-cam><i class="fas fa-camera"></i> Tirar foto</button>'
            + '<button type="button" class="cam-btn alt" data-pick><i class="fas fa-paperclip"></i> Escolher arquivo</button></div>'
            + '<div class="cam-wait">Preparando a foto…</div>'
            + '<div class="cam-prev"><div class="th"><i class="fas fa-file"></i></div><div class="nm"></div><button type="button" data-clear>Trocar</button></div>';
        wrap.appendChild(box); wrap.appendChild(cam);
        var prev = box.querySelector('.cam-prev'), wait = box.querySelector('.cam-wait');

        function show(file) {
            if (!file) { prev.classList.remove('show'); return; }
            var th = prev.querySelector('.th');
            if (th.dataset.url) { URL.revokeObjectURL(th.dataset.url); th.dataset.url = ''; }
            if (/^image\//.test(file.type)) { th.dataset.url = URL.createObjectURL(file); th.style.backgroundImage = 'url(' + th.dataset.url + ')'; th.innerHTML = ''; }
            else { th.style.backgroundImage = ''; th.innerHTML = '<i class="fas fa-file-pdf"></i>'; }
            prev.querySelector('.nm').innerHTML = '';
            var nm = document.createElement('span'); nm.textContent = file.name;
            var sz = document.createElement('span'); sz.className = 'sz'; sz.textContent = fmt(file.size);
            prev.querySelector('.nm').append(nm, sz);
            prev.classList.add('show');
        }
        function put(file, fromCam) {
            if (!canSwap && !fromCam) { show(file); return Promise.resolve(); }
            wait.classList.add('show');
            return shrink(file).then(function (f) {
                wait.classList.remove('show');
                if (canSwap) {
                    var dt = new DataTransfer(); dt.items.add(f); input.files = dt.files;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                    show(f);
                } else {
                    // navegador antigo: a própria câmera vira o campo enviado
                    cam.name = input.name; input.removeAttribute('name'); input.required = false;
                    show(file);
                }
            });
        }
        box.querySelector('[data-cam]').addEventListener('click', function () { cam.click(); });
        box.querySelector('[data-pick]').addEventListener('click', function () { input.click(); });
        // navegador antigo: devolve o envio ao campo original
        function back() {
            if (!input.name && cam.name) { input.name = cam.name; cam.removeAttribute('name'); cam.value = ''; input.required = wasRequired; }
        }
        box.querySelector('[data-clear]').addEventListener('click', function () {
            input.value = ''; cam.value = ''; back();
            show(null);
        });
        cam.addEventListener('change', function () { if (cam.files[0]) put(cam.files[0], true); });
        // arquivo vindo do "Compartilhar para a Vivensi"
        input.addEventListener('vivensi:file', function (e) { if (e.detail) { back(); put(e.detail, false); } });
        input.addEventListener('change', function (e) {
            if (!e.isTrusted) return; // a troca feita aqui mesmo
            back();
            var f = input.files[0];
            if (f && /^image\//.test(f.type) && f.size >= SHRINK_FROM) put(f, false); else show(f);
        });
    }

    function run() { if (touch) document.querySelectorAll('input[type="file"][data-camera]').forEach(enhance); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>

@extends('layouts.app')

@section('content')
<style>
    .sh-wrap { max-width: 640px; margin: 0 auto; }
    .sh-card { background: #fff; color: #0f172a; border: 1px solid #e2e8f0; border-radius: 22px; padding: 22px; margin-bottom: 16px; }
    .sh-card h2 { font-size: 1.25rem; font-weight: 800; margin: 0 0 4px; color: #0f172a; }
    .sh-card p.sub { margin: 0; color: #64748b; font-size: .9rem; }
    .sh-files { display: grid; gap: 10px; margin-top: 16px; }
    .sh-file { display: flex; align-items: center; gap: 14px; padding: 10px; border: 2px solid #e2e8f0; border-radius: 16px; cursor: pointer; background: #f8fafc; }
    .sh-file.on { border-color: #4f46e5; background: #eef2ff; }
    .sh-file .th { width: 64px; height: 64px; border-radius: 12px; background: #e2e8f0 center/cover no-repeat; display: flex; align-items: center; justify-content: center; color: #ef4444; font-size: 1.6rem; flex: none; }
    .sh-file .nm { flex: 1; min-width: 0; }
    .sh-file .nm b { display: block; font-size: .92rem; color: #0f172a; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sh-file .nm span { font-size: .8rem; color: #64748b; }
    .sh-file .ck { width: 24px; height: 24px; border-radius: 50%; border: 2px solid #cbd5e1; flex: none; }
    .sh-file.on .ck { border: 7px solid #4f46e5; }
    .sh-dest { display: flex; align-items: center; gap: 14px; width: 100%; text-align: left; padding: 16px; border: 1px solid #e2e8f0; border-radius: 18px; background: #fff; color: #0f172a; margin-top: 10px; text-decoration: none; }
    .sh-dest:hover { border-color: #4f46e5; color: #0f172a; }
    .sh-dest .ic { width: 48px; height: 48px; border-radius: 14px; background: #eef2ff; color: #4f46e5; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; flex: none; }
    .sh-dest b { display: block; font-size: 1rem; }
    .sh-dest span { display: block; font-size: .82rem; color: #64748b; margin-top: 2px; }
    .sh-dest[aria-disabled="true"] { opacity: .5; pointer-events: none; }
    .sh-dest .warn { color: #b91c1c; font-weight: 600; }
    .sh-req { margin-top: 10px; display: none; }
    .sh-req.show { display: block; }
    .sh-req select { width: 100%; border: 1px solid #cbd5e1; border-radius: 12px; padding: 12px; font-size: .95rem; color: #0f172a; background: #fff; }
    .sh-req .go { margin-top: 10px; width: 100%; border: 0; border-radius: 12px; padding: 13px; background: #4f46e5; color: #fff; font-weight: 800; }
    .sh-cancel { display: block; margin: 8px auto 0; background: none; border: 0; color: #64748b; font-weight: 700; padding: 10px; }
    .sh-empty .ic { width: 64px; height: 64px; border-radius: 18px; background: #eef2ff; color: #4f46e5; display: flex; align-items: center; justify-content: center; font-size: 1.6rem; margin-bottom: 12px; }
    .sh-empty ol { margin: 12px 0 0; padding-left: 20px; color: #334155; font-size: .92rem; line-height: 1.6; }
    .sh-note { margin-top: 12px; font-size: .82rem; color: #64748b; }
</style>

<div class="sh-wrap">
    <div class="sh-card" id="sh-loading"><p class="sub">Abrindo o arquivo…</p></div>

    {{-- arquivo recebido --}}
    <div class="sh-card" id="sh-got" hidden>
        <h2 id="sh-title">Arquivo recebido</h2>
        <p class="sub">Escolha onde ele entra. Ele só é salvo quando você confirmar no formulário.</p>
        <div class="sh-files" id="sh-files"></div>

        @forelse($destinos as $d)
            @if($d['key'] === 'conformidade')
                <button type="button" class="sh-dest" data-dest="conformidade" data-max="{{ $d['max'] }}" data-types="{{ implode(',', $d['types']) }}">
                    <div class="ic"><i class="fas {{ $d['icon'] }}"></i></div>
                    <div><b>{{ $d['title'] }}</b><span>{{ $d['desc'] }}</span><span class="warn" hidden></span></div>
                </button>
                <div class="sh-req" id="sh-req">
                    <label for="sh-req-sel" style="font-size:.85rem;font-weight:700;color:#334155;margin-bottom:6px;display:block">Qual documento é este?</label>
                    <select id="sh-req-sel">
                        <option value="" selected disabled>Escolha o documento…</option>
                        @foreach($requisitos as $r)
                            <option value="{{ $r->id }}">{{ $r->titulo }}</option>
                        @endforeach
                    </select>
                    <button type="button" class="go" id="sh-req-go" disabled style="opacity:.5">Continuar</button>
                </div>
            @else
                <a class="sh-dest" href="{{ $d['url'] }}" data-dest="{{ $d['key'] }}" data-max="{{ $d['max'] }}" data-types="{{ implode(',', $d['types']) }}">
                    <div class="ic"><i class="fas {{ $d['icon'] }}"></i></div>
                    <div><b>{{ $d['title'] }}</b><span>{{ $d['desc'] }}</span><span class="warn" hidden></span></div>
                </a>
            @endif
        @empty
            <p class="sh-note">O seu perfil não tem um lugar para receber arquivos. Peça ao administrador da conta.</p>
        @endforelse

        <button type="button" class="sh-cancel" id="sh-cancel">Descartar</button>
    </div>

    {{-- nada recebido: explica como usar --}}
    <div class="sh-card sh-empty" id="sh-none" hidden>
        <div class="ic"><i class="fas fa-share-nodes"></i></div>
        <h2>{{ $erro ? 'Não deu para receber o arquivo' : 'Compartilhar para a Vivensi' }}</h2>
        <p class="sub" id="sh-none-sub">
            {{ $erro ? 'Abra o app Vivensi uma vez e tente compartilhar de novo.' : 'Mande uma foto ou um PDF de qualquer app direto para a Vivensi.' }}
        </p>
        <ol>
            <li>No celular, abra a foto ou o PDF (na galeria, no WhatsApp ou no e-mail).</li>
            <li>Toque em <b>Compartilhar</b> e escolha <b>Vivensi</b>.</li>
            <li>Escolha se é uma nota de despesa ou um documento da organização.</li>
        </ol>
        <p class="sh-note">Funciona no Android com o app Vivensi instalado. No iPhone, a Apple não permite que apps instalados pelo navegador recebam arquivos; use o botão “Escolher arquivo” nos formulários.</p>
    </div>
</div>

<script>
(function () {
    var CACHE = 'share-inbox', MAX_AGE = 30 * 60 * 1000;
    var $ = function (s) { return document.querySelector(s); };
    var sel = 0, meta = null;
    function fmt(b) { return b > 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
    function none() { $('#sh-loading').hidden = true; $('#sh-got').hidden = true; $('#sh-none').hidden = false; }
    function isImg(t) { return /^image\//.test(t); }

    // confere cada destino para o arquivo escolhido (tipo e tamanho)
    function check() {
        var f = meta.files[sel];
        document.querySelectorAll('.sh-dest').forEach(function (d) {
            var max = +d.dataset.max, types = (d.dataset.types || '').split(','), w = d.querySelector('.warn');
            var okType = isImg(f.type) || types.indexOf(f.type) >= 0; // fotos viram JPEG no aparelho
            var okSize = isImg(f.type) || f.size <= max;              // fotos grandes são reduzidas
            var msg = !okType ? 'Este tipo de arquivo não entra aqui.' : !okSize ? 'Arquivo maior que ' + fmt(max) + '.' : '';
            w.hidden = !msg; w.textContent = msg;
            d.setAttribute('aria-disabled', msg ? 'true' : 'false');
        });
    }
    function go(url) { location.href = url + (url.indexOf('?') >= 0 ? '&' : '?') + 'compartilhado=1&arquivo=' + sel; }

    if (!('caches' in window)) return none();
    caches.open(CACHE).then(function (c) {
        return c.match('/compartilhar/meta').then(function (r) { return r ? r.json() : null; }).then(function (m) {
            if (!m || !m.files || !m.files.length || Date.now() - m.at > MAX_AGE) { caches.delete(CACHE); return none(); }
            meta = m;
            $('#sh-title').textContent = m.files.length > 1 ? m.files.length + ' arquivos recebidos' : 'Arquivo recebido';
            var box = $('#sh-files');
            m.files.forEach(function (f, i) {
                var el = document.createElement('div'); el.className = 'sh-file' + (i === 0 ? ' on' : ''); el.setAttribute('role', 'radio');
                el.innerHTML = '<div class="th"></div><div class="nm"><b></b><span></span></div>' + (m.files.length > 1 ? '<div class="ck"></div>' : '');
                el.querySelector('b').textContent = f.name;
                el.querySelector('.nm span').textContent = (isImg(f.type) ? 'Foto' : f.type === 'application/pdf' ? 'PDF' : 'Arquivo') + ' · ' + fmt(f.size);
                var th = el.querySelector('.th');
                if (isImg(f.type)) c.match('/compartilhar/arquivo/' + i).then(function (r) { return r && r.blob(); }).then(function (b) { if (b) th.style.backgroundImage = 'url(' + URL.createObjectURL(b) + ')'; });
                else th.innerHTML = '<i class="fas ' + (f.type === 'application/pdf' ? 'fa-file-pdf' : 'fa-file') + '"></i>';
                el.addEventListener('click', function () { sel = i; box.querySelectorAll('.sh-file').forEach(function (x, k) { x.classList.toggle('on', k === i); }); check(); });
                box.appendChild(el);
            });
            if (m.files.length > 1) $('#sh-files').insertAdjacentHTML('beforebegin', '<p class="sh-note" style="margin-top:14px">Cada formulário recebe um arquivo. Toque no que vai usar agora.</p>');
            $('#sh-loading').hidden = true; $('#sh-got').hidden = false;
            check();
        });
    }).catch(none);

    document.querySelectorAll('a.sh-dest').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); go(a.getAttribute('href')); }); });
    var conf = document.querySelector('button.sh-dest[data-dest="conformidade"]');
    if (conf) conf.addEventListener('click', function () {
        var r = $('#sh-req'); r.classList.toggle('show');
        if (r.classList.contains('show')) r.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
    var rg = $('#sh-req-go'), rs = $('#sh-req-sel');
    if (rs) rs.addEventListener('change', function () { rg.disabled = !rs.value; rg.style.opacity = rs.value ? 1 : .5; });
    if (rg) rg.addEventListener('click', function () { if (rs.value) go('/ngo/conformidade/documento/' + encodeURIComponent(rs.value)); });
    $('#sh-cancel').addEventListener('click', function () { caches.delete(CACHE).then(function () { location.href = '/dashboard'; }); });
})();
</script>
@endsection

{{--
    Abertura do app Vivensi: aparece só ao abrir o app instalado (modo "standalone"),
    na primeira página da sessão, logo depois da tela do próprio celular.
    No navegador comum nunca aparece. Some quando a página termina de carregar.
--}}
<style>
    #app-splash { display: none; }
    html.app-splash-on #app-splash { display: flex; }
    html.app-splash-on body { overflow: hidden; }
    #app-splash { position: fixed; inset: 0; z-index: 2147483000; flex-direction: column; align-items: center; justify-content: center;
        background: radial-gradient(120% 80% at 50% 0%, #0b4aa8 0%, #08347a 45%, #061f4d 100%); color: #fff;
        font-family: 'Outfit', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; transition: opacity .45s ease, visibility .45s; }
    #app-splash.out { opacity: 0; visibility: hidden; }
    #app-splash::before { content: ''; position: absolute; width: 520px; height: 520px; border-radius: 50%; top: 50%; left: 50%;
        transform: translate(-50%, -62%); background: radial-gradient(circle, rgba(96,165,250,.28) 0%, rgba(96,165,250,0) 65%); pointer-events: none; }
    .as-mark { width: 96px; height: 96px; position: relative; animation: asIn .7s cubic-bezier(.2,.8,.2,1) both; }
    .as-mark .dot { transform-origin: 124.9px 214.3px; animation: asDot 1.6s ease-in-out .5s infinite; }
    .as-name { margin-top: 26px; font-size: 2.15rem; font-weight: 700; letter-spacing: -.5px; animation: asUp .6s .15s cubic-bezier(.2,.8,.2,1) both; }
    .as-tag { margin-top: 6px; font-size: .98rem; font-weight: 400; color: rgba(255,255,255,.72); letter-spacing: .2px; animation: asUp .6s .28s cubic-bezier(.2,.8,.2,1) both; }
    .as-bar { position: absolute; bottom: calc(64px + env(safe-area-inset-bottom, 0px)); width: 120px; height: 3px; border-radius: 99px; background: rgba(255,255,255,.16); overflow: hidden; }
    .as-bar::after { content: ''; position: absolute; inset: 0; width: 40%; border-radius: 99px; background: #60a5fa; animation: asLoad 1.1s ease-in-out infinite; }
    .as-foot { position: absolute; bottom: calc(28px + env(safe-area-inset-bottom, 0px)); font-size: .72rem; letter-spacing: 1.6px; text-transform: uppercase; color: rgba(255,255,255,.42); }
    .as-bruce { margin-top: 44px; display: flex; align-items: center; gap: 12px; padding: 10px 18px 10px 10px; border-radius: 18px;
        background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.14); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
        box-shadow: 0 14px 34px -16px rgba(0,0,0,.45); animation: asUp .6s .45s cubic-bezier(.2,.8,.2,1) both; max-width: calc(100vw - 48px); }
    .as-bruce svg { width: 40px; height: 40px; flex: none; border-radius: 11px; box-shadow: 0 6px 18px -6px rgba(255,122,26,.7); }
    .as-bruce .n { font-size: .82rem; font-weight: 700; display: flex; align-items: center; gap: 6px; }
    .as-bruce .n .on { width: 7px; height: 7px; border-radius: 50%; background: #34d399; box-shadow: 0 0 0 3px rgba(52,211,153,.2); }
    .as-bruce .m { font-size: .84rem; color: rgba(255,255,255,.78); margin-top: 1px; white-space: nowrap; }
    .as-dots { display: inline-flex; gap: 3px; margin-left: 4px; vertical-align: middle; }
    .as-dots i { width: 4px; height: 4px; border-radius: 50%; background: #ff9a4d; animation: asDots 1.2s ease-in-out infinite; }
    .as-dots i:nth-child(2) { animation-delay: .15s; } .as-dots i:nth-child(3) { animation-delay: .3s; }
    @keyframes asDots { 0%, 80%, 100% { opacity: .25; transform: translateY(0); } 40% { opacity: 1; transform: translateY(-3px); } }
    @keyframes asIn { from { opacity: 0; transform: scale(.82); } to { opacity: 1; transform: none; } }
    @keyframes asUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
    @keyframes asDot { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.18); } }
    @keyframes asLoad { 0% { transform: translateX(-100%); } 100% { transform: translateX(250%); } }
    @media (prefers-reduced-motion: reduce) { .as-mark, .as-name, .as-tag, .as-bruce, .as-dots i, .as-mark .dot, .as-bar::after { animation: none; } }
</style>
<script>
    (function () {
        try {
            var app = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
            if (app && !sessionStorage.getItem('vivensi-splash')) {
                document.documentElement.classList.add('app-splash-on');
                sessionStorage.setItem('vivensi-splash', '1');
            }
        } catch (e) {}
    })();
</script>
<div id="app-splash" aria-hidden="true">
    <svg class="as-mark" viewBox="10 8 230 244" role="img" aria-label="Vivensi">
        <polygon points="18.6,16.2 67.9,16.2 124.4,214.5 84.3,214.5" fill="#ffffff"/>
        <polygon points="181.5,16.2 231.6,16.2 170.0,214.5 130.5,214.5" fill="#ffffff"/>
        <circle class="dot" cx="124.9" cy="214.3" r="29.4" fill="#60a5fa"/>
    </svg>
    <div class="as-name">Vivensi</div>
    <div class="as-tag">Gestão para o terceiro setor</div>
    <div class="as-bruce">
        <svg viewBox="0 0 200 200" aria-hidden="true">
            <rect x="0" y="0" width="200" height="200" rx="46" fill="#FF7A1A"/>
            <rect x="58" y="46" width="26" height="108" rx="13" fill="#0A0A0B"/>
            <rect x="58" y="44" width="76" height="58" rx="29" fill="#0A0A0B"/>
            <rect x="80" y="56" width="42" height="34" rx="17" fill="#FF7A1A"/>
            <rect x="58" y="98" width="84" height="62" rx="31" fill="#0A0A0B"/>
            <rect x="80" y="110" width="48" height="38" rx="19" fill="#FF7A1A"/>
            <circle cx="132" cy="100" r="9" fill="#FF7A1A"/>
            <line x1="140" y1="94" x2="158" y2="76" stroke="#0A0A0B" stroke-width="5" stroke-linecap="round"/>
            <circle cx="162" cy="72" r="6" fill="#0A0A0B"/>
        </svg>
        <div>
            <div class="n">Bruce IA <span class="on"></span></div>
            <div class="m"><span id="as-greet">Olá!</span> Preparando seu painel<span class="as-dots"><i></i><i></i><i></i></span></div>
        </div>
    </div>
    <div class="as-bar"></div>
    <div class="as-foot">vivensi.app.br</div>
</div>
<script>
    (function () {
        var root = document.documentElement;
        if (!root.classList.contains('app-splash-on')) return;
        var el = document.getElementById('app-splash'), start = Date.now(), done = false;
        var h = new Date().getHours(), g = document.getElementById('as-greet');
        if (g) g.textContent = h >= 5 && h < 12 ? 'Bom dia!' : (h >= 12 && h < 18 ? 'Boa tarde!' : 'Boa noite!');
        function hide() {
            if (done) return; done = true;
            setTimeout(function () {
                el.classList.add('out');
                setTimeout(function () { root.classList.remove('app-splash-on'); el.remove(); }, 480);
            }, Math.max(0, 1500 - (Date.now() - start)));
        }
        if (document.readyState === 'complete') hide(); else window.addEventListener('load', hide);
        setTimeout(hide, 3500); // nunca prende a pessoa: no máximo 3,5 s
    })();
</script>

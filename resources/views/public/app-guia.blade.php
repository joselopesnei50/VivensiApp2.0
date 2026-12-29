@extends('layouts.public')

@section('title', 'App Vivensi — como instalar e usar')
@section('meta_description', 'Instale o app da Vivensi no celular ou no computador em 1 minuto, sem loja e sem ocupar espaço, e veja tudo o que ele faz.')

@push('meta')
@include('partials.pwa.head')
<style>
    .ga { --navy:#08347a; --ind:#4f46e5; --vio:#6d28d9; --ok:#10b981; --mut:#64748b; --line:#e2e8f0; }
    .ga * { box-sizing: border-box; }
    .ga-wrap { max-width: 980px; margin: 0 auto; padding: 0 20px; }
    .ga-hero { background: linear-gradient(135deg, #08347a 0%, #4f46e5 60%, #6d28d9 100%); color: #fff; border-radius: 28px; padding: 44px 36px; display: grid; grid-template-columns: 1.3fr .7fr; gap: 28px; align-items: center; }
    .ga-hero h1 { font-size: 2.3rem; line-height: 1.15; margin: 0 0 12px; font-weight: 800; letter-spacing: -.02em; }
    .ga-hero p { font-size: 1.05rem; opacity: .92; margin: 0 0 22px; }
    .ga-pills { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 22px; }
    .ga-pill { background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.22); padding: 6px 12px; border-radius: 999px; font-size: .82rem; font-weight: 600; }
    .ga-cta { display: inline-flex; align-items: center; gap: 10px; background: #fff; color: var(--navy); font-weight: 800; padding: 14px 22px; border-radius: 14px; border: 0; font-size: 1rem; cursor: pointer; text-decoration: none; }
    .ga-cta:hover { transform: translateY(-1px); }
    .ga-cta[hidden] { display: none; }
    .ga-ok { margin-top: 12px; font-weight: 700; color: #bbf7d0; }
    .ga-phone { justify-self: center; width: 190px; aspect-ratio: 9/18; border-radius: 30px; background: #0f172a; padding: 10px; box-shadow: 0 30px 60px rgba(0,0,0,.35); }
    .ga-screen { height: 100%; border-radius: 22px; background: #f8fafc; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px; color: var(--navy); }
    .ga-screen img { width: 74px; height: 74px; border-radius: 18px; box-shadow: 0 8px 20px rgba(8,52,122,.25); }
    .ga-screen b { font-size: .95rem; }

    .ga-sec { margin: 56px 0 0; }
    .ga-sec > h2 { font-size: 1.6rem; font-weight: 800; color: #0f172a; margin: 0 0 6px; letter-spacing: -.01em; }
    .ga-sec > p.lead { color: var(--mut); margin: 0 0 22px; }

    .ga-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
    .ga-tab { border: 1.5px solid var(--line); background: #fff; color: #334155; padding: 10px 16px; border-radius: 12px; font-weight: 700; cursor: pointer; font-size: .92rem; display: inline-flex; align-items: center; gap: 8px; }
    .ga-tab[aria-selected="true"] { border-color: var(--ind); background: #eef2ff; color: var(--ind); }
    .ga-panel { border: 1px solid var(--line); border-radius: 20px; padding: 24px; background: #fff; }
    .ga-panel[hidden] { display: none; }
    .ga-steps { list-style: none; margin: 0; padding: 0; counter-reset: s; display: grid; gap: 14px; }
    .ga-steps li { counter-increment: s; display: grid; grid-template-columns: 38px 1fr; gap: 14px; align-items: start; }
    .ga-steps li::before { content: counter(s); width: 38px; height: 38px; border-radius: 12px; background: #eef2ff; color: var(--ind); font-weight: 800; display: flex; align-items: center; justify-content: center; }
    .ga-steps b { color: #0f172a; }
    .ga-note { margin-top: 16px; background: #f8fafc; border-radius: 14px; padding: 12px 16px; color: #475569; font-size: .9rem; }
    .ga-kbd { display: inline-flex; align-items: center; gap: 6px; background: #f1f5f9; border: 1px solid var(--line); border-radius: 8px; padding: 1px 8px; font-weight: 700; color: #0f172a; white-space: nowrap; }

    .ga-grid { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 16px; }
    .ga-card { border: 1px solid var(--line); border-radius: 20px; padding: 22px; background: #fff; }
    .ga-card h3 { margin: 0 0 6px; font-size: 1.08rem; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 10px; }
    .ga-card h3 .ic { width: 38px; height: 38px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; flex: none; font-size: 1rem; }
    .ga-card p { margin: 0; color: #475569; font-size: .95rem; }
    .ga-card .how { margin-top: 10px; font-size: .88rem; color: var(--mut); }
    .ga-tag { display: inline-block; font-size: .72rem; font-weight: 800; padding: 2px 8px; border-radius: 999px; background: #f1f5f9; color: #475569; margin-left: 4px; vertical-align: middle; }

    .ga-faq details { border: 1px solid var(--line); border-radius: 16px; padding: 14px 18px; background: #fff; margin-bottom: 10px; }
    .ga-faq summary { cursor: pointer; font-weight: 700; color: #0f172a; }
    .ga-faq details p { margin: 10px 0 0; color: #475569; }

    .ga-end { margin: 56px 0 70px; text-align: center; background: #f8fafc; border-radius: 24px; padding: 36px 20px; }
    .ga-end h2 { margin: 0 0 8px; font-weight: 800; }
    .ga-end .ga-cta { background: var(--navy); color: #fff; }

    @media (max-width: 760px) {
        .ga-hero { grid-template-columns: 1fr; padding: 30px 22px; border-radius: 22px; }
        .ga-hero h1 { font-size: 1.75rem; }
        .ga-phone { display: none; }
        .ga-grid { grid-template-columns: 1fr; }
        .ga-panel { padding: 18px; }
    }
</style>
@endpush

@section('content')
<div class="ga">
<div class="ga-wrap">

    {{-- ── Topo ─────────────────────────────────────────────────────────── --}}
    <section class="ga-hero">
        <div>
            <h1>A Vivensi agora é um app no seu celular</h1>
            <p>Abra direto da tela inicial, receba avisos, tire a foto do comprovante na hora e lance despesas até sem internet.</p>
            <div class="ga-pills">
                <span class="ga-pill"><i class="fas fa-check"></i> Sem loja de apps</span>
                <span class="ga-pill"><i class="fas fa-check"></i> Instala em 1 minuto</span>
                <span class="ga-pill"><i class="fas fa-check"></i> Quase não ocupa espaço</span>
                <span class="ga-pill"><i class="fas fa-check"></i> Mesmo login de sempre</span>
            </div>
            <button type="button" class="ga-cta" id="ga-install" hidden><i class="fas fa-download"></i> Instalar o app agora</button>
            <a href="#instalar" class="ga-cta" id="ga-ver"><i class="fas fa-mobile-screen"></i> Ver como instalar</a>
            <div class="ga-ok" id="ga-instalado" hidden><i class="fas fa-circle-check"></i> Pronto! O app da Vivensi já está na sua tela inicial.</div>
        </div>
        <div class="ga-phone" aria-hidden="true">
            <div class="ga-screen">
                <img src="{{ asset('img/app/icon-192.png') }}" alt="">
                <b>Vivensi</b>
            </div>
        </div>
    </section>

    {{-- ── Instalar ─────────────────────────────────────────────────────── --}}
    <section class="ga-sec" id="instalar">
        <h2>Como instalar</h2>
        <p class="lead">Escolha o seu aparelho. Já mostramos o seu primeiro.</p>

        <div class="ga-tabs" role="tablist">
            <button type="button" class="ga-tab" role="tab" data-tab="android" aria-selected="true"><i class="fab fa-android"></i> Android</button>
            <button type="button" class="ga-tab" role="tab" data-tab="iphone" aria-selected="false"><i class="fab fa-apple"></i> iPhone</button>
            <button type="button" class="ga-tab" role="tab" data-tab="pc" aria-selected="false"><i class="fas fa-laptop"></i> Computador</button>
        </div>

        <div class="ga-panel" data-panel="android" role="tabpanel">
            <ol class="ga-steps">
                <li><div>Abra <b>vivensi.app.br</b> no <b>Chrome</b> e entre na sua conta.</div></li>
                <li><div>Aparece o convite <span class="ga-kbd">Instale o app Vivensi</span>. Toque em <span class="ga-kbd">Instalar</span>.</div></li>
                <li><div>Se o convite não aparecer: toque nos <span class="ga-kbd">⋮</span> (três pontinhos, no canto de cima) e escolha <span class="ga-kbd">Instalar app</span> ou <span class="ga-kbd">Adicionar à tela inicial</span>.</div></li>
                <li><div>Pronto: o ícone da <b>Vivensi</b> aparece na tela inicial, junto com os outros apps.</div></li>
            </ol>
            <div class="ga-note"><i class="fas fa-lightbulb"></i> Dica: segure o dedo no ícone para ver os atalhos <b>Beneficiários</b>, <b>Financeiro</b>, <b>Avisos</b> e <b>Suporte</b>.</div>
        </div>

        <div class="ga-panel" data-panel="iphone" role="tabpanel" hidden>
            <ol class="ga-steps">
                <li><div>Abra <b>vivensi.app.br</b> no <b>Safari</b> (no iPhone, a instalação é pelo Safari).</div></li>
                <li><div>Toque em <span class="ga-kbd"><i class="fas fa-arrow-up-from-bracket"></i> Compartilhar</span>, na barra do Safari.</div></li>
                <li><div>Role a lista e escolha <span class="ga-kbd">Adicionar à Tela de Início</span>.</div></li>
                <li><div>Toque em <span class="ga-kbd">Adicionar</span>. O ícone da <b>Vivensi</b> aparece na tela de início.</div></li>
            </ol>
            <div class="ga-note"><i class="fas fa-circle-info"></i> Para receber avisos no iPhone, abra a Vivensi pelo ícone da tela de início (e não pelo Safari) e ligue os avisos. Precisa do iOS 16.4 ou mais novo.</div>
        </div>

        <div class="ga-panel" data-panel="pc" role="tabpanel" hidden>
            <ol class="ga-steps">
                <li><div>Abra <b>vivensi.app.br</b> no <b>Chrome</b> ou no <b>Edge</b>.</div></li>
                <li><div>Clique no ícone de instalar, no fim da barra de endereço <span class="ga-kbd"><i class="fas fa-display"></i></span>. Se não aparecer, procure no menu <span class="ga-kbd">⋮</span> a opção <span class="ga-kbd">Instalar Vivensi</span> (em algumas versões do Chrome ela fica dentro de <b>Transmitir, salvar e compartilhar</b>).</div></li>
                <li><div>Confirme em <span class="ga-kbd">Instalar</span>. A Vivensi abre numa janela própria e fica no menu Iniciar (Windows) ou no Dock (Mac).</div></li>
            </ol>
        </div>
    </section>

    {{-- ── O que o app faz ──────────────────────────────────────────────── --}}
    <section class="ga-sec" id="usar">
        <h2>O que dá para fazer no app</h2>
        <p class="lead">É a mesma Vivensi de sempre, com recursos que só fazem sentido no celular.</p>

        <div class="ga-grid">
            <div class="ga-card">
                <h3><span class="ic" style="background:#eef2ff;color:#4f46e5"><i class="fas fa-right-to-bracket"></i></span> Entre uma vez só</h3>
                <p>Na primeira vez, entre com e-mail e senha. No app, <b>Manter-me conectado</b> já vem marcado: a Vivensi abre direto no painel por até 90 dias.</p>
                <div class="how">Para sair, use <b>Sair</b> no menu. Trocar a senha também desconecta os outros aparelhos.</div>
            </div>

            <div class="ga-card">
                <h3><span class="ic" style="background:#fef3c7;color:#b45309"><i class="fas fa-bell"></i></span> Avisos no celular</h3>
                <p>Saiba na hora quando chega uma mensagem, um pagamento, uma inscrição ou um prazo, mesmo com o app fechado.</p>
                <div class="how">Quando aparecer <b>Receber avisos no celular?</b>, toque em <b>Ligar avisos</b>. Para escolher o que chega, abra <b>Avisos</b> → cartão <b>Avisos no celular</b>.</div>
            </div>

            <div class="ga-card">
                <h3><span class="ic" style="background:#ecfdf5;color:#047857"><i class="fas fa-table-cells-large"></i></span> Tudo a um toque</h3>
                <p>A barra de baixo leva para <b>Início</b>, <b>Beneficiários</b>, <b>Financeiro</b> e <b>Avisos</b>. Em <b>Mais</b> fica o menu completo.</p>
                <div class="how">O que aparece na barra depende do que a sua equipe pode ver.</div>
            </div>

            <div class="ga-card">
                <h3><span class="ic" style="background:#fce7f3;color:#be185d"><i class="fas fa-camera"></i></span> Foto do comprovante na hora</h3>
                <p>Nos campos de anexo, toque em <b>Tirar foto</b> e fotografe a nota ou o recibo. A foto já vai do tamanho certo.</p>
                <div class="how">Também dá para escolher um arquivo que já está no celular.</div>
            </div>

            <div class="ga-card">
                <h3><span class="ic" style="background:#e0f2fe;color:#0369a1"><i class="fas fa-wifi"></i></span> Despesa sem internet</h3>
                <p>Sem sinal? Abra o app e toque em <b>Lançar despesa sem internet</b>. Ela fica guardada no celular, com a foto.</p>
                <div class="how">Quando a internet voltar, aparece o aviso da despesa guardada: toque em <b>Completar</b> e salve. Funciona depois que você entrou no app pelo menos uma vez com internet.</div>
            </div>

            <div class="ga-card">
                <h3><span class="ic" style="background:#f3e8ff;color:#7e22ce"><i class="fas fa-share-nodes"></i></span> Compartilhar para a Vivensi <span class="ga-tag">Android</span></h3>
                <p>Numa foto ou num PDF (da galeria, do WhatsApp ou dos arquivos), toque em <b>Compartilhar</b> → <b>Vivensi</b> e escolha se é uma <b>nova despesa</b> ou um <b>documento da Conformidade</b>.</p>
                <div class="how">O arquivo chega anexado, sem precisar procurar de novo.</div>
            </div>

            <div class="ga-card">
                <h3><span class="ic" style="background:#fff7ed;color:#c2410c"><i class="fas fa-qrcode"></i></span> Chamada com QR e carteirinha</h3>
                <p>Na aula, use <b>Mostrar QR na tela</b> ou <b>Baixar QR para imprimir</b>: cada participante lê o QR e marca a presença.</p>
                <div class="how">Prefere carteirinha? Use <b>Imprimir carteirinhas</b> e, na aula, <b>Ler carteirinhas</b> com a câmera.</div>
            </div>

            <div class="ga-card">
                <h3><span class="ic" style="background:#f1f5f9;color:#334155"><i class="fas fa-rotate"></i></span> Sempre atualizado</h3>
                <p>Quando sai uma melhoria, aparece <b>Nova versão disponível</b>. Toque em <b>Atualizar</b> e pronto: não precisa baixar nada.</p>
                <div class="how">No iPhone e no computador, o ícone também mostra quantos avisos você ainda não leu.</div>
            </div>
        </div>
    </section>

    {{-- ── Dúvidas ──────────────────────────────────────────────────────── --}}
    <section class="ga-sec ga-faq" id="duvidas">
        <h2>Dúvidas comuns</h2>
        <details>
            <summary>Preciso baixar na Play Store ou na App Store?</summary>
            <p>Não. O app da Vivensi é instalado direto pelo navegador, nos passos acima. Ele funciona como os outros apps: ícone na tela inicial, tela cheia e avisos.</p>
        </details>
        <details>
            <summary>Paga alguma coisa a mais?</summary>
            <p>Não. O app faz parte da sua assinatura da Vivensi, com o mesmo login e os mesmos dados.</p>
        </details>
        <details>
            <summary>Ocupa muito espaço no celular?</summary>
            <p>Quase nada. O app guarda só o necessário para abrir rápido e para as despesas lançadas sem internet.</p>
        </details>
        <details>
            <summary>Meus dados ficam no celular?</summary>
            <p>Não. Os dados continuam nos servidores da Vivensi, protegidos como no computador. No celular fica só o que você lançou sem internet, até ser enviado.</p>
        </details>
        <details>
            <summary>Instalei, mas o ícone não apareceu.</summary>
            <p>Procure na lista de todos os apps do celular. No Android, confira também se você usou o Chrome. No iPhone, a instalação precisa ser pelo Safari.</p>
        </details>
        <details>
            <summary>Os avisos não chegam.</summary>
            <p>Abra a Vivensi pelo ícone, vá em <b>Avisos</b> → <b>Avisos no celular</b> e toque em <b>Ligar neste aparelho</b>. Confira também se as notificações da Vivensi estão permitidas nas configurações do celular.</p>
        </details>
        <details>
            <summary>Como desinstalar?</summary>
            <p>Como qualquer app: segure o dedo no ícone e escolha <b>Desinstalar</b> ou <b>Remover</b>. A sua conta e os seus dados continuam na Vivensi.</p>
        </details>
    </section>

    <section class="ga-end">
        <h2>Pronto para começar?</h2>
        <p style="color:#64748b;margin:0 0 18px">Entre na sua conta e instale o app em 1 minuto.</p>
        <a href="{{ url('/login') }}" class="ga-cta"><i class="fas fa-right-to-bracket"></i> Entrar na Vivensi</a>
        <p style="color:#94a3b8;font-size:.85rem;margin:18px 0 0">Ficou alguma dúvida? Escreva para <a href="mailto:contato@vivensi.app.br" style="color:#4f46e5;font-weight:700">contato@vivensi.app.br</a>.</p>
    </section>

</div>
</div>

<script>
(function () {
    var ua = navigator.userAgent || '';
    var isIOS = /iPhone|iPad|iPod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var isAndroid = /Android/i.test(ua);
    var instalado = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;

    // abas: começa pelo aparelho de quem está lendo
    var tabs = document.querySelectorAll('.ga-tab'), panels = document.querySelectorAll('.ga-panel');
    function abre(nome) {
        tabs.forEach(function (t) { t.setAttribute('aria-selected', t.getAttribute('data-tab') === nome ? 'true' : 'false'); });
        panels.forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== nome; });
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { abre(t.getAttribute('data-tab')); }); });
    abre(isIOS ? 'iphone' : (isAndroid ? 'android' : 'pc'));

    // botão "Instalar o app agora" quando o navegador oferece (Android e computador, Chrome/Edge)
    var btn = document.getElementById('ga-install'), ver = document.getElementById('ga-ver'), ok = document.getElementById('ga-instalado');
    if (instalado) { ver.hidden = true; ok.hidden = false; ok.textContent = 'Você já está usando o app da Vivensi.'; return; }
    var deferred = null;
    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferred = e;
        btn.hidden = false;
        ver.hidden = true;
    });
    btn.addEventListener('click', function () {
        if (!deferred) return;
        deferred.prompt();
        deferred.userChoice.then(function (c) {
            if (c.outcome === 'accepted') { btn.hidden = true; ok.hidden = false; }
            deferred = null;
        });
    });
    window.addEventListener('appinstalled', function () { btn.hidden = true; ver.hidden = true; ok.hidden = false; });
})();
</script>
@endsection

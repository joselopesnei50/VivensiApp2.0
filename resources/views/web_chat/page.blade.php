<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0f172a">
    <title>Fale com a Vivensi</title>
    <meta name="description" content="Tire suas dúvidas sobre o Vivensi agora ou agende uma demonstração de 20 minutos.">
    <meta property="og:title" content="Fale com a Vivensi">
    <meta property="og:description" content="Tire suas dúvidas agora ou agende uma demonstração de 20 minutos.">
    <meta property="og:image" content="{{ asset('img/novalogo.png') }}">
    <link rel="icon" href="{{ asset('img/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
    <style>
        *{box-sizing:border-box}
        html,body{margin:0;height:100%}
        body{font-family:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#0f172a;background:#eef1f8;
             background-image:radial-gradient(circle at 12% 18%,rgba(99,102,241,.14),transparent 42%),radial-gradient(circle at 88% 85%,rgba(56,189,248,.12),transparent 40%);}
        .cv{min-height:100%;display:flex;align-items:center;justify-content:center;gap:56px;padding:32px 24px;}
        .cv-intro{max-width:400px}
        .cv-logo{height:46px;width:auto;display:block;margin-bottom:28px}
        .cv-intro h1{font-family:'Plus Jakarta Sans',sans-serif;font-size:2.35rem;line-height:1.12;letter-spacing:-.02em;margin:0 0 14px}
        .cv-intro h1 span{color:#4f46e5}
        .cv-intro p{font-size:1.05rem;line-height:1.6;color:#475569;margin:0 0 26px}
        .cv-list{list-style:none;padding:0;margin:0 0 28px;display:grid;gap:14px}
        .cv-list li{display:flex;gap:12px;align-items:flex-start;font-size:.97rem;line-height:1.45;color:#334155}
        .cv-ico{flex:none;width:34px;height:34px;border-radius:10px;background:#fff;box-shadow:0 1px 3px rgba(15,23,42,.08);display:flex;align-items:center;justify-content:center;color:#4f46e5}
        .cv-list strong{display:block;color:#0f172a}
        .cv-note{font-size:.85rem;color:#64748b}
        .cv-note a{color:#4f46e5;font-weight:600;text-decoration:none}
        .cv-chat{width:420px;height:min(680px,calc(100vh - 64px));border-radius:20px;overflow:hidden;background:#fff;
                 box-shadow:0 30px 70px rgba(15,23,42,.18),0 2px 8px rgba(15,23,42,.06)}
        .cv-top{display:none}
        .cv-off{display:flex;flex-direction:column;justify-content:center;height:100%;padding:36px 30px;text-align:center}
        .cv-off h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.3rem;margin:0 0 10px}
        .cv-off p{color:#64748b;margin:0 0 22px;line-height:1.55}
        .cv-btn{display:block;padding:14px 18px;border-radius:12px;font-weight:700;text-decoration:none;margin-bottom:10px}
        .cv-btn.wa{background:#16a34a;color:#fff}
        .cv-btn.ag{background:#eef2ff;color:#4338ca}
        @media (max-width:900px){
            body{background:#fff}
            .cv{display:flex;flex-direction:column;gap:0;padding:0;height:100dvh;min-height:0;align-items:stretch}
            .cv-intro{display:none}
            .cv-top{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 16px;padding-top:max(10px,env(safe-area-inset-top));background:#fff;border-bottom:1px solid #e2e8f0;flex:none}
            .cv-top img{height:28px;width:auto}
            .cv-top span{font-size:.78rem;color:#64748b;text-align:right;line-height:1.3}
            .cv-chat{width:100%;flex:1;height:auto;min-height:0;border-radius:0;box-shadow:none}
        }
    </style>
</head>
<body>
<main class="cv">
    <header class="cv-top">
        <img src="{{ asset('img/novalogo.png') }}" alt="Vivensi">
        <span>Gestão para ONGs<br>e organizações sociais</span>
    </header>

    <section class="cv-intro" aria-label="Sobre o atendimento">
        <img class="cv-logo" src="{{ asset('img/novalogo.png') }}" alt="Vivensi">
        <h1>Fale com a <span>Vivensi</span> agora</h1>
        <p>Projetos, atendimentos e prestação de contas da sua organização no mesmo lugar. Tire suas dúvidas aqui mesmo, sem precisar instalar nada.</p>
        <ul class="cv-list">
            <li><span class="cv-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.8-.9L3 21l1.9-5.2A8.4 8.4 0 1 1 21 11.5z"/></svg></span>
                <span><strong>Resposta na hora</strong>O Bruno, nosso assistente, explica como funciona para o seu tipo de organização.</span></li>
            <li><span class="cv-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></span>
                <span><strong>Demonstração de 20 minutos</strong>Escolha um horário livre e já sai com a reunião marcada.</span></li>
            <li><span class="cv-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/></svg></span>
                <span><strong>Pessoas de verdade</strong>Quer falar com a equipe? É só pedir no chat.</span></li>
        </ul>
        <p class="cv-note">Prefere WhatsApp? <a href="https://wa.me/55{{ $waNumber }}?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener">Chame a gente por lá</a>.</p>
    </section>

    <div class="cv-chat">
        @if($enabled)
            @include('partials.web-chat', ['embedded' => true, 'origin' => $origin, 'ref' => $ref, 'greeting' => $greeting, 'waText' => $waText])
        @else
            <div class="cv-off">
                <h2>Vamos conversar?</h2>
                <p>Nosso chat está em pausa agora. Fale com a equipe pelo WhatsApp ou escolha um horário para a demonstração.</p>
                <a class="cv-btn wa" href="https://wa.me/55{{ $waNumber }}?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener">Falar pelo WhatsApp</a>
                <a class="cv-btn ag" href="{{ route('booking.index') }}">Agendar demonstração</a>
            </div>
        @endif
    </div>
</main>
</body>
</html>

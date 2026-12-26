{{--
    Barra de navegação embaixo, só no celular (até 768 px), como nos aplicativos.
    Os itens mudam pelo tipo de conta e respeitam o que a pessoa pode ver (TeamAccess).
    "Mais" abre o menu lateral completo; nada some do sistema.
--}}
@php
    $u = auth()->user();
    $can = fn (string $path) => \App\Support\TeamAccess::canSee(url($path));
    $items = [];
    if ($u->role === 'super_admin') {
        $items = [
            ['Início', 'fa-house', '/dashboard', ['dashboard', 'admin']],
            ['Suporte', 'fa-life-ring', '/admin/support', ['admin/support*', 'support*']],
            ['Pauta', 'fa-calendar-days', '/admin/blog-pauta', ['admin/blog-pauta*', 'admin/blog*']],
        ];
    } elseif ($u->role === 'credenciado') {
        $items = [
            ['Projetos', 'fa-folder-tree', '/credenciado', ['credenciado*']],
            ['Suporte', 'fa-life-ring', '/support', ['support*']],
        ];
    } else {
        $items[] = ['Início', 'fa-house', '/dashboard', ['dashboard']];
        $isNgo = $u->role === 'ngo' || optional($u->tenant)->type === 'ngo';
        foreach (array_filter([
            $isNgo ? ['Beneficiários', 'fa-hand-holding-heart', '/ngo/beneficiaries', ['ngo/beneficiaries*']] : null,
            ['Financeiro', 'fa-wallet', '/transactions', ['transactions*']],
            ['Projetos', 'fa-diagram-project', '/projects', ['projects*']],
            ['Suporte', 'fa-life-ring', '/support', ['support*']],
        ]) as $it) {
            if (count($items) >= 3) break;
            if ($can($it[2])) $items[] = $it;
        }
    }
    $unread = \App\Models\Notification::where('user_id', $u->id)->unread()->count();
    $isActive = fn (array $patterns) => collect($patterns)->contains(fn ($p) => request()->is($p));
@endphp
<nav id="bnav" class="bnav" aria-label="Navegação principal">
    @foreach($items as [$label, $icon, $href, $patterns])
        <a href="{{ url($href) }}" class="bnav-i {{ $isActive($patterns) ? 'on' : '' }}" @if($isActive($patterns)) aria-current="page" @endif>
            <span class="ic"><i class="fas {{ $icon }}"></i></span><span class="lb">{{ $label }}</span>
        </a>
    @endforeach
    <a href="{{ route('notifications.index') }}" class="bnav-i {{ request()->routeIs('notifications.*') ? 'on' : '' }}">
        <span class="ic"><i class="fas fa-bell"></i>@if($unread)<b class="bdg">{{ $unread > 9 ? '9+' : $unread }}</b>@endif</span><span class="lb">Avisos</span>
    </a>
    <button type="button" class="bnav-i" onclick="toggleSidebar()" aria-label="Abrir o menu completo">
        <span class="ic"><i class="fas fa-bars"></i></span><span class="lb">Mais</span>
    </button>
</nav>
<style>
    .bnav { display: none; }
    @media (max-width: 768px) {
        .bnav { display: flex; position: fixed; left: 10px; right: 10px; bottom: calc(10px + env(safe-area-inset-bottom, 0px)); z-index: 1040;
            height: 64px; padding: 0 6px; border-radius: 22px; align-items: stretch; justify-content: space-around;
            background: rgba(15, 23, 42, .92); border: 1px solid rgba(255, 255, 255, .09);
            box-shadow: 0 18px 40px -12px rgba(0, 0, 0, .55); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px); }
        .bnav-i { flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px;
            color: rgba(255, 255, 255, .55); text-decoration: none; background: none; border: 0; font: inherit; padding: 0; -webkit-tap-highlight-color: transparent; }
        .bnav-i .ic { position: relative; width: 44px; height: 28px; border-radius: 999px; display: flex; align-items: center; justify-content: center; font-size: 1.05rem; transition: background .2s, color .2s; }
        .bnav-i .lb { font-size: .66rem; font-weight: 700; letter-spacing: .1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
        .bnav-i.on { color: #fff; }
        .bnav-i.on .ic { background: rgba(99, 102, 241, .28); color: #c7d2fe; }
        .bnav-i:active .ic { transform: scale(.92); }
        .bnav-i .bdg { position: absolute; top: -4px; right: 2px; min-width: 17px; height: 17px; padding: 0 4px; border-radius: 999px; background: #ef4444; color: #fff;
            font-size: .6rem; font-weight: 900; display: flex; align-items: center; justify-content: center; border: 2px solid #0f172a; }
        [data-theme="light"] .bnav { background: rgba(255, 255, 255, .94); border-color: #e2e8f0; box-shadow: 0 18px 40px -14px rgba(15, 23, 42, .3); }
        [data-theme="light"] .bnav-i { color: #64748b; }
        [data-theme="light"] .bnav-i.on { color: #0f172a; }
        [data-theme="light"] .bnav-i.on .ic { background: #e0e7ff; color: #4338ca; }

        /* espaço para a barra: conteúdo e botões flutuantes sobem */
        .main-content { padding-bottom: calc(96px + env(safe-area-inset-bottom, 0px)) !important; }
        .vivensi-dock { bottom: calc(86px + env(safe-area-inset-bottom, 0px)) !important; }
        .bruce-fab { bottom: calc(86px + env(safe-area-inset-bottom, 0px)) !important; }
        #chat-window { bottom: calc(150px + env(safe-area-inset-bottom, 0px)) !important; }
        .pwa-install { bottom: calc(84px + env(safe-area-inset-bottom, 0px)) !important; }
        .vivensi-toast-wrap { bottom: calc(90px + env(safe-area-inset-bottom, 0px)) !important; }
        /* com o menu lateral aberto, a barra sai da frente */
        .sidebar.mobile-open ~ .bnav, body:has(.sidebar.mobile-open) .bnav { opacity: 0; pointer-events: none; }
    }
</style>

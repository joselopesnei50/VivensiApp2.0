<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('o manifesto do app é válido e aponta para ícones que existem', function () {
    $m = json_decode(file_get_contents(public_path('manifest.json')), true, 512, JSON_THROW_ON_ERROR);

    expect($m['name'])->toBe('Vivensi')
        ->and($m['display'])->toBe('standalone')
        ->and($m['start_url'])->toStartWith('/dashboard')
        ->and($m['scope'])->toBe('/');

    $sizes = [];
    foreach ($m['icons'] as $icon) {
        $path = public_path(ltrim($icon['src'], '/'));
        expect(file_exists($path))->toBeTrue();
        [$w, $h] = getimagesize($path);
        expect("{$w}x{$h}")->toBe($icon['sizes']);
        $sizes[] = $icon['sizes'] . ':' . $icon['purpose'];
    }
    expect($sizes)->toContain('192x192:any', '512x512:any', '512x512:maskable');
    expect(getimagesize(public_path('img/app/apple-touch-icon.png'))[0])->toBe(180);
});

it('o service worker nunca guarda páginas, só arquivos estáticos', function () {
    $sw = file_get_contents(public_path('sw.js'));

    // navegação: rede, e sem conexão a página offline (sem cache.put)
    expect($sw)->toContain("req.mode === 'navigate'")
        ->toContain("fetch(req).catch(() => caches.match(OFFLINE_URL))")
        ->toContain("if (req.method !== 'GET') return;")
        ->toContain('url.origin !== self.location.origin');
    // fora da caixa de arquivos compartilhados, só os arquivos estáticos são guardados
    $share = substr($sw, strpos($sw, '// ── Compartilhar para a Vivensi'), strpos($sw, "self.addEventListener('fetch'") - strpos($sw, '// ── Compartilhar para a Vivensi'));
    expect(substr_count(str_replace($share, '', $sw), 'c.put('))->toBe(1);
    // a caixa de compartilhados só recebe os arquivos que o celular mandou
    preg_match_all("#c\.put\('([^']+)'#", $share, $m);
    expect($m[1])->toBe(['/compartilhar/arquivo/', '/compartilhar/meta'])
        ->and($share)->toContain("caches.open(SHARE_CACHE)");
    expect(file_exists(public_path('offline.html')))->toBeTrue();
    expect(file_get_contents(public_path('offline.html')))->toContain('Sem conexão');
});

it('as telas de entrada e o painel carregam o app', function () {
    $this->get('/login')->assertOk()
        ->assertSee('manifest.json', false)
        ->assertSee("register('/sw.js'", false)
        ->assertDontSee('id="pwa-install"', false);

    $user = User::factory()->create(['role' => 'super_admin', 'two_factor_confirmed_at' => now()]);
    session(['2fa_verified' => true]);
    $this->actingAs($user)->get('/admin/blog-pauta')->assertOk()
        ->assertSee('manifest.json', false)
        ->assertSee('id="pwa-install"', false)
        ->assertSee('Instale o app Vivensi');
});

it('a abertura do app está nas telas de entrada e no painel, desligada no navegador comum', function () {
    $m = json_decode(file_get_contents(public_path('manifest.json')), true);
    expect($m['background_color'])->toBe('#08347a');

    $html = $this->get('/login')->assertOk()->getContent();
    expect($html)->toContain('id="app-splash"')
        ->toContain("matchMedia('(display-mode: standalone)')")
        ->toContain('html.app-splash-on #app-splash { display: flex; }')
        ->not->toContain('<html class="app-splash-on"');

    $user = User::factory()->create(['role' => 'super_admin', 'two_factor_confirmed_at' => now()]);
    session(['2fa_verified' => true]);
    $this->actingAs($user)->get('/admin/blog-pauta')->assertOk()->assertSee('id="app-splash"', false);
});

it('barra de navegação do celular: itens certos para cada tipo de conta', function () {
    $tenant = \App\Models\Tenant::factory()->create(['type' => 'ngo', 'subscription_status' => 'active']);
    $gestor = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ngo', 'status' => 'active']);
    $colab = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'employee', 'status' => 'active']);
    $labels = function (string $html) {
        preg_match('#<nav id="bnav".*?</nav>#s', $html, $m);
        preg_match_all('#<span class="lb">([^<]+)</span>#', $m[0] ?? '', $l);
        return $l[1];
    };

    $html = $this->actingAs($gestor)->get('/dashboard')->assertOk()->getContent();
    expect($labels($html))->toBe(['Início', 'Beneficiários', 'Financeiro', 'Avisos', 'Mais'])
        ->and($html)->toMatch('#class="bnav-i on"\s+aria-current="page"#');

    // colaborador não vê o financeiro: a barra mostra o que ele pode abrir
    $html = $this->actingAs($colab)->get('/dashboard')->assertOk()->getContent();
    expect($labels($html))->toBe(['Início', 'Beneficiários', 'Projetos', 'Avisos', 'Mais']);

    $admin = User::factory()->create(['role' => 'super_admin', 'two_factor_confirmed_at' => now()]);
    session(['2fa_verified' => true]);
    $html = $this->actingAs($admin)->get('/admin/blog-pauta')->assertOk()->getContent();
    expect($labels($html))->toBe(['Início', 'Suporte', 'Pauta', 'Avisos', 'Mais']);

    \App\Models\Notification::toUsers([$gestor->id], 'Teste', 'x');
    expect($this->actingAs($gestor)->get('/dashboard')->getContent())->toContain('<b class="bdg">1</b>');
});

it('o ícone do app tem atalhos para telas que existem', function () {
    $m = json_decode(file_get_contents(public_path('manifest.json')), true);
    expect(collect($m['shortcuts'])->pluck('name')->all())->toBe(['Beneficiários', 'Financeiro', 'Avisos', 'Suporte']);
    $routes = collect(app('router')->getRoutes()->getRoutes())->map(fn ($r) => '/' . ltrim($r->uri(), '/'));
    foreach ($m['shortcuts'] as $sc) {
        expect($routes)->toContain(parse_url($sc['url'], PHP_URL_PATH));
        expect(getimagesize(public_path(ltrim($sc['icons'][0]['src'], '/')))[0])->toBe(192);
    }
});


it('celular: o painel ajusta linhas e tabelas que não cabem; o computador não muda', function () {
    $t = \App\Models\Tenant::factory()->create(['type' => 'ngo', 'subscription_status' => 'active']);
    $u = User::factory()->create(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active']);

    $html = $this->actingAs($u)->get('/transactions/create')->assertOk()->getContent();
    expect($html)->toContain('vv-tscroll')
        ->toContain('var MAX = 768')
        ->toContain('if (window.innerWidth > MAX) return;')
        ->toMatch('#class="tx-actions"#');

    $this->get('/login')->assertOk()->assertDontSee('vv-tscroll');

    // botões destacados podem quebrar linha no celular em vez de cortar o texto
    expect(file_get_contents(public_path('css/design-system.css')))
        ->toMatch('#@media \(max-width: 576px\) \{\s*\.btn-premium \{ white-space: normal;#');
});

it('celular: calendários usam uma coluna só e o chat mostra lista ou conversa', function () {
    expect(file_get_contents(resource_path('views/tasks/calendar.blade.php')))->toContain('.cal2-wrap { grid-template-columns: minmax(0, 1fr); }')
        ->and(file_get_contents(resource_path('views/manager/schedule.blade.php')))->toContain('.ms-wrap { grid-template-columns: minmax(0, 1fr); }');

    $chat = file_get_contents(resource_path('views/whatsapp/chat.blade.php'));
    expect($chat)->toContain('class="chat-back"')
        ->toContain("document.body.classList.add('chat-open')")
        ->toContain('body.chat-open .crm-layout > .chat-main { display: flex;');
});

it('proteção de leitura: o painel corrige só texto quase invisível e refaz ao trocar o tema', function () {
    $t = \App\Models\Tenant::factory()->create(['type' => 'ngo', 'subscription_status' => 'active']);
    $u = User::factory()->create(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active']);

    $html = $this->actingAs($u)->get('/ngo/donors')->assertOk()->getContent();
    expect($html)->toContain('var MIN_SMALL = 2.2, MIN_BIG = 3;')
        ->toContain("attributeFilter: ['data-theme']")
        ->toContain("document.querySelector('.main-content')");

    $this->get('/login')->assertOk()->assertDontSee('MIN_SMALL', false);
});

it('sem internet: a tela "Sem conexão" lança despesa e guarda só no aparelho', function () {
    $off = file_get_contents(public_path('offline.html'));
    expect($off)->toContain('Lançar despesa sem internet')
        ->toContain('<script src="/js/despesas-offline.js"></script>')
        ->toContain('capture="environment"')
        ->toContain("if (!u || !u.id) return;");   // só se alguém já entrou neste aparelho

    $js = file_get_contents(public_path('js/despesas-offline.js'));
    expect($js)->toContain("var CACHE = 'despesas-offline';")   // não começa com "vivensi-": a limpeza do app não apaga
        ->toContain('user: u.id')
        ->not->toContain('fetch(');                           // nada é enviado sozinho

    $sw = file_get_contents(public_path('sw.js'));
    expect($sw)->toContain("'/js/despesas-offline.js'")->toMatch("/const PRECACHE = \\[OFFLINE_URL, '\\/js\\/despesas-offline.js'/");
});

it('com internet: o painel avisa das despesas guardadas e só para quem pode lançar', function () {
    $t = \App\Models\Tenant::factory()->create(['type' => 'ngo', 'subscription_status' => 'active']);
    $ngo = User::factory()->create(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active']);

    $html = $this->actingAs($ngo)->get('/transactions/create')->assertOk()->getContent();
    expect($html)->toContain('js/despesas-offline.js')
        ->toContain("localStorage.setItem('vv-user', JSON.stringify({ id: USER }))")
        ->toContain('var USER = ' . $ngo->id . ';')
        ->toContain('despesas guardadas sem internet')
        ->toContain("if (!r || r.meta.user !== USER) return;")          // despesa de outra pessoa não preenche
        ->toContain("sessionStorage.setItem('vv-rascunho-enviando'");   // sai do celular só depois de salvar

    // equipe não lança despesa: marca o aparelho, mas não mostra o aviso
    $employee = User::factory()->create(['tenant_id' => $t->id, 'role' => 'employee', 'status' => 'active']);
    $html = $this->actingAs($employee)->get('/dashboard')->getContent();
    expect($html)->toContain("localStorage.setItem('vv-user'")->not->toContain('id="rd-wait"');
});

it('nova versão: o servidor informa a versão no ar e o painel avisa quando muda', function () {
    \App\Support\AppVersion::forget();
    $v = \App\Support\AppVersion::current();

    $r = $this->getJson('/app-versao')->assertOk()->assertExactJson(['v' => $v]);
    expect($r->headers->get('Cache-Control'))->toContain('no-store');
    expect($v)->toMatch('/^([0-9a-f]{12}|t\d+)$/');          // commit do deploy (ou data do sw.js sem Git)

    $t = \App\Models\Tenant::factory()->create(['type' => 'ngo', 'subscription_status' => 'active']);
    $u = User::factory()->create(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active']);
    $html = $this->actingAs($u)->get('/dashboard')->assertOk()->getContent();
    expect($html)->toContain('id="vv-update"')
        ->toContain('var V = ' . json_encode($v))
        ->toContain("fetch('/app-versao'")
        ->not->toContain('setTimeout(function () { location.reload()');  // nunca recarrega sozinho

    $this->get('/login')->assertDontSee('id="vv-update"', false);
});

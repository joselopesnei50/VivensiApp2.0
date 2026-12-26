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
    expect(substr_count($sw, 'c.put('))->toBe(1);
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


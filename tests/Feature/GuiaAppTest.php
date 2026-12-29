<?php

/**
 * Guia público do app (vivensi.app.br/app): link dos e-mails para os clientes.
 */

it('abre sem login, com os passos de instalar e o que o app faz', function () {
    $this->get('/app')->assertOk()
        ->assertSee('A Vivensi agora é um app no seu celular')
        ->assertSee('Como instalar')
        ->assertSee('Adicionar à Tela de Início')
        ->assertSee('Instalar app')
        ->assertSee('Lançar despesa sem internet')
        ->assertSee('Mostrar QR na tela')
        ->assertSee('Dúvidas comuns');
});

it('oferece instalar direto da página (manifesto e service worker do app)', function () {
    $this->get('/app')->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee("register('/sw.js'", false)
        ->assertSee('beforeinstallprompt', false)
        ->assertSee('id="ga-install"', false);
});

it('quem está logado também vê o guia', function () {
    $t = \App\Models\Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $u = \App\Models\User::factory()->create(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active']);
    $this->actingAs($u)->get('/app')->assertOk()->assertSee('Como instalar');
});

<?php

use App\Models\Tenant;
use App\Models\User;

/**
 * Auditoria de isolamento 13/12/2026: a Vivensi não mexe em conta de
 * cliente pela tela da equipe nem pelo bot do sistema, e a exportação
 * "meus dados" leva só os dados da pessoa.
 */
function iaCtx(): array
{
    $matriz = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo', 'name' => 'Vivensi Matriz']);
    $admin  = User::factory()->create(['tenant_id' => $matriz->id, 'role' => 'super_admin', 'phone' => null]);
    $time   = User::factory()->create(['tenant_id' => $matriz->id, 'role' => 'manager', 'is_platform_team' => true, 'name' => 'Pessoa do Time']);
    $cli    = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $dona   = User::factory()->create(['tenant_id' => $cli->id, 'role' => 'ngo', 'name' => 'Dona Cliente', 'email' => 'dona@cliente.org', 'phone' => '16911112222']);

    return [$admin, $time, $dona];
}

function iaAs($test, User $u)
{
    return $test->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)->actingAs($u, 'web');
}

it('super admin não remove conta de cliente pela tela da equipe', function () {
    [$admin, $time, $dona] = iaCtx();

    iaAs($this, $admin)->delete('/admin/team/' . $dona->id)->assertNotFound();
    expect(User::withoutGlobalScopes()->find($dona->id))->not->toBeNull();

    iaAs($this, $admin)->delete('/admin/team/' . $time->id)->assertRedirect();
    expect(User::withoutGlobalScopes()->find($time->id))->toBeNull();
});

it('o bot do sistema não mostra nem troca o WhatsApp de cliente', function () {
    [$admin, $time, $dona] = iaCtx();

    iaAs($this, $admin)->get('/admin/bot')
        ->assertOk()
        ->assertSee('Pessoa do Time')
        ->assertDontSee('Dona Cliente')->assertDontSee('dona@cliente.org')->assertDontSee('16911112222');

    iaAs($this, $admin)->post('/admin/bot/users/' . $dona->id . '/phone', ['phone' => '16999998888'])->assertNotFound();
    expect(User::withoutGlobalScopes()->find($dona->id)->phone)->toBe('16911112222');

    iaAs($this, $admin)->post('/admin/bot/users/' . $time->id . '/phone', ['phone' => '16977776666'])->assertRedirect();
    expect(User::withoutGlobalScopes()->find($time->id)->phone)->toBe('16977776666');
});

it('exportação de meus dados funciona e leva só os dados da pessoa', function () {
    [$admin, $time, $dona] = iaCtx();
    $colega = User::factory()->create(['tenant_id' => $dona->tenant_id, 'role' => 'employee', 'name' => 'Colega']);
    $chat = \App\Models\WhatsappChat::factory()->create(['tenant_id' => $dona->tenant_id]);
    \Illuminate\Support\Facades\DB::table('whatsapp_messages')->insert(['tenant_id' => $dona->tenant_id, 'chat_id' => $chat->id, 'message_id' => 'm1', 'content' => 'MENSAGEM-DA-ORGANIZACAO', 'direction' => 'outbound', 'created_at' => now(), 'updated_at' => now()]);

    $resp = iaAs($this, $colega)->get('/profile/export')->assertOk();
    $json = $resp->json();

    expect($json['titular']['nome'])->toBe('Colega')
        ->and($json)->not->toHaveKey('mensagens_whatsapp')
        ->and($resp->getContent())->not->toContain('MENSAGEM-DA-ORGANIZACAO');
});

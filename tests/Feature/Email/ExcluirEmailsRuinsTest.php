<?php

use App\Models\EmailContact;
use App\Models\EmailContactList;
use App\Models\EmailSuppression;
use App\Models\Tenant;
use App\Models\User;

/**
 * Super admin › Listas: e-mails ruins (inválidos na verificação ou bounce da
 * AWS) podem ser excluídos um a um ou todos de uma vez.
 */

function listaComStatus(array $contatos): EmailContactList
{
    $tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    $list = EmailContactList::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id, 'name' => 'Lista ruins', 'opt_in_confirmed' => true, 'opt_in_confirmed_at' => now(),
    ]);
    foreach ($contatos as $email => $status) {
        EmailContact::withoutGlobalScopes()->create([
            'email_contact_list_id' => $list->id, 'tenant_id' => $tenant->id,
            'email' => $email, 'status' => $status, 'added_at' => now(),
        ]);
    }
    return $list;
}

function superAdminDa(EmailContactList $list): User
{
    return User::factory()->create(['tenant_id' => $list->tenant_id, 'role' => 'super_admin']);
}

function contatosDa(EmailContactList $list): array
{
    return EmailContact::withoutGlobalScopes()->where('email_contact_list_id', $list->id)
        ->orderBy('email')->pluck('status', 'email')->all();
}

it('exclui de uma vez inválidos e bounces e mantém ativos e descadastrados', function () {
    $list = listaComStatus([
        'bom@ok.org'    => 'active',
        'ruim@ok.org'   => 'invalid',
        'volta@ok.org'  => 'bounced',
        'saiu@ok.org'   => 'unsubscribed',
    ]);
    EmailSuppression::suppress('volta@ok.org', EmailSuppression::REASON_HARD_BOUNCE);

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)
        ->actingAs(superAdminDa($list))
        ->delete(route('admin.email_campaigns.lists.purge_bad', $list))
        ->assertRedirect(route('admin.email_campaigns.lists.show', $list))
        ->assertSessionHas('success', fn ($m) => str_contains($m, '2 e-mail(s)'));

    expect(contatosDa($list))->toBe(['bom@ok.org' => 'active', 'saiu@ok.org' => 'unsubscribed']);
    // o bounce continua bloqueado para sempre, mesmo fora da lista
    expect(EmailSuppression::where('email', 'volta@ok.org')->exists())->toBeTrue();
});

it('remover um e-mail ruim exclui de verdade; um contato ativo só é descadastrado', function () {
    $list = listaComStatus(['bom@ok.org' => 'active', 'ruim@ok.org' => 'invalid']);
    $ruim = EmailContact::withoutGlobalScopes()->where('email', 'ruim@ok.org')->first();
    $bom  = EmailContact::withoutGlobalScopes()->where('email', 'bom@ok.org')->first();
    $admin = superAdminDa($list);

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)
        ->actingAs($admin)
        ->delete(route('admin.email_campaigns.lists.contacts.remove', [$list, $ruim]))
        ->assertSessionHas('success', 'E-mail ruim excluído da lista.');

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)
        ->actingAs($admin)
        ->delete(route('admin.email_campaigns.lists.contacts.remove', [$list, $bom]));

    expect(contatosDa($list))->toBe(['bom@ok.org' => 'unsubscribed']);
});

it('a tela mostra o botão, o filtro "Ver só os ruins" e filtra a tabela', function () {
    $list = listaComStatus(['bom@ok.org' => 'active', 'ruim@ok.org' => 'invalid', 'volta@ok.org' => 'bounced']);
    $admin = superAdminDa($list);

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)
        ->actingAs($admin)
        ->get(route('admin.email_campaigns.lists.show', $list))
        ->assertOk()
        ->assertSee('Excluir 2 e-mail(s) ruim(ns)')
        ->assertSee('Ver só os ruins (2)')
        ->assertSee('bom@ok.org');

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)
        ->actingAs($admin)
        ->get(route('admin.email_campaigns.lists.show', [$list, 'filtro' => 'ruins']))
        ->assertOk()
        ->assertSee('ruim@ok.org')
        ->assertSee('volta@ok.org')
        ->assertDontSee('bom@ok.org');
});

it('sem e-mails ruins o botão não aparece', function () {
    $list = listaComStatus(['bom@ok.org' => 'active']);

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)
        ->actingAs(superAdminDa($list))
        ->get(route('admin.email_campaigns.lists.show', $list))
        ->assertOk()
        ->assertDontSee('e-mail(s) ruim(ns)')
        ->assertDontSee('Ver só os ruins');
});

it('não exclui e-mails de lista de outra organização', function () {
    $list  = listaComStatus(['ruim@ok.org' => 'invalid']);
    $outra = listaComStatus(['x@ok.org' => 'active']);
    $intruso = User::factory()->create(['tenant_id' => $outra->tenant_id, 'role' => 'ngo_admin']);

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)
        ->actingAs($intruso)
        ->delete(route('admin.email_campaigns.lists.purge_bad', $list));

    expect(contatosDa($list))->toBe(['ruim@ok.org' => 'invalid']);
});

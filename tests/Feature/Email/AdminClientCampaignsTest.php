<?php

use App\Jobs\SendOwnCampaignBatchJob;
use App\Models\AdminAuditLog;
use App\Models\EmailCampaign;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/**
 * Campanhas dos clientes no painel do super admin: organização visível,
 * filtro, só consulta (sem editar/duplicar/excluir/disparar), pausa de
 * emergência registrada e aba de campanhas nos Logs de E-mail.
 */
function ccCtx(): array
{
    $vivensi = Tenant::factory()->create(['subscription_status' => 'active', 'name' => 'Vivensi Matriz']);
    $admin = User::factory()->create(['tenant_id' => $vivensi->id, 'role' => 'super_admin']);
    $cliente = Tenant::factory()->create(['subscription_status' => 'active', 'name' => 'Instituto Girassol Fictício']);
    $dono = User::factory()->create(['tenant_id' => $cliente->id, 'role' => 'ngo']);

    return [$vivensi, $admin, $cliente, $dono];
}

function ccCampaign(Tenant $tenant, User $by, array $attrs = []): EmailCampaign
{
    return EmailCampaign::withoutGlobalScopes()->create(array_merge([
        'tenant_id' => $tenant->id,
        'created_by' => $by->id,
        'name' => 'Campanha '.$tenant->name,
        'subject' => 'Assunto de '.$tenant->name,
        'html_content' => '<p>Conteúdo de '.$tenant->name.'</p>',
        'audience_type' => 'manual',
        'manual_emails' => json_encode([['email' => 'doador@exemplo.org', 'name' => 'Doador']]),
        'delivery_driver' => 'own',
        'status' => 'draft',
    ], $attrs));
}

function ccAs($test, User $admin)
{
    return $test->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)->actingAs($admin);
}

it('lista mostra a organização de cada campanha e marca as de clientes como só consulta', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    ccCampaign($vivensi, $admin, ['name' => 'Newsletter Vivensi']);
    ccCampaign($cliente, $dono, ['name' => 'Natal Solidário']);

    ccAs($this, $admin)->get(route('admin.email_campaigns.index'))
        ->assertOk()
        ->assertSee('Organização')
        ->assertSee('Newsletter Vivensi')
        ->assertSee('Natal Solidário')
        ->assertSee('Instituto Girassol Fictício')
        ->assertSee('Só consulta');
});

it('filtra por Vivensi, por clientes e por uma organização', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    $outro = Tenant::factory()->create(['subscription_status' => 'active', 'name' => 'Associação Ipê Fictícia']);
    $donoOutro = User::factory()->create(['tenant_id' => $outro->id, 'role' => 'ngo']);
    ccCampaign($vivensi, $admin, ['name' => 'Newsletter Vivensi']);
    ccCampaign($cliente, $dono, ['name' => 'Natal Solidário']);
    ccCampaign($outro, $donoOutro, ['name' => 'Bazar do Ipê']);

    ccAs($this, $admin)->get(route('admin.email_campaigns.index', ['origem' => 'vivensi']))
        ->assertOk()->assertSee('Newsletter Vivensi')->assertDontSee('Natal Solidário')->assertDontSee('Bazar do Ipê');

    ccAs($this, $admin)->get(route('admin.email_campaigns.index', ['origem' => 'clientes']))
        ->assertOk()->assertDontSee('Newsletter Vivensi')->assertSee('Natal Solidário')->assertSee('Bazar do Ipê');

    ccAs($this, $admin)->get(route('admin.email_campaigns.index', ['org' => $outro->id]))
        ->assertOk()->assertDontSee('Natal Solidário')->assertSee('Bazar do Ipê');
});

it('campanha sem organização conta como da Vivensi', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    ccCampaign($vivensi, $admin, ['name' => 'Antiga sem tenant', 'tenant_id' => null]);

    ccAs($this, $admin)->get(route('admin.email_campaigns.index', ['origem' => 'vivensi']))
        ->assertOk()->assertSee('Antiga sem tenant');
    ccAs($this, $admin)->get(route('admin.email_campaigns.index', ['origem' => 'clientes']))
        ->assertOk()->assertDontSee('Antiga sem tenant');
});

it('não deixa o super admin disparar, editar, duplicar ou excluir campanha de cliente', function () {
    Queue::fake();
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    $c = ccCampaign($cliente, $dono);
    $show = route('admin.email_campaigns.show', $c);

    ccAs($this, $admin)->post(route('admin.email_campaigns.send', $c))
        ->assertRedirect($show)->assertSessionHas('error');
    ccAs($this, $admin)->get(route('admin.email_campaigns.edit', $c))
        ->assertRedirect($show);
    ccAs($this, $admin)->put(route('admin.email_campaigns.update', $c), [
        'name' => 'Trocado', 'subject' => 'Trocado', 'html_content' => '<p>x</p>', 'audience_type' => 'manual',
    ])->assertRedirect($show);
    ccAs($this, $admin)->post(route('admin.email_campaigns.duplicate', $c))
        ->assertRedirect($show);
    ccAs($this, $admin)->delete(route('admin.email_campaigns.destroy', $c))
        ->assertRedirect($show);

    $c->refresh();
    expect($c->status)->toBe('draft')
        ->and($c->subject)->toBe('Assunto de Instituto Girassol Fictício')
        ->and(EmailCampaign::withoutGlobalScopes()->count())->toBe(1);
    Queue::assertNothingPushed();
});

it('as campanhas da Vivensi continuam com todas as ações', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    $c = ccCampaign($vivensi, $admin);

    ccAs($this, $admin)->get(route('admin.email_campaigns.edit', $c))->assertOk()->assertSee('Editar Campanha');
    ccAs($this, $admin)->post(route('admin.email_campaigns.duplicate', $c))->assertRedirect();
    expect(EmailCampaign::withoutGlobalScopes()->count())->toBe(2);

    ccAs($this, $admin)->get(route('admin.email_campaigns.show', $c))
        ->assertOk()->assertSee('Duplicar')->assertSee('Disparar Agora')->assertDontSee('Só para consulta');
});

it('detalhe da campanha do cliente mostra o conteúdo e o aviso, sem botões de ação', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    $c = ccCampaign($cliente, $dono);

    ccAs($this, $admin)->get(route('admin.email_campaigns.show', $c))
        ->assertOk()
        ->assertSee('Campanha de Instituto Girassol Fictício')
        ->assertSee('Só para consulta')
        ->assertSee('Conteúdo de Instituto Girassol Fictício')
        ->assertDontSee('Disparar Agora')
        ->assertDontSee(route('admin.email_campaigns.duplicate', $c))
        ->assertDontSee(route('admin.email_campaigns.edit', $c));
});

it('pausa de emergência na campanha do cliente fica registrada e pode ser retomada', function () {
    Queue::fake();
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    $c = ccCampaign($cliente, $dono, ['status' => 'sending', 'recipient_count' => 40]);

    ccAs($this, $admin)->get(route('admin.email_campaigns.show', $c))->assertSee('Pausa de emergência');

    ccAs($this, $admin)->post(route('admin.email_campaigns.pause', $c))
        ->assertRedirect()->assertSessionHas('success');
    $c->refresh();
    expect($c->status)->toBe('paused')
        ->and($c->error_message)->toContain('Pausada pela equipe Vivensi');

    $log = AdminAuditLog::where('action', 'email_campaign.emergency_pause')->firstOrFail();
    expect((int) $log->target_id)->toBe($c->id)
        ->and((int) $log->admin_id)->toBe($admin->id)
        ->and($log->context['tenant_name'])->toBe('Instituto Girassol Fictício');

    ccAs($this, $admin)->post(route('admin.email_campaigns.resume', $c))
        ->assertRedirect()->assertSessionHas('success');
    expect($c->refresh()->status)->toBe('sending');
    Queue::assertPushed(SendOwnCampaignBatchJob::class);
    expect(AdminAuditLog::where('action', 'email_campaign.emergency_resume')->count())->toBe(1);
});

it('pausar campanha da própria Vivensi não gera registro de emergência', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    $c = ccCampaign($vivensi, $admin, ['status' => 'sending']);

    ccAs($this, $admin)->post(route('admin.email_campaigns.pause', $c))->assertRedirect();
    expect($c->refresh()->error_message)->toContain('Pausada manualmente')
        ->and(AdminAuditLog::where('action', 'like', 'email_campaign.%')->count())->toBe(0);
});

it('logs de e-mail têm a aba de campanhas com a organização, sem rascunhos', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    ccCampaign($cliente, $dono, ['name' => 'Natal Solidário', 'status' => 'sent', 'sent_at' => now(), 'recipient_count' => 1234]);
    ccCampaign($cliente, $dono, ['name' => 'Rascunho do cliente']);
    ccCampaign($vivensi, $admin, ['name' => 'Newsletter Vivensi', 'status' => 'sending']);

    ccAs($this, $admin)->get(route('admin.email_logs', ['tipo' => 'campanhas']))
        ->assertOk()
        ->assertSee('Campanhas (todas as organizações)')
        ->assertSee('Natal Solidário')
        ->assertSee('Instituto Girassol Fictício')
        ->assertSee('1.234')
        ->assertSee('Newsletter Vivensi')
        ->assertDontSee('Rascunho do cliente');

    ccAs($this, $admin)->get(route('admin.email_logs'))
        ->assertOk()
        ->assertSee('E-mails automáticos')
        ->assertDontSee('Natal Solidário');
});

it('quem não é super admin não vê as campanhas dos clientes', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    ccCampaign($cliente, $dono);

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)->actingAs($dono)
        ->get(route('admin.email_campaigns.index'))->assertForbidden();
    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)->actingAs($dono)
        ->get(route('admin.email_logs', ['tipo' => 'campanhas']))->assertForbidden();
});

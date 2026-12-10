<?php

use App\Jobs\SendOwnCampaignBatchJob;
use App\Models\AdminAuditLog;
use App\Models\EmailCampaign;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/**
 * Campanhas dos clientes são dados das organizações: o super admin não vê
 * nome, assunto, conteúdo nem destinatários, e não mexe nelas. Fica só o
 * operacional (organização, data, quantidade, status) e a pausa de emergência.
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

it('lista de campanhas do super admin mostra só as da Vivensi', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    ccCampaign($vivensi, $admin, ['name' => 'Newsletter Vivensi']);
    ccCampaign($vivensi, $admin, ['name' => 'Antiga sem tenant', 'tenant_id' => null]);
    ccCampaign($cliente, $dono, ['name' => 'Natal Solidário', 'subject' => 'Ajude 120 famílias']);

    ccAs($this, $admin)->get(route('admin.email_campaigns.index'))
        ->assertOk()
        ->assertSee('Newsletter Vivensi')
        ->assertSee('Antiga sem tenant')
        ->assertDontSee('Natal Solidário')
        ->assertDontSee('Ajude 120 famílias');
});

it('campanha de cliente não existe para o painel admin: detalhe e ações dão 404', function () {
    Queue::fake();
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    $c = ccCampaign($cliente, $dono);

    ccAs($this, $admin)->get(route('admin.email_campaigns.show', $c))->assertNotFound();
    ccAs($this, $admin)->get(route('admin.email_campaigns.edit', $c))->assertNotFound();
    ccAs($this, $admin)->put(route('admin.email_campaigns.update', $c), [
        'name' => 'Trocado', 'subject' => 'Trocado', 'html_content' => '<p>x</p>', 'audience_type' => 'manual',
    ])->assertNotFound();
    ccAs($this, $admin)->post(route('admin.email_campaigns.duplicate', $c))->assertNotFound();
    ccAs($this, $admin)->post(route('admin.email_campaigns.send', $c))->assertNotFound();
    ccAs($this, $admin)->post(route('admin.email_campaigns.stats', $c))->assertNotFound();
    ccAs($this, $admin)->get(route('admin.email_campaigns.debug_stats', $c))->assertNotFound();
    ccAs($this, $admin)->delete(route('admin.email_campaigns.destroy', $c))->assertNotFound();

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
        ->assertOk()->assertSee('Duplicar')->assertSee('Disparar Agora')->assertSee('Conteúdo de Vivensi Matriz', false);
});

it('pausa de emergência na campanha do cliente fica registrada, sem conteúdo no log, e pode ser retomada', function () {
    Queue::fake();
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    $c = ccCampaign($cliente, $dono, ['status' => 'sending', 'recipient_count' => 40, 'subject' => 'Assunto sigiloso do cliente']);

    ccAs($this, $admin)->from(route('admin.email_logs', ['tipo' => 'campanhas']))
        ->post(route('admin.email_campaigns.pause', $c))
        ->assertRedirect(route('admin.email_logs', ['tipo' => 'campanhas']))->assertSessionHas('success');
    $c->refresh();
    expect($c->status)->toBe('paused')
        ->and($c->error_message)->toContain('Pausada pela equipe Vivensi');

    $log = AdminAuditLog::where('action', 'email_campaign.emergency_pause')->firstOrFail();
    expect((int) $log->target_id)->toBe($c->id)
        ->and((int) $log->admin_id)->toBe($admin->id)
        ->and($log->context['tenant_name'])->toBe('Instituto Girassol Fictício')
        ->and(json_encode($log->context, JSON_UNESCAPED_UNICODE))->not->toContain('Assunto sigiloso')
        ->and($log->target_name)->not->toContain('Campanha Instituto');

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

it('logs de e-mail mostram das campanhas de clientes só organização, data, quantidade e status', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    $natal = ccCampaign($cliente, $dono, ['name' => 'Natal Solidário', 'subject' => 'Ajude 120 famílias', 'status' => 'sending', 'sent_at' => now(), 'recipient_count' => 1234]);
    ccCampaign($cliente, $dono, ['name' => 'Rascunho do cliente']);
    ccCampaign($vivensi, $admin, ['name' => 'Newsletter Vivensi', 'status' => 'sent', 'sent_at' => now()]);

    $html = ccAs($this, $admin)->get(route('admin.email_logs', ['tipo' => 'campanhas']))
        ->assertOk()
        ->assertSee('Instituto Girassol Fictício')
        ->assertSee('1.234')
        ->assertSee('Conteúdo da organização')
        ->assertSee('Pausa de emergência')
        ->assertSee('Newsletter Vivensi')
        ->assertDontSee('Natal Solidário')
        ->assertDontSee('Ajude 120 famílias')
        ->assertDontSee('Rascunho do cliente')
        ->getContent();
    expect($html)->not->toContain(route('admin.email_campaigns.show', $natal).'"');

    ccAs($this, $admin)->get(route('admin.email_logs'))
        ->assertOk()->assertSee('E-mails automáticos')->assertDontSee('Instituto Girassol Fictício');
});

it('painel inicial do super admin não mostra campanhas de clientes', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    ccCampaign($cliente, $dono, ['name' => 'Natal Solidário', 'subject' => 'Ajude 120 famílias']);
    ccCampaign($vivensi, $admin, ['name' => 'Newsletter Vivensi']);

    ccAs($this, $admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Newsletter Vivensi')
        ->assertDontSee('Natal Solidário')
        ->assertDontSee('Ajude 120 famílias');
});

it('quem não é super admin não acessa as telas de campanhas do admin', function () {
    [$vivensi, $admin, $cliente, $dono] = ccCtx();
    ccCampaign($cliente, $dono);

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)->actingAs($dono)
        ->get(route('admin.email_campaigns.index'))->assertForbidden();
    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)->actingAs($dono)
        ->get(route('admin.email_logs', ['tipo' => 'campanhas']))->assertForbidden();
});

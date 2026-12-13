<?php

use App\Models\MarketingPlan;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappChat;
use App\Support\PiiMask;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

/**
 * Os dados das organizações são delas (auditoria 12/12/2026). O super admin
 * não pode ver nem mexer em dados de clientes pelas telas das organizações.
 * O primeiro teste abre TODAS as páginas GET autenticadas como super admin e
 * procura dados marcados de uma organização cliente: protege também telas
 * novas que esquecerem o filtro de organização.
 */
function sadCtx(): array
{
    $viv = Tenant::factory()->create(['subscription_status' => 'active', 'name' => 'Vivensi Matriz', 'type' => 'ngo']);
    $admin = User::factory()->create(['tenant_id' => $viv->id, 'role' => 'super_admin', 'name' => 'Admin Vivensi']);
    $cli = Tenant::factory()->create(['subscription_status' => 'active', 'name' => 'Org Cliente', 'type' => 'ngo']);
    $dono = User::factory()->create(['tenant_id' => $cli->id, 'role' => 'ngo', 'name' => 'Dona da Org']);

    return [$viv, $admin, $cli, $dono];
}

/** Cria registro direto (sem eventos), já na organização informada. */
function sadMk(string $cls, int $tenantId, array $attrs)
{
    $m = new $cls;
    $m->forceFill(array_merge(['tenant_id' => $tenantId], $attrs));
    $m->saveQuietly();

    return $m;
}

function sadSocial(Tenant $cli, User $dono): array
{
    $acc = sadMk(SocialAccount::class, $cli->id, ['page_id' => 'p1', 'page_name' => 'SENTX-PAGINA-SOCIAL', 'access_token' => 'tok', 'platform' => 'facebook', 'is_active' => true]);
    $post = sadMk(ScheduledPost::class, $cli->id, ['social_account_id' => $acc->id, 'user_id' => $dono->id, 'platform' => 'facebook', 'caption' => 'SENTX-POST-AGENDADO', 'scheduled_at' => now()->addDay(), 'status' => 'scheduled']);

    return [$acc, $post];
}

function sadAs($test, User $u)
{
    return $test->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)->actingAs($u, 'web');
}

it('nenhuma página autenticada mostra ao super admin dados de uma organização cliente', function () {
    Http::fake();
    Mail::fake();
    Queue::fake();
    Notification::fake();
    Bus::fake();
    [$viv, $admin, $cli, $dono] = sadCtx();

    $ids = [];
    $b = sadMk(\App\Models\Beneficiary::class, $cli->id, ['name' => 'SENTX-BENEFICIARIO', 'status' => 'active']);
    $ids['beneficiary'] = $b->id;
    $ids['attendance'] = sadMk(\App\Models\Attendance::class, $cli->id, ['beneficiary_id' => $b->id, 'user_id' => $dono->id, 'date' => '2026-12-01', 'type' => 'Atendimento Social', 'description' => 'SENTX-EVOLUCAO'])->id;
    $ids['donor'] = \App\Models\NgoDonor::factory()->create(['tenant_id' => $cli->id, 'name' => 'SENTX-DOADOR', 'email' => 'sentx-doador@exemplo.org'])->id;
    $ids['grant'] = \App\Models\NgoGrant::factory()->create(['tenant_id' => $cli->id, 'title' => 'SENTX-EDITAL'])->id;
    $ids['project'] = \App\Models\Project::factory()->create(['tenant_id' => $cli->id, 'name' => 'SENTX-PROJETO'])->id;
    $ids['raffle'] = \App\Models\Raffle::factory()->create(['tenant_id' => $cli->id, 'title' => 'SENTX-RIFA'])->id;
    $ids['task'] = \App\Models\Task::factory()->create(['tenant_id' => $cli->id, 'title' => 'SENTX-TAREFA'])->id;
    $ids['transaction'] = \App\Models\Transaction::factory()->create(['tenant_id' => $cli->id, 'description' => 'SENTX-TRANSACAO'])->id;
    $ids['chat'] = WhatsappChat::factory()->create(['tenant_id' => $cli->id, 'contact_name' => 'SENTX-CONTATO-WA'])->id;
    $ids['volunteer'] = sadMk(\App\Models\Volunteer::class, $cli->id, ['name' => 'SENTX-VOLUNTARIO', 'email' => 'sentx-vol@exemplo.org'])->id;
    $ids['client'] = sadMk(\App\Models\Client::class, $cli->id, ['name' => 'SENTX-CLIENTE'])->id;
    $ids['lead'] = sadMk(\App\Models\Lead::class, $cli->id, ['name' => 'SENTX-LEAD', 'email' => 'sentx-lead@exemplo.org'])->id;
    $ids['list'] = sadMk(\App\Models\EmailContactList::class, $cli->id, ['name' => 'SENTX-LISTA'])->id;
    $ids['inventory'] = sadMk(\App\Models\InventoryItem::class, $cli->id, ['name' => 'SENTX-ESTOQUE'])->id;
    [$acc, $post] = sadSocial($cli, $dono);
    $ids['account'] = $acc->id;
    $ids['post'] = $post->id;
    sadMk(ScheduledPost::class, $cli->id, ['social_account_id' => $acc->id, 'user_id' => $dono->id, 'platform' => 'facebook', 'caption' => 'SENTX-POST-PUBLICADO', 'scheduled_at' => now()->subDay(), 'status' => 'published']);
    $ids['marketing'] = sadMk(MarketingPlan::class, $cli->id, ['objective' => 'SENTX-PLANO-MKT', 'target_audience' => 'SENTX-PUBLICO'])->id;
    sadMk(\App\Models\FinancialCategory::class, $cli->id, ['name' => 'SENTX-CATEGORIA', 'type' => 'income']);
    sadMk(\App\Models\LandingPage::class, $cli->id, ['title' => 'SENTX-LANDING', 'slug' => 'sentx-landing']);
    sadMk(\App\Models\KanbanBoard::class, $cli->id, ['name' => 'SENTX-KANBAN']);
    sadMk(\App\Models\Employee::class, $cli->id, ['name' => 'SENTX-FUNCIONARIO', 'position' => 'x', 'salary' => 1, 'work_hours_weekly' => '40', 'contract_type' => 'clt', 'hired_at' => now()]);
    sadMk(\App\Models\Contract::class, $cli->id, ['title' => 'SENTX-CONTRATO', 'content' => 'SENTX-CONTRATO-TEXTO', 'signer_name' => 'SENTX-SIGNATARIO', 'token' => 'tk']);
    sadMk(\App\Models\WhatsappMessage::class, $cli->id, ['chat_id' => $ids['chat'], 'content' => 'SENTX-MSG-WA', 'direction' => 'inbound', 'message_id' => 'm1']);
    sadMk(\App\Models\EmailCampaign::class, $cli->id, ['created_by' => $dono->id, 'name' => 'SENTX-CAMPANHA', 'subject' => 'SENTX-ASSUNTO', 'html_content' => '<p>SENTX-CONTEUDO</p>', 'audience_type' => 'manual', 'status' => 'sent', 'sent_at' => now()]);

    $param = function (string $p) use ($ids) {
        foreach ($ids as $k => $v) {
            if (str_contains(strtolower($p), $k)) {
                return $v;
            }
        }

        return $ids['beneficiary'];
    };

    $vazamentos = [];
    foreach (Route::getRoutes() as $r) {
        if (! in_array('GET', $r->methods(), true)) {
            continue;
        }
        $mw = implode(',', array_filter($r->gatherMiddleware(), 'is_string'));
        if (! str_contains($mw, 'auth') || str_contains($mw, 'sanctum')) {
            continue;
        }
        $uri = $r->uri();
        if (preg_match('#logout|sse|stream|/export|\.csv|pdf#i', $uri)) {
            continue;
        }
        $url = preg_replace_callback('#\{([^}?]+)\??\}#', fn ($m) => (string) $param($m[1]), $uri);
        try {
            $resp = sadAs($this, $admin)->get('/'.ltrim($url, '/'));
        } catch (\Throwable $e) {
            continue;
        }
        if ($resp->getStatusCode() !== 200 || $resp->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            continue;
        }
        if (preg_match_all('#SENTX-[A-Z\-]+#', (string) $resp->getContent(), $m)) {
            $vazamentos[] = '/'.$url.' → '.implode(' ', array_unique($m[0]));
        }
    }

    expect($vazamentos)->toBe([]);
});

it('super admin não edita, não exclui e não abre post agendado de cliente', function () {
    [$viv, $admin, $cli, $dono] = sadCtx();
    [$acc, $post] = sadSocial($cli, $dono);

    sadAs($this, $admin)->get("/social/posts/{$post->id}/edit")->assertNotFound();
    sadAs($this, $admin)->put("/social/posts/{$post->id}", ['platform' => 'facebook', 'caption' => 'trocado', 'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i')])->assertNotFound();
    sadAs($this, $admin)->delete("/social/posts/{$post->id}")->assertNotFound();
    sadAs($this, $admin)->patch("/social/accounts/{$acc->id}/disconnect")->assertNotFound();
    sadAs($this, $admin)->delete("/social/accounts/{$acc->id}")->assertNotFound();

    expect(ScheduledPost::withoutGlobalScopes()->find($post->id)->caption)->toBe('SENTX-POST-AGENDADO')
        ->and(SocialAccount::withoutGlobalScopes()->find($acc->id)->is_active)->toBeTrue();
});

it('a própria organização continua editando e excluindo os seus posts', function () {
    [$viv, $admin, $cli, $dono] = sadCtx();
    [$acc, $post] = sadSocial($cli, $dono);

    sadAs($this, $dono)->get("/social/posts/{$post->id}/edit")->assertOk()->assertSee('SENTX-POST-AGENDADO');
    sadAs($this, $dono)->get('/social/posts')->assertOk()->assertSee('SENTX-POST-AGENDADO');
    sadAs($this, $dono)->delete("/social/posts/{$post->id}")->assertRedirect();
    expect(ScheduledPost::withoutGlobalScopes()->find($post->id))->toBeNull();
});

it('super admin não abre, não consulta e não exclui plano de marketing de cliente', function () {
    [$viv, $admin, $cli, $dono] = sadCtx();
    $plan = sadMk(MarketingPlan::class, $cli->id, ['objective' => 'SENTX-PLANO-MKT', 'target_audience' => 'SENTX-PUBLICO']);

    sadAs($this, $admin)->get("/marketing/{$plan->id}")->assertNotFound();
    sadAs($this, $admin)->get("/marketing/{$plan->id}/status")->assertNotFound();
    sadAs($this, $admin)->delete("/marketing/{$plan->id}")->assertNotFound();
    expect(MarketingPlan::withoutGlobalScopes()->find($plan->id))->not->toBeNull();

    sadAs($this, $dono)->get("/marketing/{$plan->id}")->assertOk()->assertSee('SENTX-PLANO-MKT');
});

it('enviar conversa para o funil de vendas só aceita conversas da Vivensi', function () {
    [$viv, $admin, $cli, $dono] = sadCtx();
    $stage = \App\Models\SalesStage::query()->first() ?? \App\Models\SalesStage::create(['name' => 'Novo', 'position' => 1]);
    $chatCliente = WhatsappChat::factory()->create(['tenant_id' => $cli->id, 'contact_name' => 'SENTX-CONTATO-WA']);

    sadAs($this, $admin)->postJson("/whatsapp/chat/{$chatCliente->id}/sales", ['stage_id' => $stage->id])->assertNotFound();
    expect(\App\Models\SalesLead::where('name', 'SENTX-CONTATO-WA')->exists())->toBeFalse();
});

it('o Gate nunca autoriza o super admin sobre registro de outra organização', function () {
    [$viv, $admin, $cli, $dono] = sadCtx();
    [$acc, $post] = sadSocial($cli, $dono);
    [$accViv, $postViv] = sadSocial($viv, $admin);

    $this->actingAs($admin);
    expect(Gate::allows('delete', $post))->toBeFalse()
        ->and(Gate::allows('disconnect', $acc))->toBeFalse()
        ->and(Gate::allows('delete', $postViv))->toBeTrue()
        ->and(Gate::allows('access-whatsapp'))->toBeTrue();
});

it('filas com erro mostram o erro sem e-mail, CPF ou telefone', function () {
    [$viv, $admin] = sadCtx();
    DB::table('failed_jobs')->insert([
        'uuid' => 'abc-123', 'connection' => 'redis', 'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Jobs\\Exemplo', 'attempts' => 3, 'data' => 'maria@cliente.org']),
        'exception' => 'Erro ao inserir maria.silva@gmail.com, CPF 123.456.789-09, fone (16) 99812-4410',
        'failed_at' => now(),
    ]);

    sadAs($this, $admin)->get(route('admin.failed-jobs.index'))
        ->assertOk()
        ->assertSee('***@gmail.com')
        ->assertSee('[CPF]')
        ->assertSee('[TELEFONE]')
        ->assertDontSee('maria.silva@gmail.com')
        ->assertDontSee('123.456.789-09')
        ->assertDontSee('maria@cliente.org');

    expect(PiiMask::apply('data 2026-12-01 valor 1234.56'))->toBe('data 2026-12-01 valor 1234.56');
});

it('o bot vendedor Bruno não pode ser apontado para a organização de um cliente', function () {
    [$viv, $admin, $cli] = sadCtx();

    expect(\App\Http\Controllers\AdminSettingsController::brunoAllowedTenantIds())->toContain($viv->id)
        ->not->toContain($cli->id);

    sadAs($this, $admin)->post('/admin/settings', ['bruno_sales_bot_tenant_id' => $cli->id])
        ->assertSessionHasErrors('bruno_sales_bot_tenant_id');
    expect((int) SystemSetting::getValue('bruno_sales_bot_tenant_id', 0))->toBe(0);
});

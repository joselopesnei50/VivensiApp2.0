<?php

use App\Jobs\NotifyLowSupportRatingJob;
use App\Jobs\NotifyNewBlogCommentJob;
use App\Jobs\SendPushNotificationJob;
use App\Jobs\SendSupportEmailJob;
use App\Models\BlogComment;
use App\Models\Invoice;
use App\Models\Notification;
use App\Models\Post;
use App\Models\PushSubscription;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\InvoiceNotifier;
use App\Services\BrevoService;
use App\Services\Push\DigestGate;
use App\Services\Push\PushService;
use Carbon\Carbon;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;

/**
 * Avisos no celular (Web Push): cada aviso do sininho vai também para os
 * aparelhos da pessoa que ligou os avisos. Os avisos novos (suporte, faturas,
 * prazos, despesas, beneficiários e os da equipe Vivensi) entram no sininho.
 */

beforeEach(function () {
    config(['webpush.public_key' => 'BPublicKeyDeTeste', 'webpush.private_key' => 'chave-privada-teste', 'webpush.subject' => 'mailto:teste@vivensi.app.br']);
    Cache::flush();
    $this->tenant = Tenant::factory()->create(['type' => 'ngo', 'name' => 'OSC Girassol', 'subscription_status' => 'active']);
    $this->ngo = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo', 'status' => 'active']);
    $this->admin = User::factory()->create(['tenant_id' => null, 'role' => 'super_admin', 'status' => 'active', 'two_factor_confirmed_at' => now()]);
});

function pushBody(array $over = []): array
{
    return array_replace_recursive([
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
        'keys' => ['p256dh' => 'BKeyP256dhDeTeste', 'auth' => 'authDeTeste'],
        'contentEncoding' => 'aes128gcm',
    ], $over);
}

function pushDevice(User $u, string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123'): PushSubscription
{
    return PushSubscription::create([
        'user_id' => $u->id, 'tenant_id' => $u->tenant_id, 'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
        'endpoint' => $endpoint, 'public_key' => 'BKey', 'auth_token' => 'auth',
    ]);
}

/** Troca o envio real por um falso que devolve os status pedidos por endereço. */
function fakeWebPush(array $statusByEndpoint, array &$sent = []): void
{
    $client = Mockery::mock(WebPush::class);
    $queued = [];
    $client->shouldReceive('queueNotification')->andReturnUsing(function ($sub, $payload) use (&$queued, &$sent) {
        $queued[] = $sub->getEndpoint();
        $sent[] = json_decode($payload, true);
        return true;
    });
    $client->shouldReceive('flush')->andReturnUsing(function () use (&$queued, $statusByEndpoint) {
        foreach ($queued as $ep) {
            $code = $statusByEndpoint[$ep] ?? 201;
            yield new MessageSentReport(new PsrRequest('POST', $ep), new PsrResponse($code), $code < 300, $code < 300 ? 'OK' : 'Gone');
        }
    });
    $svc = Mockery::mock(PushService::class)->makePartial();
    $svc->shouldReceive('client')->andReturn($client);
    app()->instance(PushService::class, $svc);
}

// ─── Ligar e desligar no aparelho ────────────────────────────────────────────

it('liga os avisos no aparelho de quem está logado e guarda na sessão', function () {
    $this->actingAs($this->ngo)
        ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/131.0 Mobile Safari/537.36')
        ->postJson('/push/subscriptions', pushBody())->assertOk()->assertJson(['ok' => true]);

    $s = PushSubscription::first();
    expect($s->user_id)->toBe($this->ngo->id)
        ->and($s->tenant_id)->toBe($this->tenant->id)
        ->and($s->device)->toBe('Android Chrome')
        ->and(session('push_endpoint_hash'))->toBe(PushSubscription::hashEndpoint(pushBody()['endpoint']));
});

it('aparelho compartilhado passa a ser de quem entrou por último', function () {
    $outro = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'manager', 'status' => 'active']);
    pushDevice($this->ngo);

    $this->actingAs($outro)->postJson('/push/subscriptions', pushBody())->assertOk();

    expect(PushSubscription::count())->toBe(1)->and(PushSubscription::first()->user_id)->toBe($outro->id);
});

it('recusa endereço que não é https, chaves faltando e quem não está logado', function () {
    $this->postJson('/push/subscriptions', pushBody())->assertUnauthorized();

    $this->actingAs($this->ngo)->postJson('/push/subscriptions', pushBody(['endpoint' => 'http://exemplo.com/x']))->assertStatus(422);
    $this->actingAs($this->ngo)->postJson('/push/subscriptions', ['endpoint' => 'https://fcm.googleapis.com/x'])->assertStatus(422);
    expect(PushSubscription::count())->toBe(0);
});

it('sem as chaves no servidor, não liga', function () {
    config(['webpush.public_key' => null]);

    $this->actingAs($this->ngo)->postJson('/push/subscriptions', pushBody())->assertStatus(503);
});

it('desligar remove só o aparelho da própria pessoa', function () {
    $outro = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'manager']);
    pushDevice($outro, 'https://fcm.googleapis.com/fcm/send/do-outro');
    pushDevice($this->ngo);

    $this->actingAs($this->ngo)->postJson('/push/subscriptions/remove', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/do-outro'])->assertOk();
    $this->actingAs($this->ngo)->postJson('/push/subscriptions/remove', ['endpoint' => pushBody()['endpoint']])->assertOk();

    expect(PushSubscription::pluck('user_id')->all())->toBe([$outro->id]);
});

it('sair do sistema desliga os avisos deste aparelho', function () {
    $this->actingAs($this->ngo)->postJson('/push/subscriptions', pushBody())->assertOk();
    expect(PushSubscription::count())->toBe(1);

    $this->actingAs($this->ngo)->post('/logout');

    expect(PushSubscription::count())->toBe(0);
});

// ─── Do sininho para o celular ───────────────────────────────────────────────

it('aviso do sininho vai para o celular só de quem ligou os avisos', function () {
    Queue::fake();
    pushDevice($this->ngo);
    $semAparelho = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'manager']);

    Notification::toUsers([$this->ngo->id, $semAparelho->id], 'Pagamento recebido', 'Obrigado!', '/client/invoices', 'success', $this->tenant->id);

    expect(Notification::withoutGlobalScopes()->count())->toBe(2);
    Queue::assertPushed(SendPushNotificationJob::class, 1);
    Queue::assertPushed(SendPushNotificationJob::class, fn ($j) => Notification::withoutGlobalScopes()->find($j->notificationId)->user_id === $this->ngo->id);
});

it('sem as chaves no servidor, o sininho continua e nada vai para o celular', function () {
    Queue::fake();
    config(['webpush.private_key' => null]);
    pushDevice($this->ngo);

    Notification::toUsers([$this->ngo->id], 'Teste', 'x');

    expect(Notification::withoutGlobalScopes()->count())->toBe(1);
    Queue::assertNotPushed(SendPushNotificationJob::class);
});

it('o envio leva título, texto e link do sistema; aparelho desinstalado é apagado', function () {
    $sent = [];
    fakeWebPush(['https://fcm.googleapis.com/fcm/send/velho' => 410], $sent);
    pushDevice($this->ngo);
    pushDevice($this->ngo, 'https://fcm.googleapis.com/fcm/send/velho');

    Queue::fake(); // o aviso do sininho iria para a fila; aqui o envio roda na mão
    $n = Notification::withoutGlobalScopes()->create(['user_id' => $this->ngo->id, 'tenant_id' => $this->tenant->id,
        'title' => 'Fatura vencida', 'message' => '<b>A fatura</b> venceu.', 'type' => 'warning', 'link' => config('app.url') . '/client/invoices']);
    app()->call([new SendPushNotificationJob($n->id), 'handle']);

    expect($sent)->toHaveCount(2)
        ->and($sent[0]['title'])->toBe('Fatura vencida')
        ->and($sent[0]['body'])->toBe('A fatura venceu.')
        ->and($sent[0]['url'])->toBe('/client/invoices')
        ->and($sent[0]['icon'])->toBe('/img/app/icon-192.png');
    expect(PushSubscription::pluck('endpoint')->all())->toBe(['https://fcm.googleapis.com/fcm/send/abc123'])
        ->and(PushSubscription::first()->last_sent_at)->not->toBeNull();
});

it('aviso já lido não vai para o celular', function () {
    $sent = [];
    fakeWebPush([], $sent);
    pushDevice($this->ngo);
    $n = Notification::withoutGlobalScopes()->create(['user_id' => $this->ngo->id, 'title' => 'x', 'message' => 'y', 'type' => 'info', 'read_at' => now()]);

    app()->call([new SendPushNotificationJob($n->id), 'handle']);

    expect($sent)->toBeEmpty();
});

it('o cliente de envio funciona mesmo sem as extensões GMP/BCMath', function () {
    [$pub, $priv] = (function () { $k = \Minishlink\WebPush\VAPID::createVapidKeys(); return [$k['publicKey'], $k['privateKey']]; })();
    config(['webpush.public_key' => $pub, 'webpush.private_key' => $priv]);

    expect(app(PushService::class)->client())->toBeInstanceOf(WebPush::class);
});

it('link de fora do sistema vira o painel', function () {
    expect(PushService::safeUrl('https://golpe.com/pix'))->toBe('/dashboard')
        ->and(PushService::safeUrl('//golpe.com'))->toBe('/dashboard')
        ->and(PushService::safeUrl(null))->toBe('/dashboard')
        ->and(PushService::safeUrl('/support/12'))->toBe('/support/12');
});

// ─── Avisos das organizações ─────────────────────────────────────────────────

it('suporte: resposta e encerramento avisam o cliente; mensagem do cliente avisa a equipe', function () {
    app()->instance(BrevoService::class, Mockery::mock(BrevoService::class)->shouldIgnoreMissing());
    \App\Models\SystemSetting::setValue('email_from', 'suporte@vivensi.app.br', 'mail');
    $t = SupportTicket::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->ngo->id,
        'subject' => 'Não consigo gerar o PIX', 'category' => 'billing', 'priority' => 'medium', 'status' => 'open']);

    app()->call([new SendSupportEmailJob($t->id, true, 'Equipe'), 'handle']);
    app()->call([new SendSupportEmailJob($t->id, true, 'Equipe', 'closed'), 'handle']);
    app()->call([new SendSupportEmailJob($t->id, false, 'Maria'), 'handle']);

    $num = str_pad((string) $t->id, 5, '0', STR_PAD_LEFT);
    $cliente = Notification::withoutGlobalScopes()->where('user_id', $this->ngo->id)->orderBy('id')->pluck('title')->all();
    expect($cliente)->toBe(["Respondemos seu chamado #{$num}", "Chamado #{$num} encerrado"]);
    $equipe = Notification::withoutGlobalScopes()->where('user_id', $this->admin->id)->first();
    expect($equipe->title)->toBe("Suporte #{$num} · OSC Girassol")
        ->and($equipe->message)->toBe('Maria: Não consigo gerar o PIX')
        ->and($equipe->link)->toBe("/support/{$t->id}");
    expect(Notification::withoutGlobalScopes()->pluck('category')->unique()->all())->toBe(['suporte']);
});

it('faturas: vencida e paga entram no sininho uma vez', function () {
    Mail::fake();
    Carbon::setTestNow('2026-11-20 10:00:00');
    $plan = SubscriptionPlan::forceCreate(['name' => 'Pro', 'price' => 349.9, 'is_active' => true, 'is_courtesy' => false, 'target_audience' => 'ngo']);
    $inv = Invoice::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'plan_id' => $plan->id, 'amount_cents' => 34990,
        'description' => 'Assinatura', 'status' => 'open', 'period_start' => '2026-10-18', 'period_end' => '2026-11-17', 'due_date' => '2026-11-18']);

    app(InvoiceNotifier::class)->send($inv, 'vencida');
    app(InvoiceNotifier::class)->send($inv, 'vencida');
    app(InvoiceNotifier::class)->send($inv->fresh(), 'paga');

    $ns = Notification::withoutGlobalScopes()->where('user_id', $this->ngo->id)->orderBy('id')->get();
    expect($ns->pluck('title')->all())->toBe(['Fatura vencida', 'Pagamento recebido'])
        ->and($ns[0]->message)->toContain('R$ 349,90')->toContain('18/11')
        ->and($ns[0]->link)->toBe('/minha-conta/faturas')
        ->and($ns->pluck('category')->unique()->all())->toBe(['faturas']);
    Carbon::setTestNow();
});

it('prazos: edital perto do prazo e etapas atrasadas (sem repetir todo dia)', function () {
    Mail::fake();
    $grant = \App\Models\NgoGrant::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'title' => 'Edital FIA 2027',
        'agency' => 'CMDCA', 'value' => 50000, 'deadline' => now()->addDays(7)->toDateString(), 'status' => 'open']);
    $this->artisan('grants:deadline-alert')->assertSuccessful();

    $n = Notification::withoutGlobalScopes()->where('user_id', $this->ngo->id)->first();
    expect($n->title)->toBe('Prazo do edital em 7 dias')->and($n->message)->toBe('Edital FIA 2027')->and($n->link)->toBe("/ngo/grants/{$grant->id}");
    expect(Notification::withoutGlobalScopes()->where('user_id', $this->admin->id)->count())->toBe(0);

    $proj = \App\Models\Project::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Horta Comunitária']);
    \App\Models\ProjectStage::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'project_id' => $proj->id,
        'title' => 'Comprar sementes', 'end_date' => now()->subDays(3)->toDateString(), 'status' => 'pending']);
    $this->artisan('stages:overdue-alert')->assertSuccessful();
    $this->artisan('stages:overdue-alert')->assertSuccessful();

    $etapas = Notification::withoutGlobalScopes()->where('user_id', $this->ngo->id)->where('title', 'Etapa de projeto atrasada')->get();
    expect($etapas)->toHaveCount(1)->and($etapas[0]->message)->toBe('"Comprar sementes" · Horta Comunitária');
    expect($n->category)->toBe('prazos')->and($etapas[0]->category)->toBe('prazos');
});

it('a mesma situação não repete o resumo antes de 7 dias; mudou, avisa de novo', function () {
    expect(DigestGate::shouldSend('t:1', 'a,b'))->toBeTrue()
        ->and(DigestGate::shouldSend('t:1', 'a,b'))->toBeFalse()
        ->and(DigestGate::shouldSend('t:1', 'a,b,c'))->toBeTrue();
    Carbon::setTestNow(now()->addDays(8));
    expect(DigestGate::shouldSend('t:1', 'a,b,c'))->toBeTrue();
    Carbon::setTestNow();
});

it('beneficiários: resumo diário só com a contagem, sem nome, para os gestores', function () {
    DB::table('beneficiaries')->insert([
        'tenant_id' => $this->tenant->id, 'name' => 'Joana da Silva Teste', 'status' => 'active',
        'created_at' => now()->subDays(90), 'updated_at' => now()->subDays(90),
    ]);
    $tecnico = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'employee', 'status' => 'active']);

    $this->artisan('beneficiaries:alerts-digest')->assertSuccessful();
    $this->artisan('beneficiaries:alerts-digest')->assertSuccessful();

    $ns = Notification::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->get();
    expect($ns)->toHaveCount(1)
        ->and($ns[0]->user_id)->toBe($this->ngo->id)
        ->and($ns[0]->title)->toBe('1 caso precisa de atenção')
        ->and($ns[0]->link)->toBe('/ngo/beneficiaries/acompanhamento')
        ->and($ns[0]->title . $ns[0]->message)->not->toContain('Joana')
        ->and($ns[0]->category)->toBe('beneficiarios');
    expect(Notification::withoutGlobalScopes()->where('user_id', $tecnico->id)->count())->toBe(0);
});

// ─── Avisos da equipe Vivensi ────────────────────────────────────────────────

it('equipe: comentário novo no blog e avaliação baixa vão para o Super Admin', function () {
    Mail::fake();
    Http::fake();
    $post = Post::create(['title' => 'Prestação de contas', 'slug' => 'prest', 'content' => 'x', 'is_published' => true]);
    $c = BlogComment::create(['post_id' => $post->id, 'name' => 'Carla', 'email' => 'c@x.org', 'body' => 'Ótimo texto', 'status' => 'pending']);
    app()->call([new NotifyNewBlogCommentJob($c->id), 'handle']);

    $t = SupportTicket::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->ngo->id,
        'subject' => 'PIX', 'category' => 'billing', 'priority' => 'medium', 'status' => 'closed', 'rating' => 1, 'rating_comment' => 'Demorou demais']);
    app()->call([new NotifyLowSupportRatingJob($t->id), 'handle']);

    $ns = Notification::withoutGlobalScopes()->where('user_id', $this->admin->id)->orderBy('id')->get();
    expect($ns->pluck('title')->all())->toBe(['Novo comentário no blog', 'Avaliação 1/5 no suporte · OSC Girassol'])
        ->and($ns[0]->message)->toBe('Carla em "Prestação de contas"')
        ->and($ns[1]->message)->toBe('Demorou demais')
        ->and($ns->pluck('category')->all())->toBe(['blog', 'avaliacoes']);
    expect(Notification::withoutGlobalScopes()->where('user_id', $this->ngo->id)->count())->toBe(0);
});

it('o comando de chaves mostra as linhas para o .env', function () {
    config(['webpush.public_key' => null]);

    $this->artisan('push:vapid')->expectsOutputToContain('VAPID_PUBLIC_KEY=')->expectsOutputToContain('VAPID_PRIVATE_KEY=')->assertSuccessful();
});

it('o painel mostra a linha de avisos no sininho só com as chaves configuradas', function () {
    session(['2fa_verified' => true]);
    $this->actingAs($this->admin)->get('/admin/blog-pauta')->assertOk()->assertSee('id="push-row"', false)->assertSee('Receber avisos no celular?');

    config(['webpush.public_key' => null]);
    $this->actingAs($this->admin)->get('/admin/blog-pauta')->assertOk()->assertDontSee('id="push-row"', false);
});

it('a cada login o app volta a cadastrar o aparelho, mesmo sem fechar o app', function () {
    $t = Tenant::factory()->create(['type' => 'ngo', 'subscription_status' => 'active']);
    $u = User::factory()->create(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active']);

    // sessão nova (acabou de entrar): o app confirma o aparelho
    $html = $this->actingAs($u)->get('/dashboard')->assertOk()->getContent();
    expect($html)->toContain('var SYNCED = false;')
        ->toContain('if (SYNCED) return;')
        ->not->toContain('vivensi-push-sync');   // não depende mais da memória do app

    // já confirmado nesta sessão: não repete
    $html = $this->withSession([\App\Http\Controllers\PushSubscriptionController::SESSION_KEY => 'abc'])
        ->actingAs($u)->get('/dashboard')->getContent();
    expect($html)->toContain('var SYNCED = true;');
});

it('o aviso leva quantos avisos a pessoa ainda não leu (número no ícone do app)', function () {
    pushDevice($this->ngo);
    $sent = [];
    fakeWebPush([], $sent);
    \App\Models\Notification::withoutEvents(function () {
        foreach ([null, null, now()] as $lido) {
            \App\Models\Notification::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->ngo->id, 'title' => 'Aviso', 'message' => 'Texto', 'type' => 'info', 'read_at' => $lido]);
        }
        // de outra pessoa: não conta
        \App\Models\Notification::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'title' => 'Aviso', 'message' => 'Texto', 'type' => 'info']);
    });

    app(PushService::class)->sendToUser($this->ngo->id, ['title' => 'Novo aviso', 'body' => 'x']);
    expect($sent[0]['unread'])->toBe(2);
});

it('o app mostra no ícone o mesmo número da sininho, e a tela de entrada limpa', function () {
    $sw = file_get_contents(public_path('sw.js'));
    expect($sw)->toContain("typeof d.unread === 'number'")->toContain('self.navigator.setAppBadge(d.unread)')->toContain('clearAppBadge');

    $this->actingAs($this->ngo)->get('/dashboard')->assertOk()->assertSee('navigator.setAppBadge(n)', false);
    auth()->logout();
    $this->get('/login')->assertOk()->assertSee('navigator.clearAppBadge()', false);
});

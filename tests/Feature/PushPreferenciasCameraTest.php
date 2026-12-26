<?php

use App\Jobs\SendPushNotificationJob;
use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Push\PushCategories;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

/**
 * App no celular: cada pessoa escolhe quais avisos chegam no celular
 * (o sininho continua mostrando tudo) e os campos de nota e documento
 * oferecem "Tirar foto" no celular.
 */

beforeEach(function () {
    config(['webpush.public_key' => 'BPublicKeyDeTeste', 'webpush.private_key' => 'chave-privada-teste', 'webpush.subject' => 'mailto:teste@vivensi.app.br']);
    Cache::flush();
    $this->tenant = Tenant::factory()->create(['type' => 'ngo', 'name' => 'OSC Girassol', 'subscription_status' => 'active']);
    $this->ngo = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo', 'status' => 'active']);
    $this->admin = User::factory()->create(['tenant_id' => null, 'role' => 'super_admin', 'status' => 'active', 'two_factor_confirmed_at' => now()]);
});

function prefsDevice(User $u): PushSubscription
{
    $endpoint = 'https://fcm.googleapis.com/fcm/send/pref'.$u->id;

    return PushSubscription::create([
        'user_id' => $u->id, 'tenant_id' => $u->tenant_id, 'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
        'endpoint' => $endpoint, 'public_key' => 'BKey', 'auth_token' => 'auth',
    ]);
}

// ─── Tipos de aviso por perfil ──────────────────────────────────────────────

it('cada perfil vê só os tipos de aviso que recebe', function () {
    $tecnico = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'employee', 'status' => 'active']);

    expect(array_keys(PushCategories::forUser($this->ngo)))->toBe(['suporte', 'faturas', 'prazos', 'despesas', 'beneficiarios', 'outros'])
        ->and(array_keys(PushCategories::forUser($tecnico)))->toBe(['suporte', 'faturas', 'prazos', 'outros'])
        ->and(array_keys(PushCategories::forUser($this->admin)))->toBe(['suporte', 'avaliacoes', 'blog', 'outros']);
});

it('tudo vem ligado; desligar um tipo vale só para ele; aviso sem tipo conta como "outros"', function () {
    expect(PushCategories::allowed($this->ngo, 'faturas'))->toBeTrue()
        ->and(PushCategories::allowed($this->ngo, null))->toBeTrue();

    $this->ngo->forceFill(['push_prefs' => ['faturas' => false, 'outros' => false]])->save();
    $u = $this->ngo->fresh();

    expect(PushCategories::allowed($u, 'faturas'))->toBeFalse()
        ->and(PushCategories::allowed($u, 'prazos'))->toBeTrue()
        ->and(PushCategories::allowed($u, null))->toBeFalse()
        ->and(PushCategories::allowed($u, 'tipo-que-nao-existe'))->toBeFalse();
});

// ─── Salvar a escolha ───────────────────────────────────────────────────────

it('salva a escolha de cada tipo na conta de quem está logado', function () {
    $this->actingAs($this->ngo)->postJson('/push/preferencias', ['category' => 'faturas', 'on' => false])->assertOk();
    $this->actingAs($this->ngo)->postJson('/push/preferencias', ['category' => 'prazos', 'on' => false])->assertOk();
    $this->actingAs($this->ngo)->postJson('/push/preferencias', ['category' => 'prazos', 'on' => true])->assertOk();

    expect($this->ngo->fresh()->push_prefs)->toBe(['faturas' => false, 'prazos' => true]);
});

it('recusa tipo que não é do perfil, valor inválido e quem não está logado', function () {
    $tecnico = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'employee', 'status' => 'active']);

    $this->actingAs($tecnico)->postJson('/push/preferencias', ['category' => 'despesas', 'on' => false])->assertStatus(422);
    $this->actingAs($this->ngo)->postJson('/push/preferencias', ['category' => 'blog', 'on' => false])->assertStatus(422);
    $this->actingAs($this->ngo)->postJson('/push/preferencias', ['category' => 'faturas', 'on' => 'talvez'])->assertStatus(422);
    $this->actingAs($this->ngo)->postJson('/push/preferencias', ['category' => 'faturas'])->assertStatus(422);
    auth()->logout();
    $this->postJson('/push/preferencias', ['category' => 'faturas', 'on' => false])->assertStatus(401);

    expect($tecnico->fresh()->push_prefs)->toBeNull()->and($this->ngo->fresh()->push_prefs)->toBeNull();
});

// ─── Envio respeita a escolha ───────────────────────────────────────────────

it('tipo desligado continua no sininho mas não vai para o celular', function () {
    Queue::fake();
    prefsDevice($this->ngo);
    $this->ngo->forceFill(['push_prefs' => ['faturas' => false]])->save();

    Notification::toUsers([$this->ngo->id], 'Fatura vencida', 'R$ 349,90', '/minha-conta/faturas', 'warning', $this->tenant->id, 'faturas');
    Queue::assertNotPushed(SendPushNotificationJob::class);
    expect(Notification::withoutGlobalScopes()->where('user_id', $this->ngo->id)->value('category'))->toBe('faturas');

    Notification::toUsers([$this->ngo->id], 'Prazo do edital em 7 dias', 'Edital FIA', '/ngo/grants/1', 'warning', $this->tenant->id, 'prazos');
    Queue::assertPushed(SendPushNotificationJob::class, 1);
    expect(Notification::withoutGlobalScopes()->where('user_id', $this->ngo->id)->count())->toBe(2);
});

it('a escolha de uma pessoa não muda o que chega para outra', function () {
    Queue::fake();
    $gestor = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'manager', 'status' => 'active']);
    prefsDevice($this->ngo);
    prefsDevice($gestor);
    $this->ngo->forceFill(['push_prefs' => ['despesas' => false]])->save();

    Notification::toUsers([$this->ngo->id, $gestor->id], 'Despesa esperando aprovação', 'R$ 80,00', '/transactions', 'warning', $this->tenant->id, 'despesas');

    Queue::assertPushed(SendPushNotificationJob::class, 1);
    Queue::assertPushed(SendPushNotificationJob::class, fn ($j) => Notification::withoutGlobalScopes()->find($j->notificationId)->user_id === $gestor->id);
});

it('despesa lançada pela equipe chega aos gestores como "despesas"', function () {
    Queue::fake();
    $tecnico = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'employee', 'status' => 'active']);
    $this->actingAs($tecnico);
    app(\App\Services\FinanceService::class)->createTransaction([
        'description' => 'Sementes da horta', 'amount' => '80,00', 'type' => 'expense', 'date' => now()->toDateString(),
    ], $tecnico);

    $n = Notification::withoutGlobalScopes()->where('user_id', $this->ngo->id)->where('title', 'Despesa esperando aprovação')->first();
    expect($n)->not->toBeNull()->and($n->category)->toBe('despesas');
});

// ─── Tela de Avisos ─────────────────────────────────────────────────────────

it('a tela de avisos mostra a escolha com o que já foi salvo', function () {
    $this->ngo->forceFill(['push_prefs' => ['faturas' => false]])->save();

    $html = $this->actingAs($this->ngo->fresh())->get('/notifications')->assertOk()->getContent();

    expect($html)->toContain('Avisos no celular')
        ->toContain('Despesas para aprovar')
        ->not->toContain('Avaliações baixas')
        ->toMatch('#data-cat="faturas" aria-label="Faturas e pagamentos"\s*>#')
        ->toMatch('#data-cat="prazos" aria-label="Prazos"\s*checked#')
        ->toContain('/notifications#pp-card');
});

it('sem as chaves no servidor, a tela de avisos não mostra a escolha', function () {
    config(['webpush.public_key' => null]);
    $this->actingAs($this->ngo)->get('/notifications')->assertOk()->assertDontSee('Avisos no celular');
});

// ─── Foto pela câmera ───────────────────────────────────────────────────────

it('campos de nota e documento oferecem tirar foto no celular', function () {
    $html = $this->actingAs($this->ngo)->get('/transactions/create')->assertOk()->getContent();

    expect($html)->toMatch('#<input[^>]+id="attachment"[^>]+data-camera#s')
        ->toContain('capture', 'environment')
        ->toContain('Tirar foto')
        ->toContain('pointer: coarse');

    foreach (['ngo/conformidade/upload.blade.php', 'ngo/conformidade/requisito.blade.php'] as $view) {
        expect(file_get_contents(resource_path('views/'.$view)))->toMatch('#name="arquivo"[^>]*data-camera|data-camera[^>]*name="arquivo"#s');
    }
});

it('quem não está logado não recebe o script da câmera', function () {
    $this->get('/login')->assertOk()->assertDontSee('Tirar foto');
});

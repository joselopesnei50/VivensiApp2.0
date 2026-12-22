<?php

use App\Jobs\NotifyLowSupportRatingJob;
use App\Jobs\SendSupportEmailJob;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

/**
 * Avaliação do suporte: a equipe encerra o chamado (com ou sem uma última
 * mensagem), o cliente recebe o convite e dá uma nota de 1 a 5. Nota 1 ou 2
 * avisa a equipe no WhatsApp. O Super Admin vê a média e as últimas notas.
 */

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['type' => 'ngo', 'name' => 'OSC Teste Avaliação']);
    $this->client = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo', 'status' => 'active']);
    $this->admin = User::factory()->create(['tenant_id' => null, 'role' => 'super_admin', 'status' => 'active', 'two_factor_confirmed_at' => now()]);
    session(['2fa_verified' => true]);
    $this->ticket = SupportTicket::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id, 'user_id' => $this->client->id,
        'subject' => 'Não consigo fazer o pix', 'category' => 'billing', 'priority' => 'medium', 'status' => 'answered_by_admin',
    ]);
});

it('a equipe envia a última mensagem e encerra: chamado fechado e cliente avisado por e-mail', function () {
    Bus::fake([SendSupportEmailJob::class]);

    $this->actingAs($this->admin)
        ->post(route('support.close', $this->ticket->id), ['message' => 'Pagamentos normalizados. Pode gerar o PIX pelo painel.'])
        ->assertSessionHas('success');

    $t = $this->ticket->fresh();
    expect($t->status)->toBe('closed')->and($t->closed_at)->not->toBeNull();
    expect(SupportMessage::where('ticket_id', $t->id)->where('is_admin_reply', true)->value('message'))
        ->toBe('Pagamentos normalizados. Pode gerar o PIX pelo painel.');
    Bus::assertDispatched(SendSupportEmailJob::class);
});

it('encerrar sem mensagem não cria mensagem vazia; o cliente também pode encerrar o próprio chamado', function () {
    Bus::fake([SendSupportEmailJob::class]);

    $this->actingAs($this->client)->post(route('support.close', $this->ticket->id))->assertSessionHas('success');

    expect($this->ticket->fresh()->status)->toBe('closed');
    expect(SupportMessage::where('ticket_id', $this->ticket->id)->count())->toBe(0);
    Bus::assertNotDispatched(SendSupportEmailJob::class);   // quem encerrou foi o próprio cliente
});

it('o cliente avalia o chamado encerrado com nota e comentário', function () {
    $this->ticket->update(['status' => 'closed', 'closed_at' => now()]);

    $this->actingAs($this->client)
        ->post(route('support.rate', $this->ticket->id), ['rating' => 5, 'comment' => 'Resolveram rápido, obrigado!'])
        ->assertSessionHas('success');

    $t = $this->ticket->fresh();
    expect($t->rating)->toBe(5)->and($t->rating_comment)->toBe('Resolveram rápido, obrigado!')->and($t->rated_at)->not->toBeNull();
});

it('não deixa avaliar chamado ainda aberto', function () {
    $this->actingAs($this->client)
        ->post(route('support.rate', $this->ticket->id), ['rating' => 4])
        ->assertSessionHas('error');

    expect($this->ticket->fresh()->rating)->toBeNull();
});

it('nota fora de 1 a 5 é recusada', function () {
    $this->ticket->update(['status' => 'closed']);

    $this->actingAs($this->client)->post(route('support.rate', $this->ticket->id), ['rating' => 6])->assertSessionHasErrors('rating');
    $this->actingAs($this->client)->post(route('support.rate', $this->ticket->id), ['rating' => 0])->assertSessionHasErrors('rating');
    expect($this->ticket->fresh()->rating)->toBeNull();
});

it('outra organização não avalia nem encerra o chamado; a equipe não avalia no lugar do cliente', function () {
    $this->ticket->update(['status' => 'closed']);
    $other = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'role' => 'ngo', 'status' => 'active']);

    $this->actingAs($other)->post(route('support.rate', $this->ticket->id), ['rating' => 1])->assertForbidden();
    $this->actingAs($this->admin)->post(route('support.rate', $this->ticket->id), ['rating' => 5])->assertForbidden();

    $this->ticket->update(['status' => 'open']);
    $this->actingAs($other)->post(route('support.close', $this->ticket->id))->assertForbidden();

    $t = $this->ticket->fresh();
    expect($t->rating)->toBeNull()->and($t->status)->toBe('open');
});

it('nota 1 ou 2 avisa a equipe no WhatsApp; nota boa não avisa', function () {
    SystemSetting::setValue('bot_enabled', '1', 'bot');
    SystemSetting::setValue('bot_instance_name', 'vivensi-bot', 'bot');
    config(['whatsapp.evolution_global_key' => 'evo-key']);
    Http::fake(['*' => Http::response(['key' => ['id' => 'x']], 200)]);
    $this->ticket->update(['status' => 'closed']);

    $this->actingAs($this->client)->post(route('support.rate', $this->ticket->id), ['rating' => 4]);
    Http::assertNothingSent();

    $this->actingAs($this->client)->post(route('support.rate', $this->ticket->id), ['rating' => 2, 'comment' => 'Demorou demais']);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendText')
        && str_contains((string) json_encode($r->data(), JSON_UNESCAPED_UNICODE), 'Avaliação baixa no suporte')
        && str_contains((string) json_encode($r->data(), JSON_UNESCAPED_UNICODE), 'Demorou demais')
        && str_contains((string) json_encode($r->data()), '5516957829177'));
});

it('o job de aviso não manda nada se a nota já não for baixa', function () {
    Http::fake();
    $this->ticket->update(['status' => 'closed', 'rating' => 5]);
    (new NotifyLowSupportRatingJob($this->ticket->id))->handle(app(\App\Services\Sdr\SdrNotifier::class));
    Http::assertNothingSent();
});

it('a tela do chamado encerrado mostra o convite para o cliente e a nota para a equipe', function () {
    $this->ticket->update(['status' => 'closed', 'closed_at' => now()]);

    $this->actingAs($this->client)->get(route('support.show', $this->ticket->id))
        ->assertOk()->assertSee('Como foi o nosso atendimento?')->assertSee('Enviar avaliação');

    $this->actingAs($this->admin)->get(route('support.show', $this->ticket->id))
        ->assertOk()->assertSee('Aguardando a avaliação do cliente');

    $this->ticket->update(['rating' => 3, 'rating_comment' => 'Ok, mas pode melhorar', 'rated_at' => now()]);
    $this->actingAs($this->client)->get(route('support.show', $this->ticket->id))->assertSee('Obrigado pela avaliação!');
    $this->actingAs($this->admin)->get(route('support.show', $this->ticket->id))->assertSee('3/5')->assertSee('Ok, mas pode melhorar');
});

it('chamado aberto mostra os botões de encerrar; só a equipe vê "Enviar e encerrar"', function () {
    $this->actingAs($this->client)->get(route('support.show', $this->ticket->id))
        ->assertOk()->assertSee('Encerrar chamado')->assertDontSee('Enviar e encerrar');
    $this->actingAs($this->admin)->get(route('support.show', $this->ticket->id))
        ->assertOk()->assertSee('Enviar e encerrar');
});

it('o Super Admin vê a satisfação média e as avaliações recentes', function () {
    $this->ticket->update(['status' => 'closed', 'rating' => 4, 'rating_comment' => 'Atendimento atencioso', 'rated_at' => now()]);
    SupportTicket::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id, 'user_id' => $this->client->id, 'subject' => 'Outro', 'category' => 'tech',
        'priority' => 'low', 'status' => 'closed', 'rating' => 5, 'rated_at' => now(),
    ]);

    $this->actingAs($this->admin)->get(route('admin.support.index'))
        ->assertOk()->assertSee('4,5/5')->assertSee('2 avaliações')->assertSee('Atendimento atencioso')->assertSee('OSC Teste Avaliação');
});

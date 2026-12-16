<?php

use App\Jobs\DownloadCloudMediaJob;
use App\Jobs\ProcessCloudApiWebhook;
use App\Jobs\ProcessWhatsappAiResponse;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappChat;
use App\Models\WhatsappConfig;
use App\Models\WhatsappInstance;
use App\Models\WhatsappMessage;
use App\Services\GeminiService;
use App\Services\Messaging\AudioTranscriptionService;
use App\Services\WhatsApp\CloudMediaStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Mídia recebida pela API oficial: a Meta manda só o ID. O sistema baixa o
 * arquivo (com o token do próprio número), guarda no disco privado, entrega
 * só pela rota autenticada do mesmo tenant e, no caso de áudio de conversa
 * atendida pelo bot, transcreve e deixa o bot responder.
 */
const MEDIA_ID = '1234567890123456';
const AUDIO_BYTES = "OggS\x00fake-opus-audio";

function midiaSetup(array $chatOver = []): array
{
    $tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    $config = WhatsappConfig::create([
        'tenant_id' => $tenant->id, 'is_active' => true, 'ai_enabled' => true,
        'ai_provider' => 'gemini', 'outbound_enabled' => true, 'require_opt_in' => false,
    ]);
    $instance = WhatsappInstance::create([
        'tenant_id' => $tenant->id,
        'instance_name' => 'midia_'.uniqid(),
        'instance_token' => bin2hex(random_bytes(16)),
        'provider' => WhatsappInstance::PROVIDER_CLOUD_API,
        'phone_number_id' => (string) random_int(10000000000, 99999999999),
        'graph_access_token' => 'TOKEN-DO-TENANT-'.$tenant->id,
        'is_active' => true,
    ]);
    if (($chatOver['assigned_to'] ?? null) === 'humano') {
        $chatOver['assigned_to'] = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ngo'])->id;
    }
    $chat = WhatsappChat::withoutGlobalScopes()->create(array_merge([
        'tenant_id' => $tenant->id,
        'whatsapp_instance_id' => $instance->id,
        'wa_id' => '55169'.random_int(10000000, 99999999),
        'contact_name' => 'Contato',
        'contact_phone' => '5516999990000',
        'status' => 'open',
        'is_bot_active' => true,
        'last_message_at' => now(),
    ], $chatOver));

    return compact('tenant', 'config', 'instance', 'chat');
}

function audioMsg(WhatsappChat $chat, array $over = []): WhatsappMessage
{
    return WhatsappMessage::withoutGlobalScopes()->create(array_merge([
        'tenant_id' => $chat->tenant_id,
        'chat_id' => $chat->id,
        'message_id' => 'wamid.'.uniqid(),
        'content' => '[audio]',
        'direction' => 'inbound',
        'type' => 'audio',
        'media_path' => MEDIA_ID,
    ], $over));
}

function fakeMeta(string $url = 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1'): void
{
    Http::fake([
        'graph.facebook.com/*' => Http::response([
            'url' => $url, 'mime_type' => 'audio/ogg; codecs=opus', 'file_size' => strlen(AUDIO_BYTES), 'id' => MEDIA_ID,
        ]),
        'lookaside.fbsbx.com/*' => Http::response(AUDIO_BYTES, 200, ['Content-Type' => 'audio/ogg']),
        '*' => Http::response('não deveria chamar', 500),
    ]);
}

function fakeStt(?string $text = 'Oi, quero saber o preço para uma associação de bairro', bool $expectCall = true): void
{
    $gemini = Mockery::mock(GeminiService::class);
    if ($expectCall) {
        $gemini->shouldReceive('callGemini')->andReturn(['candidates' => [['content' => ['parts' => [['text' => $text]]]]]]);
    } else {
        $gemini->shouldNotReceive('callGemini');
    }
    app()->instance(GeminiService::class, $gemini);
}

it('o webhook agenda o download da mídia e não manda "[audio]" para o bot', function () {
    Queue::fake();
    ['instance' => $inst] = midiaSetup();

    (new ProcessCloudApiWebhook([
        'object' => 'whatsapp_business_account',
        'entry' => [['id' => 'W', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['phone_number_id' => $inst->phone_number_id],
            'contacts' => [['profile' => ['name' => 'Ana'], 'wa_id' => '5516988887777']],
            'messages' => [['id' => 'wamid.AUD1', 'from' => '5516988887777', 'type' => 'audio',
                'audio' => ['id' => MEDIA_ID, 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]]],
        ]]]]],
    ]))->handle();

    $msg = WhatsappMessage::withoutGlobalScopes()->where('message_id', 'wamid.AUD1')->firstOrFail();
    expect($msg->type)->toBe('audio')->and($msg->media_path)->toBe(MEDIA_ID);
    Queue::assertPushed(DownloadCloudMediaJob::class, fn ($j) => $j->messageId === $msg->id);
    Queue::assertNotPushed(ProcessWhatsappAiResponse::class);
});

it('baixa o áudio com o token do próprio número e guarda no disco privado', function () {
    Storage::fake('local');
    fakeMeta();
    ['chat' => $chat, 'tenant' => $tenant] = midiaSetup(['assigned_to' => 'humano']); // atendido por humano
    $msg = audioMsg($chat);

    expect(app(CloudMediaStore::class)->ensureStored($msg))->toBeTrue();

    $msg->refresh();
    expect($msg->media_storage_path)->toStartWith("whatsapp-inbound/{$tenant->id}/")
        ->and($msg->media_storage_path)->toEndWith('.ogg')
        ->and($msg->media_mime)->toBe('audio/ogg');
    Storage::disk('local')->assertExists($msg->media_storage_path);
    expect(Storage::disk('local')->get($msg->media_storage_path))->toBe(AUDIO_BYTES);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'graph.facebook.com') && str_contains($r->url(), MEDIA_ID)
        && $r->hasHeader('Authorization', 'Bearer TOKEN-DO-TENANT-'.$tenant->id));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'lookaside.fbsbx.com'));

    // Idempotente: segunda chamada não baixa de novo
    $count = count(Http::recorded());
    expect(app(CloudMediaStore::class)->ensureStored($msg))->toBeTrue()
        ->and(count(Http::recorded()))->toBe($count);
});

it('não manda o token para um endereço que não é da Meta', function () {
    Storage::fake('local');
    fakeMeta('https://evil.example.com/roubar');
    ['chat' => $chat] = midiaSetup();
    $msg = audioMsg($chat);

    expect(app(CloudMediaStore::class)->ensureStored($msg))->toBeFalse();
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evil.example.com'));
    expect($msg->fresh()->media_storage_path)->toBeNull();
});

it('nunca usa o número (token) de outra organização', function () {
    Storage::fake('local');
    fakeMeta();
    ['chat' => $chatA] = midiaSetup();
    ['instance' => $instB] = midiaSetup();
    // conversa do tenant A apontando por engano para o número do tenant B
    WhatsappInstance::withoutGlobalScopes()->where('tenant_id', $chatA->tenant_id)->delete();
    $chatA->forceFill(['whatsapp_instance_id' => $instB->id])->save();
    $msg = audioMsg($chatA);

    expect(app(CloudMediaStore::class)->ensureStored($msg))->toBeFalse();
    Http::assertNothingSent();
});

it('áudio em conversa do bot: transcreve e o bot responde ao que foi dito', function () {
    Storage::fake('local');
    Queue::fake([ProcessWhatsappAiResponse::class]);
    fakeMeta();
    fakeStt('Oi, quero saber o preço para uma associação de bairro');
    ['chat' => $chat] = midiaSetup();
    $msg = audioMsg($chat);

    (new DownloadCloudMediaJob($msg->id))->handle(app(CloudMediaStore::class), app(AudioTranscriptionService::class));

    expect($msg->fresh()->transcription)->toBe('Oi, quero saber o preço para uma associação de bairro');
    Queue::assertPushed(ProcessWhatsappAiResponse::class, fn ($j) => $j->chatId === $chat->id
        && $j->userMessage === 'Oi, quero saber o preço para uma associação de bairro');
});

it('áudio em conversa atendida por humano: baixa, mas não gasta transcrição nem chama o bot', function () {
    Storage::fake('local');
    Queue::fake([ProcessWhatsappAiResponse::class]);
    fakeMeta();
    fakeStt(null, false);
    ['chat' => $chat] = midiaSetup(['assigned_to' => 'humano']);
    $msg = audioMsg($chat);

    (new DownloadCloudMediaJob($msg->id))->handle(app(CloudMediaStore::class), app(AudioTranscriptionService::class));

    expect($msg->fresh()->media_storage_path)->not->toBeNull()
        ->and($msg->fresh()->transcription)->toBeNull();
    Queue::assertNotPushed(ProcessWhatsappAiResponse::class);
});

it('se a pessoa já escreveu depois do áudio, o bot não responde ao áudio atrasado', function () {
    Storage::fake('local');
    Queue::fake([ProcessWhatsappAiResponse::class]);
    fakeMeta();
    fakeStt('quero saber o preço');
    ['chat' => $chat] = midiaSetup();
    $msg = audioMsg($chat);
    WhatsappMessage::withoutGlobalScopes()->create([
        'tenant_id' => $chat->tenant_id, 'chat_id' => $chat->id, 'message_id' => 'wamid.depois',
        'content' => 'esquece, já vi no site', 'direction' => 'inbound', 'type' => 'text',
    ]);

    (new DownloadCloudMediaJob($msg->id))->handle(app(CloudMediaStore::class), app(AudioTranscriptionService::class));

    expect($msg->fresh()->transcription)->toBe('quero saber o preço');
    Queue::assertNotPushed(ProcessWhatsappAiResponse::class);
});

it('a rota de mídia entrega o áudio só para o próprio tenant, baixando na primeira vez', function () {
    Storage::fake('local');
    fakeMeta();
    ['chat' => $chat, 'tenant' => $tenant] = midiaSetup(['assigned_to' => 'humano']);
    $msg = audioMsg($chat); // ainda não baixado (como o áudio que já chegou antes da correção)
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ngo']);

    $res = $this->actingAs($user)->get("/whatsapp/media/{$msg->id}");
    $res->assertOk();
    expect($res->headers->get('Content-Type'))->toStartWith('audio/ogg');
    expect(file_get_contents($res->baseResponse->getFile()->getPathname()))->toBe(AUDIO_BYTES);

    $this->actingAs($user)->getJson("/whatsapp/chat/{$chat->id}/messages")
        ->assertOk()
        ->assertJsonPath('messages.0.media_path', url("/whatsapp/media/{$msg->id}"));

    $other = Tenant::factory()->create(['subscription_status' => 'active']);
    $intruso = User::factory()->create(['tenant_id' => $other->id, 'role' => 'ngo']);
    $this->actingAs($intruso)->get("/whatsapp/media/{$msg->id}")->assertNotFound();

    auth()->logout();
    $this->get("/whatsapp/media/{$msg->id}")->assertRedirect();
});

it('mídia com URL comum (Evolution) continua como estava', function () {
    ['chat' => $chat, 'tenant' => $tenant] = midiaSetup();
    WhatsappMessage::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id, 'chat_id' => $chat->id, 'message_id' => 'evo.1', 'content' => '[áudio]',
        'direction' => 'inbound', 'type' => 'audio', 'media_path' => 'https://mmg.whatsapp.net/v/abc.enc',
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ngo']);

    $this->actingAs($user)->getJson("/whatsapp/chat/{$chat->id}/messages")
        ->assertOk()
        ->assertJsonPath('messages.0.media_path', 'https://mmg.whatsapp.net/v/abc.enc');
});

it('o botão "Transcrever áudio" funciona para áudio da API oficial', function () {
    Storage::fake('local');
    fakeMeta();
    fakeStt('Bom dia, vi o anúncio de vocês');
    ['chat' => $chat, 'tenant' => $tenant] = midiaSetup(['assigned_to' => 'humano']);
    $msg = audioMsg($chat);
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ngo']);

    $this->actingAs($user)->postJson("/whatsapp/messages/{$msg->id}/transcribe", [])
        ->assertOk()
        ->assertJson(['success' => true, 'transcription' => 'Bom dia, vi o anúncio de vocês']);
    expect($msg->fresh()->transcription)->toBe('Bom dia, vi o anúncio de vocês');
});

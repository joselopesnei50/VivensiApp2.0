<?php

use App\Jobs\ProcessCloudApiWebhook;
use App\Jobs\ProcessWhatsappAiResponse;
use App\Models\Lead;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappChat;
use App\Models\WhatsappConfig;
use App\Models\WhatsappInstance;
use App\Services\Bruno\BrunoLeadSync;
use App\Services\WhatsApp\AdReferral;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * Conversa que chega por anúncio de clique para o WhatsApp: a Meta manda o
 * bloco `referral` na mensagem. O webhook guarda o anúncio na conversa, o
 * Bruno é avisado, o lead ganha a tag `anuncio_meta` e a tela de atendimento
 * mostra a origem.
 */

function adSetup(): array
{
    $tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    $config = WhatsappConfig::create([
        'tenant_id'        => $tenant->id,
        'is_active'        => true,
        'ai_enabled'       => true,
        'ai_provider'      => 'gemini',
        'outbound_enabled' => true,
        'require_opt_in'   => false,
    ]);
    $instance = WhatsappInstance::create([
        'tenant_id'       => $tenant->id,
        'instance_name'   => 'ad_cloud_' . uniqid(),
        'instance_token'  => bin2hex(random_bytes(16)),
        'provider'        => WhatsappInstance::PROVIDER_CLOUD_API,
        'phone_number_id' => (string) random_int(10000000000, 99999999999),
        'is_active'       => true,
    ]);
    return compact('tenant', 'config', 'instance');
}

function adPayload(string $phoneNumberId, ?array $referral, string $text = 'Olá! Vi o anúncio e quero agendar a demonstração da Vivensi.', string $wa = '5516999990000'): array
{
    $msg = [
        'id'   => 'wamid.AD' . uniqid(),
        'from' => $wa,
        'type' => 'text',
        'text' => ['body' => $text],
    ];
    if ($referral !== null) {
        $msg['referral'] = $referral;
    }
    return [
        'object' => 'whatsapp_business_account',
        'entry'  => [[
            'id'      => 'WABA_AD',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata'          => ['phone_number_id' => $phoneNumberId, 'display_phone_number' => '5511955027871'],
                    'contacts'          => [['profile' => ['name' => 'Ana Instituto'], 'wa_id' => $wa]],
                    'messages'          => [$msg],
                ],
            ]],
        ]],
    ];
}

function metaReferral(array $over = []): array
{
    return array_merge([
        'source_url'    => 'https://fb.me/2c9WLtB4c3yCUrF',
        'source_id'     => '52675615267077',
        'source_type'   => 'ad',
        'headline'      => 'Demonstração gratuita de 20 min',
        'body'          => 'Sua organização faz muito — mas consegue mostrar tudo o que faz?',
        'media_type'    => 'video',
        'video_url'     => 'https://video.xx.fbcdn.net/expira-logo.mp4',
        'thumbnail_url' => 'https://scontent.xx.fbcdn.net/thumb.jpg',
        'ctwa_clid'     => 'ARAkLkA8rmlFeiCktEJQ-QTwRiyYHAFDLMNDBH0CD3qpjd0HR4irJ6LEkR7JwFF4XvnO2E4Nx0-eM-GABDLOPaOdRMv-_zfUQ2a',
    ], $over);
}

it('guarda o anúncio de origem na conversa e ainda aciona o bot', function () {
    Queue::fake([ProcessWhatsappAiResponse::class]);
    ['instance' => $inst] = adSetup();

    (new ProcessCloudApiWebhook(adPayload($inst->phone_number_id, metaReferral())))->handle();

    $chat = WhatsappChat::withoutGlobalScopes()->firstOrFail();
    expect($chat->ad_referral_at)->not->toBeNull()
        ->and($chat->ad_referral['source_type'])->toBe('ad')
        ->and($chat->ad_referral['source_id'])->toBe('52675615267077')
        ->and($chat->ad_referral['headline'])->toBe('Demonstração gratuita de 20 min')
        ->and($chat->ad_referral['ctwa_clid'])->toStartWith('ARAkLkA8')
        // URLs de mídia expiram: não guardamos
        ->and($chat->ad_referral)->not->toHaveKey('video_url')
        ->and($chat->ad_referral)->not->toHaveKey('thumbnail_url');

    Queue::assertPushed(ProcessWhatsappAiResponse::class, 1);
});

it('mensagem comum não marca origem de anúncio', function () {
    Queue::fake([ProcessWhatsappAiResponse::class]);
    ['instance' => $inst] = adSetup();

    (new ProcessCloudApiWebhook(adPayload($inst->phone_number_id, null, 'oi')))->handle();

    $chat = WhatsappChat::withoutGlobalScopes()->firstOrFail();
    expect($chat->ad_referral)->toBeNull()->and($chat->ad_referral_at)->toBeNull();
});

it('a próxima mensagem sem referral não apaga a origem do anúncio', function () {
    Queue::fake([ProcessWhatsappAiResponse::class]);
    ['instance' => $inst] = adSetup();

    (new ProcessCloudApiWebhook(adPayload($inst->phone_number_id, metaReferral())))->handle();
    (new ProcessCloudApiWebhook(adPayload($inst->phone_number_id, null, 'quero ver os preços')))->handle();

    $chat = WhatsappChat::withoutGlobalScopes()->firstOrFail();
    expect($chat->ad_referral['source_id'])->toBe('52675615267077');
});

it('ignora referral de tipo desconhecido e limpa texto e URL', function () {
    expect(AdReferral::fromCloudMessage(['referral' => ['source_type' => 'qualquer']]))->toBeNull()
        ->and(AdReferral::fromCloudMessage(['referral' => 'texto']))->toBeNull()
        ->and(AdReferral::fromCloudMessage([]))->toBeNull();

    $ref = AdReferral::fromCloudMessage(['referral' => [
        'source_type' => 'AD',
        'source_url'  => 'javascript:alert(1)',
        'headline'    => "Linha 1\n\n   Linha 2",
        'body'        => str_repeat('a', 1000),
    ]]);

    expect($ref['source_type'])->toBe('ad')
        ->and($ref)->not->toHaveKey('source_url')
        ->and($ref['headline'])->toBe('Linha 1 Linha 2')
        ->and(mb_strlen($ref['body']))->toBe(300);

    expect(AdReferral::fromCloudMessage(['referral' => ['source_type' => 'post']])['source_type'])->toBe('post')
        ->and(AdReferral::label(['source_type' => 'post']))->toBe('Publicação patrocinada')
        ->and(AdReferral::label(['source_type' => 'ad']))->toBe('Anúncio Meta')
        ->and(AdReferral::label(null))->toBeNull();
});

it('o Bruno recebe a origem e a nota do anúncio, mesmo se a pessoa só mandar "oi"', function () {
    ['tenant' => $tenant, 'config' => $config] = adSetup();
    SystemSetting::setValue('bruno_sales_bot_tenant_id', (string) $tenant->id);

    $chat = WhatsappChat::withoutGlobalScopes()->create([
        'tenant_id'      => $tenant->id,
        'wa_id'          => '5516999990000',
        'contact_name'   => 'Ana Instituto',
        'contact_phone'  => '5516999990000',
        'status'         => 'open',
        'is_bot_active'  => true,
        'ad_referral'    => ['source_type' => 'ad', 'source_id' => '52675615267077', 'headline' => 'Demonstração gratuita de 20 min'],
        'ad_referral_at' => now(),
    ]);

    $captured = null;
    $mock = Mockery::mock(\App\Services\BruceAiService::class);
    $mock->shouldReceive('chat')->andReturnUsing(function (...$args) use (&$captured) {
        $captured = $args[7] ?? ($args['leadContext'] ?? null);
        return ['reply' => 'Oi! Que bom que você veio. Vamos agendar?', 'error' => null];
    });
    app()->instance(\App\Services\BruceAiService::class, $mock);

    (new ProcessWhatsappAiResponse($config->id, $chat->id, 'oi'))->handle();

    $leadContext = $captured;
    expect($leadContext)->toBeArray()
        ->and($leadContext['origin'])->toBe('Anúncio Meta')
        ->and($leadContext['note'])->toContain('chegou por um anúncio da Vivensi')
        ->and($leadContext['note'])->toContain('Demonstração gratuita de 20 min')
        ->and($leadContext['note'])->toContain('não pergunte como conheceu');
});

it('conversa sem anúncio não leva nota de anúncio ao Bruno', function () {
    ['tenant' => $tenant, 'config' => $config] = adSetup();
    SystemSetting::setValue('bruno_sales_bot_tenant_id', (string) $tenant->id);

    $chat = WhatsappChat::withoutGlobalScopes()->create([
        'tenant_id'     => $tenant->id,
        'wa_id'         => '5516999990001',
        'contact_name'  => 'Bia',
        'contact_phone' => '5516999990001',
        'status'        => 'open',
        'is_bot_active' => true,
    ]);

    $called = false;
    $captured = null;
    $mock = Mockery::mock(\App\Services\BruceAiService::class);
    $mock->shouldReceive('chat')->andReturnUsing(function (...$args) use (&$captured, &$called) {
        $called = true;
        $captured = $args[7] ?? ($args['leadContext'] ?? null);
        return ['reply' => 'Olá!', 'error' => null];
    });
    app()->instance(\App\Services\BruceAiService::class, $mock);

    (new ProcessWhatsappAiResponse($config->id, $chat->id, 'oi'))->handle();

    expect($called)->toBeTrue();
    $note = (string) (($captured ?? [])['note'] ?? '');
    expect($note)->not->toContain('anúncio')
        ->and(($captured ?? [])['origin'] ?? null)->not->toBe('Anúncio Meta');
});

it('o lead ganha a tag anuncio_meta e os dados do anúncio, sem duplicar', function () {
    ['tenant' => $tenant] = adSetup();
    $chat = WhatsappChat::withoutGlobalScopes()->create([
        'tenant_id'      => $tenant->id,
        'wa_id'          => '5516999990002',
        'contact_name'   => 'Carla',
        'contact_phone'  => '5516999990002',
        'status'         => 'open',
        'ad_referral'    => ['source_type' => 'ad', 'source_id' => '52675615267077', 'headline' => 'Demonstração gratuita de 20 min'],
        'ad_referral_at' => now(),
    ]);

    BrunoLeadSync::syncFromChat($chat, ['qualification' => 'morno']);
    BrunoLeadSync::syncFromChat($chat, ['qualification' => 'morno']);

    $lead = Lead::withoutGlobalScopes()->where('whatsapp_chat_id', $chat->id)->sole();
    expect(array_count_values($lead->tags)['anuncio_meta'] ?? 0)->toBe(1)
        ->and($lead->tags)->toContain('qual:morno')
        ->and($lead->meta['ad_referral']['source_id'])->toBe('52675615267077')
        ->and($lead->meta['ad_referral']['headline'])->toBe('Demonstração gratuita de 20 min');
});

it('a tela de atendimento mostra a origem só para o próprio tenant', function () {
    ['tenant' => $tenant] = adSetup();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ngo']);
    $chat = WhatsappChat::withoutGlobalScopes()->create([
        'tenant_id'      => $tenant->id,
        'wa_id'          => '5516999990003',
        'contact_name'   => 'Dora',
        'contact_phone'  => '5516999990003',
        'status'         => 'open',
        'last_message_at' => now(),
        'ad_referral'    => ['source_type' => 'ad', 'headline' => 'Demonstração gratuita de 20 min'],
        'ad_referral_at' => now(),
    ]);

    $this->actingAs($user)->get('/whatsapp/chat')
        ->assertOk()
        ->assertSee('pill-ad', false)
        ->assertSee('Chegou por Anúncio Meta: Demonstração gratuita de 20 min', false);

    $this->actingAs($user)->getJson("/whatsapp/chat/{$chat->id}/messages")
        ->assertOk()
        ->assertJsonPath('chat.ad_referral.headline', 'Demonstração gratuita de 20 min');

    // Outro tenant não enxerga a conversa
    $other = Tenant::factory()->create(['subscription_status' => 'active']);
    $intruso = User::factory()->create(['tenant_id' => $other->id, 'role' => 'ngo']);
    $this->actingAs($intruso)->getJson("/whatsapp/chat/{$chat->id}/messages")->assertNotFound();
});

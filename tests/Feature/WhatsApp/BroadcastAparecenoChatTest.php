<?php

use App\Jobs\ProcessBroadcastCampaignJob;
use App\Models\BroadcastCampaign;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappChat;
use App\Models\WhatsappInstance;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Mensagem enviada por disparo aparece na caixa de conversas (/whatsapp/chat):
 * o disparo atualiza last_message_at, que ordena a lista (e a lista do
 * painel traz só as 200 conversas mais recentes).
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('disparo por modelo leva a conversa para o topo da caixa de entrada', function () {
    Http::fake(['graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.DISPARO1']]], 200)]);

    $tenant   = Tenant::factory()->create(['subscription_status' => 'active']);
    $gestor   = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ngo']);
    $instance = WhatsappInstance::factory()->cloudApi()->create(['tenant_id' => $tenant->id]);
    $tpl      = WhatsappTemplate::factory()->create([
        'tenant_id' => $tenant->id, 'whatsapp_instance_id' => $instance->id, 'waba_id' => $instance->waba_id,
        'status' => WhatsappTemplate::STATUS_APPROVED, 'name' => 'apresentacao_vivensi_entidades', 'language' => 'pt_BR',
        'components' => [['type' => 'BODY', 'text' => 'Olá, equipe da {{1}}!']],
    ]);

    // 205 conversas antigas com movimento + o contato importado (sem mensagem nenhuma).
    WhatsappChat::factory()->count(205)->create(['tenant_id' => $tenant->id, 'last_message_at' => now()->subDays(3)]);
    $importado = WhatsappChat::factory()->create([
        'tenant_id' => $tenant->id, 'wa_id' => '5585999948171', 'contact_name' => 'Associação Peter Pan',
        'opt_in_at' => now()->subDay(), 'last_message_at' => null,
    ]);

    $campaign = BroadcastCampaign::create([
        'tenant_id' => $tenant->id, 'audience_type' => 'selected', 'status' => 'queued',
        'send_channel' => 'cloud_api_template', 'template_id' => $tpl->id,
        'template_variables' => ['1' => 'sua organização'], 'cadence' => 1,
        'phones' => '5585999948171',
    ]);

    (new ProcessBroadcastCampaignJob($campaign->id, $tenant->id))->handle();

    expect((int) $campaign->fresh()->total_sent)->toBe(1);
    expect(WhatsappMessage::where('chat_id', $importado->id)->where('direction', 'outbound')->value('content'))
        ->toBe('Olá, equipe da sua organização!');
    expect($importado->fresh()->last_message_at)->not->toBeNull();

    $lista = $this->actingAs($gestor)->getJson('/whatsapp/chat/list')->assertOk()->json('chats');
    expect($lista[0]['contact_name'])->toBe('Associação Peter Pan')
        ->and($lista[0]['last_message_preview'])->toContain('Olá, equipe da sua organização!');
});

it('migração acerta a data das conversas que já receberam disparo', function () {
    $tenant = Tenant::factory()->create();
    $antiga = WhatsappChat::factory()->create(['tenant_id' => $tenant->id, 'last_message_at' => null]);
    DB::table('whatsapp_messages')->insert(['chat_id' => $antiga->id, 'message_id' => 'w1', 'content' => 'x', 'direction' => 'outbound', 'type' => 'template', 'created_at' => '2026-12-15 08:20:00', 'updated_at' => '2026-12-15 08:20:00']);
    $recente = WhatsappChat::factory()->create(['tenant_id' => $tenant->id, 'last_message_at' => '2026-12-15 09:00:00']);
    DB::table('whatsapp_messages')->insert(['chat_id' => $recente->id, 'message_id' => 'w2', 'content' => 'y', 'direction' => 'inbound', 'type' => 'text', 'created_at' => '2026-12-14 10:00:00', 'updated_at' => '2026-12-14 10:00:00']);

    (require base_path('database/migrations/2026_12_15_090000_backfill_whatsapp_chats_last_message_at.php'))->up();

    expect((string) $antiga->fresh()->last_message_at)->toBe('2026-12-15 08:20:00')
        ->and((string) $recente->fresh()->last_message_at)->toBe('2026-12-15 09:00:00');
});

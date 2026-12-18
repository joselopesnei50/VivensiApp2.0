<?php

use App\Jobs\ProcessWhatsappAiResponse;
use App\Models\BrunoHandoff;
use App\Models\Lead;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\WhatsappChat;
use App\Models\WhatsappConfig;
use App\Models\WhatsappInstance;
use App\Services\Bruno\BrunoLeadSync;
use App\Services\Bruno\BrunoTools;
use App\Services\BruceAiService;
use App\Services\DeepSeekService;
use App\Services\WebChat\WebChatService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Bruno v2 — diagnóstico antes de vender, conhecimento do terceiro setor,
 * diagnóstico estruturado no CRM e passagem para humano pela ferramenta.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function v2Prompt(string $topic = 'oi', ?string $segment = 'ongs', ?array $qual = null, ?array $diag = null): string
{
    $svc  = app(BruceAiService::class);
    $meth = (new ReflectionClass($svc))->getMethod('buildSalesBotPrompt');
    $meth->setAccessible(true);

    return $meth->invoke($svc, 1, $qual, $segment, null, null, null, [], $topic, $diag);
}

/** DeepSeek simulado: devolve as respostas em sequência e guarda os prompts. */
function v2FakeDeepSeek(array $respostas): object
{
    $estado = (object) ['prompts' => [], 'i' => 0];
    $ds = Mockery::mock(DeepSeekService::class);
    $ds->shouldReceive('chat')->andReturnUsing(function ($messages) use ($respostas, $estado) {
        $estado->prompts[] = $messages[0]['content'] ?? '';
        $r = $respostas[min($estado->i, count($respostas) - 1)];
        $estado->i++;
        return $r;
    });
    app()->instance(DeepSeekService::class, $ds);

    return $estado;
}

function v2Texto(string $t): array
{
    return ['choices' => [['message' => ['content' => $t]]], 'usage' => ['total_tokens' => 10]];
}

function v2Tool(string $nome, array $args, string $id = 'call_1'): array
{
    return ['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [
        ['id' => $id, 'type' => 'function', 'function' => ['name' => $nome, 'arguments' => json_encode($args)]],
    ]]]], 'usage' => ['total_tokens' => 10]];
}

function v2Chat(string $msg, int $chatId = 501): array
{
    return app(BruceAiService::class)->chat(
        userMessage: $msg, tenantId: 1, role: 'sales_bot', userId: 0,
        contextType: 'whatsapp_chat', contextId: $chatId,
    );
}

// ─── Prompt ──────────────────────────────────────────────────────────────

it('o prompt ensina o método de diagnóstico e o conhecimento do terceiro setor', function () {
    $p = v2Prompt('temos termo de fomento com a prefeitura');

    expect($p)->toContain('MÉTODO DE DIAGNÓSTICO')
        ->toContain('MROSC (Lei 13.019/2014)')
        ->toContain('CMDCA')
        ->toContain('FIA/FUMCAD')
        ->toContain('registrar_diagnostico')
        ->toContain('chamar_humano');
});

it('o prompt não empurra demonstração nem traz preço fixo, e oferece os 30 dias', function () {
    $p = v2Prompt('oi', 'ongs', ['qualification' => 'quente', 'confidence' => 0.9]);

    expect($p)->not->toContain('FECHE')
        ->not->toContain('Bora agendar')
        ->not->toContain('NAO TEM trial')
        ->not->toContain('429,90')
        ->toContain('30 dias sem custo')
        ->toContain('PRÓXIMO PASSO');
});

it('sem segmento definido, o prompt mostra só o painel do terceiro setor', function () {
    $p = v2Prompt('oi', null);

    expect($p)->toContain('Painel Terceiro Setor')
        ->not->toContain('Painel Pequeno Negócio')
        ->not->toContain('Painel Gestor de Projetos');
});

it('o fluxo de agendamento só aparece quando o lead fala de demonstração', function () {
    expect(v2Prompt('temos convenio com a prefeitura'))->not->toContain('Lead escolheu data');
    expect(v2Prompt('quero agendar uma demonstracao'))->toContain('Lead escolheu data');
});

// ─── Segmento ────────────────────────────────────────────────────────────

it('número na mensagem não transforma ONG em MEI ou empresa', function () {
    v2FakeDeepSeek([v2Texto('Entendi!')]);

    v2Chat('somos 2 pessoas numa associação', 601);
    expect(Cache::get('bruno.segment.1.whatsapp_chat-601'))->toBe('ongs');

    v2Chat('temos 3 projetos com a prefeitura', 602);
    expect(Cache::get('bruno.segment.1.whatsapp_chat-602'))->toBeNull();
});

it('falar de termo de fomento ou CMDCA já identifica terceiro setor', function () {
    v2FakeDeepSeek([v2Texto('Entendi!')]);

    v2Chat('a gente tem um termo de fomento', 603);
    expect(Cache::get('bruno.segment.1.whatsapp_chat-603'))->toBe('ongs');
});

// ─── Ferramentas ─────────────────────────────────────────────────────────

it('registrar_diagnostico guarda só o que veio preenchido e valida o estágio', function () {
    $r = BrunoTools::execute('registrar_diagnostico', [
        'tipo_entidade' => 'associacao', 'dor_principal' => 'prestação de contas do termo de fomento',
        'cidade' => '  ', 'estagio' => 'inventado',
    ]);

    expect($r['ok'])->toBeTrue()
        ->and($r['diagnostico'])->toBe(['tipo_entidade' => 'associacao', 'dor_principal' => 'prestação de contas do termo de fomento']);

    expect(BrunoTools::execute('registrar_diagnostico', [])['error'] ?? null)->not->toBeNull();
});

it('chamar_humano aceita só motivos conhecidos', function () {
    expect(BrunoTools::execute('chamar_humano', ['motivo' => 'liberar_30_dias', 'detalhe' => 'Instituto Aurora, São Carlos'])['motivo'])
        ->toBe('liberar_30_dias: Instituto Aurora, São Carlos');
    expect(BrunoTools::execute('chamar_humano', ['motivo' => 'qualquer'])['motivo'])->toBe('outro');
});

it('o diagnóstico vira memória da conversa e volta no prompt do turno seguinte', function () {
    $fake = v2FakeDeepSeek([
        v2Tool('registrar_diagnostico', ['tipo_entidade' => 'associacao', 'dor_principal' => 'prestação de contas', 'estagio' => 'dor_clara']),
        v2Texto('Entendi, e hoje vocês fazem isso em planilha?'),
        v2Texto('Certo!'),
    ]);

    $r = v2Chat('a prestação de contas do convênio está matando a gente', 701);

    expect($r['reply'])->toBe('Entendi, e hoje vocês fazem isso em planilha?')
        ->and($r['diagnosis'])->toMatchArray(['dor_principal' => 'prestação de contas', 'estagio' => 'dor_clara'])
        ->and($r['handoff_reason'])->toBeNull();

    v2Chat('sim, tudo em planilha', 701);
    expect(end($fake->prompts))->toContain('DIAGNÓSTICO JÁ FEITO')->toContain('prestação de contas');
});

it('chamar_humano no meio da conversa volta como handoff_reason', function () {
    v2FakeDeepSeek([
        v2Tool('chamar_humano', ['motivo' => 'liberar_30_dias', 'detalhe' => 'Instituto Aurora']),
        v2Texto('Vou acionar o nosso atendimento humano — te chamam em até 2h em horário comercial.'),
    ]);

    expect(v2Chat('topo os 30 dias', 702)['handoff_reason'])->toBe('liberar_30_dias: Instituto Aurora');
});

// ─── CRM ─────────────────────────────────────────────────────────────────

it('o diagnóstico é gravado na ficha do lead e mesclado com o anterior', function () {
    $tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    $chat = WhatsappChat::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id, 'wa_id' => '5516988887777', 'contact_name' => 'Rita',
        'contact_phone' => '5516988887777', 'status' => 'open', 'is_bot_active' => true,
    ]);

    BrunoLeadSync::syncFromChat($chat, null, ['tipo_entidade' => 'associacao', 'dor_principal' => 'prestação de contas']);
    BrunoLeadSync::syncFromChat($chat, null, ['urgencia' => 'imediata']);

    $lead = Lead::withoutGlobalScopes()->where('tenant_id', $tenant->id)->latest('id')->first();
    expect($lead->meta['diagnostico'])->toMatchArray([
        'tipo_entidade' => 'associacao', 'dor_principal' => 'prestação de contas', 'urgencia' => 'imediata',
    ]);
});

// ─── Passagem para humano ────────────────────────────────────────────────

it('chat do site: handoff pela ferramenta manda para a equipe; "atendimento humano" numa oferta não cala o Bruno', function () {
    expect(WebChatService::replyIndicatesEscalation('Se preferir, nosso atendimento humano também pode te mostrar.'))->toBeFalse()
        ->and(WebChatService::replyIndicatesEscalation('Vou acionar o nosso atendimento humano — te chamam em até 2h.'))->toBeTrue();
});

it('WhatsApp: chamar_humano cria o handoff com o motivo e desliga o bot', function () {
    Http::fake(['*' => Http::response(['key' => ['id' => 'EVO_1']], 200)]);
    $tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    SystemSetting::setValue('bruno_sales_bot_tenant_id', (string) $tenant->id);
    $config = WhatsappConfig::create([
        'tenant_id' => $tenant->id, 'is_active' => true, 'ai_enabled' => true,
        'ai_provider' => 'gemini', 'outbound_enabled' => true, 'require_opt_in' => false,
    ]);
    WhatsappInstance::create([
        'tenant_id' => $tenant->id, 'instance_name' => 'v2_'.uniqid(), 'instance_token' => bin2hex(random_bytes(16)),
        'provider' => WhatsappInstance::PROVIDER_EVOLUTION, 'status' => 'open',
    ]);
    $chat = WhatsappChat::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id, 'wa_id' => '5516977776666', 'contact_name' => 'Instituto Aurora',
        'contact_phone' => '5516977776666', 'status' => 'open', 'is_bot_active' => true,
    ]);

    $mock = Mockery::mock(BruceAiService::class);
    $mock->shouldReceive('chat')->andReturn([
        'reply' => 'Combinado! A equipe vai liberar o acesso e te chama em até 2h.',
        'handoff_reason' => 'liberar_30_dias: Instituto Aurora',
        'diagnosis' => ['tipo_entidade' => 'instituto', 'estagio' => 'proximo_passo'],
        'error' => null,
    ]);
    app()->instance(BruceAiService::class, $mock);

    (new ProcessWhatsappAiResponse($config->id, $chat->id, 'quero os 30 dias'))->handle();

    expect($chat->refresh()->is_bot_active)->toBeFalse();
    $handoff = BrunoHandoff::withoutGlobalScopes()->where('whatsapp_chat_id', $chat->id)->first();
    expect($handoff)->not->toBeNull()
        ->and($handoff->briefing)->toContain('liberar_30_dias: Instituto Aurora')
        ->and($handoff->structured_data['motivo'] ?? null)->toBe('Bruno: liberar_30_dias: Instituto Aurora');

    // o diagnóstico do turno foi para a ficha do lead
    $lead = Lead::withoutGlobalScopes()->where('tenant_id', $tenant->id)->latest('id')->first();
    expect($lead->meta['diagnostico']['estagio'] ?? null)->toBe('proximo_passo');
});

// ─── Sandbox ─────────────────────────────────────────────────────────────

it('Sandbox mostra o diagnóstico e o pedido de humano', function () {
    $tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    $admin  = \App\Models\User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'super_admin']);
    v2FakeDeepSeek([
        v2Tool('registrar_diagnostico', ['tipo_entidade' => 'associacao', 'estagio' => 'entendendo']),
        v2Tool('chamar_humano', ['motivo' => 'pediu_pessoa'], 'call_2'),
        v2Texto('Vou acionar o nosso atendimento humano — te chamam em até 2h em horário comercial.'),
    ]);

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)
        ->actingAs($admin)
        ->get(route('admin.bruno.index'))
        ->assertOk()
        ->assertSee('O que o Bruno registrou');

    $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class)
        ->actingAs($admin)
        ->postJson(route('admin.bruno.chat'), ['message' => 'quero falar com uma pessoa'])
        ->assertOk()
        ->assertJsonPath('diagnosis.tipo_entidade', 'associacao')
        ->assertJsonPath('handoff_reason', 'pediu_pessoa');
});

// ─── Preço ───────────────────────────────────────────────────────────────

it('consultar_planos nunca devolve o plano Cortesia nem plano de R$ 1', function () {
    \App\Models\SubscriptionPlan::query()->delete();
    \App\Models\SubscriptionPlan::create(['name' => 'Cortesia', 'target_audience' => 'ngo', 'price' => 1.00, 'interval' => 'monthly', 'is_active' => true, 'show_on_home' => true, 'is_courtesy' => true]);
    \App\Models\SubscriptionPlan::create(['name' => 'Teste Interno', 'target_audience' => 'ngo', 'price' => 1.00, 'interval' => 'monthly', 'is_active' => true, 'show_on_home' => true, 'is_courtesy' => false]);
    \App\Models\SubscriptionPlan::create(['name' => 'Terceiro Setor', 'target_audience' => 'ngo', 'price' => 297.00, 'interval' => 'monthly', 'is_active' => true, 'show_on_home' => true, 'is_courtesy' => false]);

    $r = BrunoTools::execute('consultar_planos', ['painel' => 'terceiro_setor']);

    expect($r['total'])->toBe(1)
        ->and($r['planos'][0]['nome'])->toBe('Terceiro Setor')
        ->and($r['planos'][0]['preco_mensal'])->toBe('R$ 297,00');
});

it('sem plano público, consultar_planos manda chamar a equipe em vez de inventar', function () {
    \App\Models\SubscriptionPlan::query()->delete();
    \App\Models\SubscriptionPlan::create(['name' => 'Cortesia', 'target_audience' => 'ngo', 'price' => 1.00, 'interval' => 'monthly', 'is_active' => true, 'show_on_home' => true, 'is_courtesy' => true]);

    $r = BrunoTools::execute('consultar_planos', ['painel' => 'terceiro_setor']);

    expect($r['total'])->toBe(0)
        ->and($r['instrucao_llm'])->toContain('chamar_humano');
});

it('consultar_planos acha o plano ativo mesmo fora da home do site', function () {
    \App\Models\SubscriptionPlan::query()->delete();
    \App\Models\SubscriptionPlan::create(['name' => 'Terceiro Setor', 'target_audience' => 'ngo', 'price' => 349.90, 'interval' => 'monthly', 'is_active' => true, 'show_on_home' => false, 'is_courtesy' => false]);
    \App\Models\SubscriptionPlan::create(['name' => 'Antigo', 'target_audience' => 'ngo', 'price' => 199.00, 'interval' => 'monthly', 'is_active' => false, 'show_on_home' => false, 'is_courtesy' => false]);

    $r = BrunoTools::execute('consultar_planos', ['painel' => 'terceiro_setor']);

    expect($r['total'])->toBe(1)->and($r['planos'][0]['preco_mensal'])->toBe('R$ 349,90');
});

// ─── Vídeos da Escola Vivensi ────────────────────────────────────────────

function v2Escola(bool $ativo = true): void
{
    $curso = \App\Models\Course::create(['title' => 'Primeiros passos na Vivensi', 'slug' => 'primeiros-'.uniqid(), 'description' => 'x', 'is_active' => $ativo]);
    $mod = \App\Models\Module::create(['course_id' => $curso->id, 'title' => 'Beneficiários', 'order' => 1]);
    \App\Models\Lesson::create(['module_id' => $mod->id, 'title' => 'Cadastro de beneficiários', 'video_url' => 'https://www.youtube.com/watch?v=abcdefghijk', 'type' => 'video', 'order' => 1, 'duration_minutes' => 4]);
    \App\Models\Lesson::create(['module_id' => $mod->id, 'title' => 'Prestação de contas do projeto', 'video_url' => 'https://youtu.be/ZYXWVUTSRQP', 'type' => 'video', 'order' => 2]);
    \App\Models\Lesson::create(['module_id' => $mod->id, 'title' => 'Beneficiários em PDF', 'video_url' => '/storage/aula.mp4', 'type' => 'video', 'order' => 3]);
}

it('buscar_video devolve o vídeo da Escola ligado ao tema, só com link do YouTube/Vimeo', function () {
    v2Escola();

    $r = BrunoTools::execute('buscar_video', ['tema' => 'cadastro de beneficiários']);

    expect($r['videos'][0]['titulo'])->toBe('Cadastro de beneficiários')
        ->and($r['videos'][0]['link'])->toBe('https://www.youtube.com/watch?v=abcdefghijk')
        ->and(collect($r['videos'])->pluck('link')->all())->not->toContain('/storage/aula.mp4');
});

it('buscar_video não usa cursos inativos e não inventa quando não acha', function () {
    v2Escola(false);

    $r = BrunoTools::execute('buscar_video', ['tema' => 'beneficiários']);
    expect($r['videos'])->toBe([])->and($r['instrucao_llm'])->toContain('Não mencione vídeo');

    expect(BrunoTools::execute('buscar_video', ['tema' => 'ok'])['error'] ?? null)->not->toBeNull();
});

it('o prompt orienta o Bruno a oferecer vídeo da Escola', function () {
    expect(v2Prompt('como funciona o cadastro de beneficiarios'))->toContain('buscar_video');
});

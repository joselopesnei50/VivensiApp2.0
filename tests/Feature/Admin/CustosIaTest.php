<?php

use App\Mail\AiLowBalanceMail;
use App\Models\AiBalanceSnapshot;
use App\Models\AiUsageLog;
use App\Models\Notification;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AiCosts\AiCostReport;
use App\Services\AiCosts\AiFeature;
use App\Services\AiCosts\AiPricing;
use App\Services\AiCosts\AiUsageContext;
use App\Services\DeepSeekService;
use App\Services\GeminiService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Cache::flush();
    AiUsageContext::setTenant(null);
    SystemSetting::setValue('deepseek_api_key', 'sk-teste', 'api');
    SystemSetting::setValue('gemini_api_key', 'g-teste', 'api');
    Carbon::setTestNow('2026-12-30 14:00:00'); // UTC, quarta, fora do pico
});
afterEach(fn () => Carbon::setTestNow());

function custosAdmin(): User
{
    return User::factory()->create([
        'tenant_id' => Tenant::factory()->create(['subscription_status' => 'active'])->id,
        'role' => 'super_admin', 'two_factor_confirmed_at' => now(),
    ]);
}

function respostaDeepSeek(int $hit, int $miss, int $out): array
{
    return [
        'choices' => [['message' => ['content' => 'resposta sigilosa']]],
        'usage' => ['prompt_tokens' => $hit + $miss, 'prompt_cache_hit_tokens' => $hit, 'prompt_cache_miss_tokens' => $miss, 'completion_tokens' => $out],
    ];
}

function saldoFake(string $valor): void
{
    Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
    Http::fake(['api.deepseek.com/user/balance' => Http::response(['is_available' => true, 'balance_infos' => [
        ['currency' => 'CNY', 'total_balance' => '0.00'], ['currency' => 'USD', 'total_balance' => $valor],
    ]])]);
}

// ── registro ─────────────────────────────────────────────────────────────────

it('registra tokens, custo e organização de uma chamada à DeepSeek', function () {
    Http::fake(['api.deepseek.com/*' => Http::response(respostaDeepSeek(1000, 2000, 3000))]);
    $t = Tenant::factory()->create();

    app(DeepSeekService::class)->chat([['role' => 'user', 'content' => 'segredo']], 'deepseek-v4-pro', null, $t->id);

    $log = AiUsageLog::sole();
    expect($log->only(['tenant_id', 'provider', 'model', 'cached_tokens', 'input_tokens', 'output_tokens', 'peak', 'status']))
        ->toBe(['tenant_id' => $t->id, 'provider' => 'deepseek', 'model' => 'deepseek-v4-pro', 'cached_tokens' => 1000, 'input_tokens' => 2000, 'output_tokens' => 3000, 'peak' => false, 'status' => 200]);
    expect($log->cost_usd)->toEqualWithDelta((1000 * 0.022 + 2000 * 0.66 + 3000 * 1.98) / 1e6, 1e-8);
    expect(json_encode($log->getAttributes()))->not->toContain('segredo')->not->toContain('sigilosa');
});

it('confere com a cobrança real da DeepSeek de 09/12 (flash e pro, com e sem pico)', function () {
    $flash = AiPricing::cost('deepseek-flash', ['input' => 2454, 'cached' => 20352, 'output' => 1143])
        + AiPricing::cost('deepseek-flash', ['input' => 1330, 'cached' => 6272, 'output' => 420], true);
    $pro = AiPricing::cost('deepseek-v4-pro', ['input' => 902, 'cached' => 768, 'output' => 10078], true);

    expect($flash)->toEqualWithDelta(0.002055588, 1e-9)->and($pro)->toEqualWithDelta(0.041133312, 1e-9);
});

it('reconhece o horário de pico só em dias úteis', function () {
    $pico = fn ($d) => AiPricing::isPeak('deepseek-flash', Carbon::parse($d, 'UTC'));
    expect($pico('2026-12-30 01:00'))->toBeTrue()->and($pico('2026-12-30 03:59'))->toBeTrue()
        ->and($pico('2026-12-30 04:00'))->toBeFalse()->and($pico('2026-12-30 09:59'))->toBeTrue()
        ->and($pico('2026-12-30 10:00'))->toBeFalse()->and($pico('2026-12-27 07:00'))->toBeFalse();
    // 04h em Brasília = 07h UTC
    expect(AiPricing::isPeak('deepseek-flash', Carbon::parse('2026-12-30 04:00', 'America/Sao_Paulo')))->toBeTrue()
        ->and(AiPricing::isPeak('gemini-2.5-flash', Carbon::parse('2026-12-30 02:00', 'UTC')))->toBeFalse();
});

it('trata o nome antigo e o novo do Flash como o mesmo modelo', function () {
    expect(AiPricing::normalizeModel('deepseek-v4-flash'))->toBe('deepseek-flash')
        ->and(AiPricing::normalizeModel('deepseek-flash'))->toBe('deepseek-flash')
        ->and(AiPricing::normalizeModel('models/gemini-2.5-flash'))->toBe('gemini-2.5-flash');
});

it('registra o Gemini com custo zero na faixa gratuita e com áudio na paga', function () {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
        'candidates' => [['content' => ['parts' => [['text' => 'ok']]]]],
        'usageMetadata' => ['promptTokenCount' => 1500, 'candidatesTokenCount' => 100, 'thoughtsTokenCount' => 50,
            'promptTokensDetails' => [['modality' => 'TEXT', 'tokenCount' => 500], ['modality' => 'AUDIO', 'tokenCount' => 1000]]],
    ])]);

    app(GeminiService::class)->generateText('oi');
    expect(AiUsageLog::sole()->only(['provider', 'input_tokens', 'output_tokens', 'cost_usd']))
        ->toBe(['provider' => 'gemini', 'input_tokens' => 1500, 'output_tokens' => 150, 'cost_usd' => 0.0]);

    SystemSetting::setValue('ai_gemini_free', '0', 'ai');
    app(GeminiService::class)->generateText('oi');
    expect(AiUsageLog::latest('id')->first()->cost_usd)->toEqualWithDelta((500 * 0.30 + 1000 * 1.00 + 150 * 2.50) / 1e6, 1e-8);
});

it('registra chamadas diretas, que não passam pelo DeepSeekService', function () {
    Http::fake(['api.deepseek.com/*' => Http::response(respostaDeepSeek(0, 100, 50))]);
    $admin = custosAdmin();
    $this->actingAs($admin);

    app(\App\Http\Controllers\IntegrationTestController::class)->testDeepSeek();

    // teste de conexão é uso interno: não entra na conta da organização do admin
    expect(AiUsageLog::sole()->only(['feature', 'tenant_id']))->toBe(['feature' => 'teste', 'tenant_id' => null]);
});

it('chamada com erro conta como falha, sem custo', function () {
    Http::fake(['api.deepseek.com/*' => Http::response('erro', 500)]);
    app(DeepSeekService::class)->chat([['role' => 'user', 'content' => 'x']], null, null, null, 61);
    expect(AiUsageLog::sole()->only(['status', 'cost_usd']))->toBe(['status' => 500, 'cost_usd' => 0.0]);
});

it('uma falha no registro nunca derruba a chamada de IA', function () {
    Http::fake(['api.deepseek.com/*' => Http::response(respostaDeepSeek(0, 1, 1))]);
    \Illuminate\Support\Facades\Schema::drop('ai_usage_logs');
    expect(app(DeepSeekService::class)->chat([['role' => 'user', 'content' => 'x']]))->toHaveKey('choices');
});

it('ignora outros endereços', function () {
    Http::fake(['*' => Http::response(['ok' => true])]);
    Http::get('https://exemplo.com/chat/completions');
    expect(AiUsageLog::count())->toBe(0);
});

it('identifica a função, dando prioridade a quem usa o Bruce por dentro', function () {
    expect(AiFeature::fromClasses(['Services\\DeepSeekService', 'Services\\BruceAiService', 'Jobs\\ProcessWhatsappAiResponse']))->toBe('atendimento')
        ->and(AiFeature::fromClasses(['Services\\DeepSeekService', 'Services\\BruceAiService', 'Http\\Controllers\\Api\\BruceAiController']))->toBe('bruce')
        ->and(AiFeature::fromClasses(['Services\\StrategyRoom\\ToolCallingAgent']))->toBe('sala')
        ->and(AiFeature::fromClasses(['Services\\EmailCampaignAiService']))->toBe('email')
        ->and(AiFeature::fromClasses([]))->toBe('outros');
});

it('toda regra aponta para uma classe que existe e tem nome na tela', function () {
    $rules = (new ReflectionClass(AiFeature::class))->getConstant('RULES');
    $files = collect(\Illuminate\Support\Facades\File::allFiles(app_path()))->map(fn ($f) => str_replace(['/', '.php'], ['\\', ''], $f->getRelativePathname()));
    foreach ($rules as $prefix => $feature) {
        expect($files->contains(fn ($c) => str_starts_with($c, $prefix)))->toBeTrue("Regra sem classe: {$prefix}");
        expect(AiFeature::LABELS)->toHaveKey($feature);
    }
});

it('a organização de um job não vaza para o seguinte', function () {
    AiUsageContext::setTenant(99);
    dispatch(function () {
        cache()->put('org_no_job', AiUsageContext::tenantId() ?? 'nenhuma');
    });
    expect(cache('org_no_job'))->toBe('nenhuma');
});

// ── saldo ────────────────────────────────────────────────────────────────────

it('avisa uma vez quando o saldo fica baixo, outra quando acaba, e recomeça após recarga', function () {
    Mail::fake();
    $admin = custosAdmin();

    saldoFake('5.00');  $this->artisan('ia:saldo');
    Mail::assertNothingOutgoing();

    saldoFake('0.66');  $this->artisan('ia:saldo'); $this->artisan('ia:saldo');
    Mail::assertSent(AiLowBalanceMail::class, 1);
    Mail::assertSent(AiLowBalanceMail::class, fn ($m) => $m->hasTo($admin->email) && str_contains($m->amount, '0,66'));

    saldoFake('0.00');  $this->artisan('ia:saldo');
    Mail::assertSent(AiLowBalanceMail::class, 2);

    saldoFake('10.00'); $this->artisan('ia:saldo');
    saldoFake('1.00');  $this->artisan('ia:saldo');
    Mail::assertSent(AiLowBalanceMail::class, 3);

    expect(Notification::where('user_id', $admin->id)->where('link', '/admin/custos-ia')->count())->toBe(3)
        ->and(AiBalanceSnapshot::count())->toBe(6);
});

it('avisa na hora quando a DeepSeek recusa por falta de saldo', function () {
    Mail::fake();
    custosAdmin();
    Http::fake(['api.deepseek.com/*' => Http::response(['error' => ['message' => 'Insufficient Balance']], 402)]);
    app(DeepSeekService::class)->chat([['role' => 'user', 'content' => 'x']], null, null, null, 61);
    Mail::assertSent(AiLowBalanceMail::class, fn ($m) => $m->empty);
});

it('o e-mail de saldo abre sem erro', function () {
    expect((new AiLowBalanceMail('Saldo da IA está baixo', 'Restam poucos.', 'US$ 0,66', false))->render())->toContain('US$ 0,66')->toContain('platform.deepseek.com');
});

it('DeepSeek fora do ar não grava saldo nem avisa', function () {
    Mail::fake();
    Http::fake(['api.deepseek.com/*' => Http::response('', 503)]);
    $this->artisan('ia:saldo')->assertSuccessful();
    expect(AiBalanceSnapshot::count())->toBe(0);
    Mail::assertNothingOutgoing();
});

it('aponta gasto que não passou pela Vivensi e ignora recarga e arredondamento', function () {
    foreach ([['-3 hours', 5.00], ['-2 hours', 3.40], ['-1 hour', 8.40], ['-1 minute', 8.30]] as [$quando, $saldo]) {
        AiBalanceSnapshot::forceCreate(['currency' => 'USD', 'balance' => $saldo, 'created_at' => now()->modify($quando)]);
    }
    AiUsageLog::forceCreate(['provider' => 'deepseek', 'model' => 'deepseek-flash', 'feature' => 'blog', 'cost_usd' => 0.10, 'created_at' => now()->subMinutes(90)]);
    expect(app(AiCostReport::class)->build('30')['outside'])->toEqualWithDelta(1.60, 0.001);

    AiUsageLog::query()->update(['cost_usd' => 1.65]);
    expect(app(AiCostReport::class)->build('30')['outside'])->toBeNull();
});

it('apaga registros antigos', function () {
    Http::fake(['*' => Http::response('', 503)]);
    foreach ([500, 10] as $dias) {
        AiUsageLog::forceCreate(['provider' => 'deepseek', 'model' => 'deepseek-flash', 'feature' => 'blog', 'created_at' => now()->subDays($dias)]);
    }
    $this->artisan('ia:saldo');
    expect(AiUsageLog::count())->toBe(1);
});

// ── tela ─────────────────────────────────────────────────────────────────────

it('só o super admin abre', function () {
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create(['subscription_status' => 'active'])->id, 'role' => 'manager']);
    $this->actingAs($user)->get('/admin/custos-ia')->assertStatus(403);
    $this->actingAs($user)->post('/admin/custos-ia/config', ['limite' => 1, 'cotacao' => 5])->assertStatus(403);
});

it('abre vazia e com dados, em todos os períodos', function () {
    $this->actingAs(custosAdmin())->withSession(['2fa_verified' => true]);
    $this->get('/admin/custos-ia')->assertOk()->assertSee('Nenhuma chamada no período');

    $org = Tenant::factory()->create(['name' => 'Instituto Exemplo']);
    AiUsageLog::forceCreate(['tenant_id' => $org->id, 'provider' => 'deepseek', 'model' => 'deepseek-v4-pro', 'feature' => 'editais', 'output_tokens' => 10000, 'cost_usd' => 0.75, 'created_at' => now()]);
    AiUsageLog::forceCreate(['provider' => 'deepseek', 'model' => 'deepseek-flash', 'feature' => 'blog', 'output_tokens' => 10, 'cost_usd' => 0.25, 'created_at' => now()->subDay()]);
    AiBalanceSnapshot::forceCreate(['currency' => 'USD', 'balance' => 0.66, 'created_at' => now()]);

    foreach (['7', '30', '90', 'mes', 'invalido'] as $p) {
        $this->get("/admin/custos-ia?periodo={$p}")->assertOk()
            ->assertSee('Instituto Exemplo')->assertSee('Vivensi (uso interno)')->assertSee('Análise e proposta de edital')
            ->assertSee('US$ 1,00')->assertSee('R$ 5,50')->assertSee('Saldo baixo na DeepSeek');
    }
});

it('salva aviso e cotação com vírgula e valida', function () {
    $this->actingAs(custosAdmin())->withSession(['2fa_verified' => true]);
    $this->post('/admin/custos-ia/config', ['limite' => '3,50', 'cotacao' => '5,42'])->assertSessionHasNoErrors();
    expect((float) SystemSetting::getValue('ai_low_balance_usd'))->toBe(3.5)
        ->and(AiCostReport::usdBrl())->toBe(5.42)->and(AiPricing::geminiFree())->toBeFalse();
    $this->post('/admin/custos-ia/config', ['limite' => 'abc', 'cotacao' => '0'])->assertSessionHasErrors(['limite', 'cotacao']);
});

it('o botão atualiza o saldo', function () {
    Mail::fake();
    saldoFake('7.77');
    $this->actingAs(custosAdmin())->withSession(['2fa_verified' => true])->post('/admin/custos-ia/saldo')->assertSessionHas('success');
    expect(AiBalanceSnapshot::sole()->balance)->toBe(7.77);
});

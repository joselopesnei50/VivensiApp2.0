<?php

use App\Jobs\GenerateAutoSocialPostJob;
use App\Models\Attendance;
use App\Models\Beneficiary;
use App\Models\Project;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DeepSeekService;
use App\Services\Social\OrgSocialAutoConfig;
use App\Services\Social\OrgSocialProfile;
use App\Services\Social\SocialArtService;
use App\Services\Social\SocialArtStore;
use App\Services\Social\SocialAutoPlanner;
use App\Services\Social\SocialPostGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

/*
| Posts automáticos no painel do cliente: configuração por organização,
| limite de 3 por semana, IA escrevendo como a organização (projetos e
| números), artes com a marca dela e a tela do gestor e da coordenação.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 08:00:00'); // terça-feira
    SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');
    Cache::flush();
    Storage::fake('public');

    $this->tenant = Tenant::factory()->ngo()->create([
        'subscription_status' => 'active', 'name' => 'Associação Bom Futuro', 'brand_color' => '#f97316',
        'cidade' => 'Araraquara', 'estado' => 'SP',
    ]);
    $this->gestor = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo']);
    $this->coord = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'manager']);
    $this->colab = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'employee']);
    $this->account = SocialAccount::create([
        'tenant_id' => $this->tenant->id, 'platform' => 'facebook', 'page_id' => 'pg9', 'page_name' => 'Bom Futuro',
        'access_token' => 'tok', 'instagram_business_id' => 'ig9', 'instagram_username' => 'bomfuturo', 'is_active' => true,
    ]);
    $this->project = Project::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id, 'name' => 'Escolinha de Futebol', 'status' => 'active',
        'description' => 'Aulas de futebol no contraturno para 60 crianças.', 'budget' => 1000,
    ]);

    $this->on = function (array $over = []) {
        return OrgSocialAutoConfig::save($this->tenant->id, array_merge(['enabled' => true, 'user_id' => $this->gestor->id], $over));
    };

    // respostas da IA (redação e revisão) e o que foi pedido a ela
    $this->prompts = [];
    $this->ai = function (array $draft, ?array $review = null) {
        $answers = [json_encode($draft, JSON_UNESCAPED_UNICODE), json_encode($review ?? $draft, JSON_UNESCAPED_UNICODE)];
        $prompts = &$this->prompts;
        app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) use (&$answers, &$prompts) {
            $m->shouldReceive('chat')->times(2)->andReturnUsing(function ($messages, $model = null, $tools = null, $tenantId = null) use (&$answers, &$prompts) {
                $prompts[] = ['system' => $messages[0]['content'], 'user' => $messages[1]['content'], 'tenant' => $tenantId];
                return ['choices' => [['message' => ['content' => array_shift($answers)]]]];
            });
        }));
    };

    $this->attendances = function (int $n, string $month = '2026-11') {
        for ($i = 0; $i < $n; $i++) {
            $b = Beneficiary::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'name' => "Pessoa {$i}", 'status' => 'active']);
            Attendance::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'beneficiary_id' => $b->id, 'user_id' => $this->gestor->id, 'date' => "{$month}-1" . ($i % 9), 'type' => 'individual', 'description' => 'x']);
        }
    };
    $this->run = fn (ScheduledPost $p) => (new GenerateAutoSocialPostJob($p->id))->handle(app(SocialPostGeneratorService::class), app(SocialArtStore::class));
});

afterEach(fn () => Carbon::setTestNow());

it('cada organização tem a sua configuração, com no máximo 3 horários', function () {
    $cfg = OrgSocialAutoConfig::get($this->tenant->id);
    expect($cfg['enabled'])->toBeFalse()->and($cfg['scope'])->toBe('org')->and($cfg['slots'])->toHaveCount(3)->and($cfg['visual'])->toBe('marca');

    $slots = OrgSocialAutoConfig::cleanSlots([
        ['dow' => 1, 'time' => '09:00', 'type' => 'dica'], ['dow' => 2, 'time' => '09:00', 'type' => 'carrossel'],
        ['dow' => 3, 'time' => '09:00', 'type' => 'frase'], ['dow' => 4, 'time' => '09:00', 'type' => 'dica'],
        ['dow' => 5, 'time' => '25:00', 'type' => 'dica'], ['dow' => 6, 'time' => '10:00', 'type' => 'numeros'],
    ]);
    expect($slots)->toHaveCount(3);

    $outra = Tenant::factory()->ngo()->create();
    OrgSocialAutoConfig::save($outra->id, ['enabled' => true]);
    expect(OrgSocialAutoConfig::enabledTenantIds())->toBe([$outra->id])
        ->and(OrgSocialAutoConfig::get($this->tenant->id)['enabled'])->toBeFalse();
});

it('a pauta respeita o limite de 3 posts por semana, contando os avulsos', function () {
    Queue::fake();
    ($this->on)(['slots' => [['dow' => 3, 'time' => '10:00', 'type' => 'dica'], ['dow' => 4, 'time' => '10:00', 'type' => 'dica'], ['dow' => 5, 'time' => '10:00', 'type' => 'frase']], 'dates' => false]);
    $planner = app(SocialAutoPlanner::class);
    $cfg = OrgSocialAutoConfig::get($this->tenant->id);

    $planner->createOne('dica', now()->addDay(), 'Bazar de sábado, das 9h às 13h, na sede', null, $cfg);
    expect($planner->plan(null, $cfg))->toBe(2)
        ->and(OrgSocialAutoConfig::usedThisWeek($this->tenant->id))->toBe(3)
        ->and($planner->plan(null, $cfg))->toBe(0);
    expect(fn () => $planner->createOne('frase', now()->addDays(2), null, null, $cfg))->toThrow(RuntimeException::class, 'já usou os 3 posts');

    $posts = ScheduledPost::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->get();
    expect($posts->pluck('ai_meta')->pluck('scope')->unique()->all())->toBe(['org'])
        ->and($posts->pluck('status')->unique()->all())->toBe(['generating']);

    // segunda-feira o limite renova
    Carbon::setTestNow('2026-12-07 07:00:00');
    expect(OrgSocialAutoConfig::remainingThisWeek($this->tenant->id))->toBe(3);
});

it('o agendador cria a pauta de todas as organizações ligadas, cada uma no seu limite', function () {
    Queue::fake();
    ($this->on)(['dates' => false]);
    $outra = Tenant::factory()->ngo()->create();
    OrgSocialAutoConfig::save($outra->id, ['enabled' => true, 'user_id' => $this->gestor->id]); // sem conta Meta

    $this->artisan('social:auto-plan')->expectsOutputToContain('Organizações: 3 post(s)')->expectsOutputToContain("Organização {$outra->id}: Nenhuma página")->assertExitCode(0);
    Queue::assertPushed(GenerateAutoSocialPostJob::class, 3); // 4 horários nos próximos 7 dias, limite 3
});

it('uma vez por mês sai o post de resultados do mês anterior e depois um projeto real', function () {
    Queue::fake();
    ($this->on)(['dates' => false]);
    ($this->attendances)(4);
    $planner = app(SocialAutoPlanner::class);
    $cfg = OrgSocialAutoConfig::get($this->tenant->id);

    $a = $planner->createOne('carrossel', now()->addDay(), null, null, $cfg);
    $b = $planner->createOne('carrossel', now()->addDays(2), null, null, $cfg);
    $c = $planner->createOne('frase', now()->addDays(3), null, null, $cfg);

    expect($a->ai_meta['type'])->toBe('numeros')
        ->and($a->ai_meta['theme'])->toBe('numeros:2026-11')
        ->and($a->ai_meta['numeros']['itens'][0])->toBe(['valor' => '4', 'rotulo' => 'atendimentos realizados'])
        ->and($a->ai_meta['numeros']['periodo'])->toBe('novembro de 2026')
        ->and($b->ai_meta['theme'])->toBe('projeto:' . $this->project->id)
        ->and($b->ai_meta['type'])->toBe('carrossel')
        ->and(array_key_exists($c->ai_meta['theme'], SocialPostGeneratorService::ORG_PILLARS))->toBeTrue();
});

it('a IA escreve como a organização, só com os dados dela, e os números vêm do sistema', function () {
    Queue::fake();
    ($this->on)(['dates' => false]);
    ($this->attendances)(7);
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay(), null, null, OrgSocialAutoConfig::get($this->tenant->id));
    expect($post->ai_meta['type'])->toBe('numeros');

    ($this->ai)([
        'categoria' => 'Resultados de novembro', 'titulo' => 'Novembro foi de muito trabalho',
        'itens' => [['valor' => '9999', 'rotulo' => 'inventado']],
        'texto' => 'Cada número é uma família acompanhada.', 'legenda' => "Obrigado a quem apoia! 💛\n\nSeguimos juntos.", 'hashtags' => ['araraquara', 'terceirosetor'],
    ]);
    ($this->run)($post);
    $post->refresh();

    expect($post->status)->toBe('pending_approval')
        ->and($post->ai_meta['art']['itens'][0])->toBe(['valor' => '7', 'rotulo' => 'atendimentos realizados'])
        ->and($post->mediaList())->toHaveCount(1);
    $first = $this->prompts[0];
    expect($first['tenant'])->toBe($this->tenant->id)
        ->and($first['system'])->toContain('Nunca cite nome de beneficiário')
        ->and($first['system'])->toContain('Não mencione a Vivensi')
        ->and($first['user'])->toContain('Associação Bom Futuro')
        ->and($first['user'])->toContain('Araraquara/SP')
        ->and($first['user'])->toContain('Escolinha de Futebol')
        ->and($first['user'])->toContain('- 7 atendimentos realizados')
        ->and($first['user'])->not->toContain('Pessoa 0')
        ->and($first['user'])->not->toContain('vivensi.app.br')
        ->and($this->prompts[1]['user'])->toContain('NÃO esteja nas informações');
});

it('o post de projeto leva os dados do projeto para a IA', function () {
    Queue::fake();
    ($this->on)(['dates' => false]);
    $post = app(SocialAutoPlanner::class)->createOne('carrossel', now()->addDay(), null, null, OrgSocialAutoConfig::get($this->tenant->id));
    expect($post->ai_meta['theme'])->toBe('projeto:' . $this->project->id);

    ($this->ai)([
        'categoria' => 'Nosso projeto', 'titulo' => 'Conheça a Escolinha de Futebol', 'subtitulo' => 'Esporte e escola juntos',
        'passos' => [['titulo' => 'Aulas no contraturno', 'texto' => 'As crianças treinam fora do horário da escola.', 'destaque' => '60 crianças participam.'],
            ['titulo' => 'Como apoiar', 'texto' => 'Doe ou seja voluntário.', 'destaque' => '']],
        'final' => ['titulo' => 'Faça parte', 'itens' => ['Doe', 'Compartilhe'], 'botao' => 'Saiba mais no link da bio'],
        'legenda' => 'Conheça nosso projeto.', 'hashtags' => ['futebol'],
    ]);
    ($this->run)($post);
    $post->refresh();

    expect($this->prompts[0]['user'])->toContain('Apresentar o projeto "Escolinha de Futebol"')
        ->and($this->prompts[0]['user'])->toContain('Aulas de futebol no contraturno')
        ->and($post->ai_meta['art']['passos'][0]['vivensi'])->toBe('60 crianças participam.')
        ->and($post->mediaList())->toHaveCount(4);
});

it('a arte usa a cor e o logo da organização, com bom contraste', function () {
    $art = new SocialArtService();
    foreach (['#f97316', '#facc15', '#1e3a8a', '#16a34a', '#ffffff', '#000000'] as $hex) {
        $dark = SocialArtService::brandPalette($hex, 'marca');
        $light = SocialArtService::brandPalette($hex, 'marca_clara');
        expect(SocialArtService::contrast($dark['bg'], $dark['title']))->toBeGreaterThanOrEqual(4.5)
            ->and(SocialArtService::contrast($dark['pale'], $dark['navy']))->toBeGreaterThanOrEqual(4.5)
            ->and(SocialArtService::contrast($light['bg'], $light['accent']))->toBeGreaterThanOrEqual(4.5)
            ->and(SocialArtService::contrast($light['bg'], $light['title']))->toBeGreaterThanOrEqual(4.5);
    }

    $logo = imagecreatetruecolor(300, 120);
    imagefill($logo, 0, 0, imagecolorallocate($logo, 200, 30, 30));
    ob_start(); imagepng($logo); $png = ob_get_clean();
    $brand = ['nome' => 'Bom Futuro', 'cor' => '#f97316', 'logo' => $png, 'rodape' => '@bomfuturo'];
    $jpg = $art->render('numeros', ['categoria' => 'Resultados', 'titulo' => 'Novembro', 'itens' => [['valor' => '12', 'rotulo' => 'atendimentos']], 'texto' => 'Obrigado.'], 'marca', $brand)[0];
    $info = getimagesizefromstring($jpg);
    expect($info[0])->toBe(1080)->and($info[1])->toBe(1350);

    // o canto do logo fica branco (selo) e tem o vermelho do logo dentro
    $im = imagecreatefromstring($jpg);
    $px = fn ($x, $y) => array_values(array_slice(imagecolorsforindex($im, imagecolorat($im, $x, $y)), 0, 3));
    expect($px(1080 - 84 - 120, 70)[0])->toBeGreaterThan(235)
        ->and($px(1080 - 84 - 64, 116)[0])->toBeGreaterThan(150)
        ->and($px(1080 - 84 - 64, 116)[1])->toBeLessThan(90);

    $perfil = OrgSocialProfile::brand($this->tenant->id);
    expect($perfil['rodape'])->toBe('@bomfuturo')->and($perfil['cor'])->toBe('#f97316');
});

it('gestor e coordenação usam a tela; colaborador não; cada um só vê a sua organização', function () {
    Queue::fake();
    ($this->on)();
    $this->actingAs($this->gestor)->get(route('social.auto.index'))->assertOk()->assertSee('Posts Automáticos')->assertSee('Esta semana: 0 de 3 posts');
    $this->actingAs($this->coord)->get(route('social.auto.index'))->assertOk();
    $this->actingAs($this->colab)->get(route('social.auto.index'))->assertStatus(403);

    $outra = Tenant::factory()->ngo()->create(['subscription_status' => 'active']);
    $intruso = User::factory()->create(['tenant_id' => $outra->id, 'role' => 'ngo']);
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay(), 'Bazar no sábado às 9h', null, OrgSocialAutoConfig::get($this->tenant->id));
    $post->update(['status' => 'pending_approval', 'caption' => 'Legenda']);

    $this->actingAs($intruso)->get(route('social.auto.index'))->assertOk()->assertDontSee('Bazar no sábado');
    $this->actingAs($intruso)->post(route('social.auto.approve', $post->id), ['caption' => 'x', 'scheduled_at' => now()->addDay()->format('Y-m-d H:i')])->assertNotFound();

    $this->actingAs($this->coord)->post(route('social.auto.approve', $post->id), ['caption' => 'Venha!', 'scheduled_at' => now()->addDay()->format('Y-m-d H:i')])->assertRedirect();
    expect($post->fresh()->status)->toBe('scheduled')->and($post->fresh()->approved_by)->toBe($this->coord->id);
});

it('a tela liga, salva a configuração, gera um post e limita as novas versões', function () {
    Queue::fake();
    $this->actingAs($this->gestor)->post(route('social.auto.toggle'), ['enabled' => 1])->assertRedirect();
    expect(OrgSocialAutoConfig::get($this->tenant->id)['enabled'])->toBeTrue()
        ->and(OrgSocialAutoConfig::get($this->tenant->id)['user_id'])->toBe($this->gestor->id);

    $this->actingAs($this->gestor)->post(route('social.auto.config'), [
        'platform' => 'instagram', 'horizon' => 7, 'visual' => 'marca_clara', 'numbers' => 1,
        'slots' => [['dow' => 1, 'time' => '09:00', 'type' => 'dica'], ['dow' => 2, 'time' => '09:00', 'type' => 'dica'], ['dow' => 3, 'time' => '09:00', 'type' => 'dica'], ['dow' => 4, 'time' => '09:00', 'type' => 'dica']],
    ])->assertSessionHasErrors('slots');
    $this->actingAs($this->gestor)->post(route('social.auto.config'), [
        'platform' => 'instagram', 'horizon' => 7, 'visual' => 'marca_clara', 'numbers' => 1,
        'slots' => [['dow' => 1, 'time' => '09:00', 'type' => 'dica']],
    ])->assertSessionHasNoErrors();
    $cfg = OrgSocialAutoConfig::get($this->tenant->id);
    expect($cfg['visual'])->toBe('marca_clara')->and($cfg['dates'])->toBeFalse()->and($cfg['slots'])->toHaveCount(1)->and($cfg['enabled'])->toBeTrue();

    $this->actingAs($this->gestor)->post(route('social.auto.create'), ['type' => 'numeros', 'scheduled_at' => now()->addDay()->format('Y-m-d H:i')])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'Não há atendimentos registrados em novembro'));
    $this->actingAs($this->gestor)->post(route('social.auto.create'), ['type' => 'dica', 'tema' => 'Bazar', 'scheduled_at' => now()->addDay()->format('Y-m-d H:i')])
        ->assertSessionHas('success');
    $post = ScheduledPost::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->latest('id')->first();
    expect($post->ai_meta['visual'])->toBe('marca_clara')->and($post->platform)->toBe('instagram');

    ScheduledPost::withoutGlobalScopes()->whereKey($post->id)->update(['status' => 'pending_approval']);
    $this->actingAs($this->gestor)->post(route('social.auto.regenerate', $post->id))->assertSessionHas('success');
    ScheduledPost::withoutGlobalScopes()->whereKey($post->id)->update(['status' => 'pending_approval']);
    $this->actingAs($this->gestor)->post(route('social.auto.regenerate', $post->id))->assertSessionHas('success');
    ScheduledPost::withoutGlobalScopes()->whereKey($post->id)->update(['status' => 'pending_approval']);
    $this->actingAs($this->gestor)->post(route('social.auto.regenerate', $post->id))->assertSessionHas('error');
    expect($post->fresh()->ai_meta['versions'])->toBe(3);
    Queue::assertPushed(GenerateAutoSocialPostJob::class, 3);
});

it('trocar o visual redesenha com a marca da organização, sem chamar a IA', function () {
    Queue::fake();
    ($this->on)();
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay(), 'Bazar', null, OrgSocialAutoConfig::get($this->tenant->id));
    $post->update(['status' => 'pending_approval', 'caption' => 'Legenda', 'ai_meta' => $post->ai_meta + [
        'art' => ['categoria' => 'Bazar', 'titulo' => 'Bazar no sábado', 'subtitulo' => '', 'itens' => ['Roupas', 'Livros']],
    ]]);
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, fn (MockInterface $m) => $m->shouldNotReceive('chat')));

    $this->actingAs($this->gestor)->post(route('social.auto.restyle', $post->id), ['visual' => 'marca_clara', 'caption' => 'Nova legenda'])
        ->assertRedirect(route('social.auto.index') . '#post-' . $post->id);
    $post->refresh();
    expect($post->ai_meta['visual'])->toBe('marca_clara')->and($post->caption)->toBe('Nova legenda');
    Storage::disk('public')->assertExists($post->ai_meta['files'][0]);

    $this->actingAs($this->gestor)->post(route('social.auto.restyle', $post->id), ['visual' => 'azul'])->assertSessionHasErrors('visual');
});

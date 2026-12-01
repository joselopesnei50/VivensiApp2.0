<?php

use App\Jobs\GenerateAutoSocialPostJob;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DeepSeekService;
use App\Services\MetaSocialPublisherService;
use App\Services\Social\SocialArtService;
use App\Services\Social\SocialAutoConfig;
use App\Services\Social\SocialAutoPlanner;
use App\Services\Social\SocialDates;
use App\Services\Social\SocialPostGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

/*
| Posts automáticos de Instagram/Facebook (Super Admin): artes, datas,
| pauta, geração com IA, aprovação e publicação de carrossel no Facebook.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 08:00:00');
    SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');
    Cache::flush();
    Storage::fake('public');

    $this->tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'super_admin', 'two_factor_confirmed_at' => now()]);
    $this->account = SocialAccount::create([
        'tenant_id' => $this->tenant->id, 'platform' => 'facebook', 'page_id' => 'pg1', 'page_name' => 'Vivensi',
        'access_token' => 'tok', 'instagram_business_id' => 'ig1', 'instagram_username' => 'vivensi.app', 'is_active' => true,
    ]);

    $this->cfg = function (array $over = []) {
        SocialAutoConfig::save(array_merge([
            'enabled' => true, 'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'platform' => 'both', 'horizon' => 7, 'dates' => true, 'blog' => false,
            'slots' => [['dow' => 1, 'time' => '09:00', 'type' => 'carrossel'], ['dow' => 3, 'time' => '12:00', 'type' => 'dica'], ['dow' => 5, 'time' => '18:00', 'type' => 'frase']],
        ], $over));
        Cache::flush();
    };

    // respostas da IA: 1ª redação, 2ª revisão
    $this->ai = function (array $draft, ?array $review = null, int $times = 2) {
        $answers = [json_encode($draft, JSON_UNESCAPED_UNICODE), $review === null ? 'não é json' : json_encode($review, JSON_UNESCAPED_UNICODE)];
        app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) use (&$answers, $times) {
            $m->shouldReceive('chat')->times($times)->andReturnUsing(function () use (&$answers) {
                return ['choices' => [['message' => ['content' => array_shift($answers)]]]];
            });
        }));
    };

    $this->dica = [
        'categoria' => 'Planejamento', 'titulo' => '5 passos para planejar 2027', 'subtitulo' => 'Comece janeiro com tudo no lugar.',
        'itens' => ['Revise 2026', 'Defina metas', 'Marque os editais'],
        'legenda' => "Janeiro chega rápido. 📅\n\nComece pelas metas. #planejamento\n\n\n\nSalve este post.",
        'hashtags' => ['#TerceiroSetor', 'osc', 'gestão social', 'osc'],
    ];
});

afterEach(fn () => Carbon::setTestNow());

it('desenha cada tipo de arte em JPEG 1080x1350 e o carrossel com capa, passos e final', function () {
    $art = new SocialArtService();
    $jpgs = $art->render('carrossel', [
        'categoria' => 'Prestação de contas', 'titulo' => 'Prestação de contas sem correria', 'subtitulo' => 'Do recibo ao relatório.',
        'passos' => [['titulo' => 'Guarde os comprovantes', 'texto' => 'No mesmo dia.', 'vivensi' => 'Anexe no lançamento.'], ['titulo' => 'Separe por projeto', 'texto' => 'Cada termo tem o seu plano.', 'vivensi' => '']],
        'final' => ['titulo' => 'Sua organização em dia', 'itens' => ['Financeiro'], 'botao' => 'Conheça no link da bio'],
    ]);
    expect($jpgs)->toHaveCount(4);

    foreach (['dica' => $this->dica, 'frase' => ['frase' => 'Planejar é cuidar.'], 'data' => ['dia' => '5', 'mes' => 'dezembro', 'nome' => 'Dia Internacional do Voluntário', 'texto' => 'Obrigado!', 'icone' => 'pessoas']] as $t => $d) {
        $jpgs[] = $art->render($t, $d)[0];
    }
    foreach ($jpgs as $jpg) {
        $info = getimagesizefromstring($jpg);
        expect($info[0])->toBe(1080)->and($info[1])->toBe(1350)->and($info['mime'])->toBe('image/jpeg');
    }
});

it('calcula o Dia de Doar e lista as datas do período', function () {
    expect(SocialDates::diaDeDoar(2026)->toDateString())->toBe('2026-12-01')
        ->and(SocialDates::diaDeDoar(2027)->toDateString())->toBe('2027-11-30');
    $d = SocialDates::between(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-10'));
    expect(array_keys($d))->toBe(['2026-12-01', '2026-12-03', '2026-12-05', '2026-12-10'])
        ->and($d['2026-12-05']['nome'])->toBe('Dia Internacional do Voluntário');
});

it('a pauta usa os horários da semana e põe a data comemorativa no horário do dia', function () {
    ($this->cfg)();
    $slots = app(SocialAutoPlanner::class)->upcomingSlots(SocialAutoConfig::get(), now());
    // terça 01/12 (Dia de Doar, sem horário → 09:00), qua 02 dica, qui 03 data, sex 04 frase, sáb 05 data, seg 07 carrossel, qua 09 dica... até 08/12
    expect(array_keys($slots))->toBe(['2026-12-01 09:00', '2026-12-02 12:00', '2026-12-03 09:00', '2026-12-04 18:00', '2026-12-05 09:00', '2026-12-07 09:00'])
        ->and($slots['2026-12-01 09:00']['type'])->toBe('data')
        ->and($slots['2026-12-07 09:00']['type'])->toBe('carrossel');
});

it('gera em fila só os horários vazios e nunca deixa pronto para publicar', function () {
    Queue::fake();
    ($this->cfg)(['dates' => false]);
    $planner = app(SocialAutoPlanner::class);

    expect($planner->plan())->toBe(3);                    // qua dica, sex frase, seg carrossel
    expect($planner->plan())->toBe(0);                    // já preenchidos
    Queue::assertPushed(GenerateAutoSocialPostJob::class, 3);

    $posts = ScheduledPost::withoutGlobalScopes()->orderBy('scheduled_at')->get();
    expect($posts->pluck('status')->unique()->all())->toBe(['generating'])
        ->and($posts->pluck('origin')->unique()->all())->toBe(['auto'])
        ->and($posts->first()->platform)->toBe('both')
        ->and($posts->first()->ai_meta['theme'])->toBeIn(array_keys(SocialPostGeneratorService::PILLARS));

    ($this->cfg)(['enabled' => false]);
    expect($planner->plan())->toBe(0);
});

it('sem conta Meta conectada a pauta avisa em vez de criar posts', function () {
    Queue::fake();
    $this->account->update(['is_active' => false]);
    ($this->cfg)();
    expect(fn () => app(SocialAutoPlanner::class)->plan())->toThrow(RuntimeException::class, 'Nenhuma conta');
    Queue::assertNothingPushed();
});

it('o job escreve, revisa, desenha e deixa o post aguardando aprovação', function () {
    ($this->cfg)();
    Queue::fake();
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay()->setTime(12, 0));
    ($this->ai)($this->dica, array_merge($this->dica, ['titulo' => '5 passos para planejar o ano', 'conferir' => ['Confira as datas']]));

    (new GenerateAutoSocialPostJob($post->id))->handle(app(SocialPostGeneratorService::class), app(\App\Services\Social\SocialArtStore::class));
    $post->refresh();

    expect($post->status)->toBe('pending_approval')
        ->and($post->ai_meta['art']['titulo'])->toBe('5 passos para planejar o ano')
        ->and($post->ai_meta['conferir'])->toBe(['Confira as datas'])
        ->and($post->caption)->toStartWith('Janeiro chega rápido.')
        ->and($post->caption)->not->toContain('#planejamento')
        ->and($post->caption)->toEndWith('#terceirosetor #osc #gestaosocial')
        ->and($post->caption)->not->toContain("\n\n\n")
        ->and($post->mediaList())->toHaveCount(1);
    Storage::disk('public')->assertExists($post->ai_meta['files'][0]);
});

it('se a revisão vier quebrada, fica a primeira versão e pede conferência', function () {
    ($this->cfg)();
    Queue::fake();
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay());
    ($this->ai)($this->dica, null);

    (new GenerateAutoSocialPostJob($post->id))->handle(app(SocialPostGeneratorService::class), app(\App\Services\Social\SocialArtStore::class));
    $post->refresh();
    expect($post->status)->toBe('pending_approval')
        ->and($post->ai_meta['art']['titulo'])->toBe('5 passos para planejar 2027')
        ->and($post->ai_meta['conferir'][0])->toContain('revisão automática falhou');
});

it('quando a IA falha o post fica com erro de geração, sem publicar', function () {
    ($this->cfg)();
    Queue::fake();
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay());
    (new GenerateAutoSocialPostJob($post->id))->failed(new RuntimeException('IA fora do ar'));
    expect($post->fresh()->status)->toBe('gen_error')->and($post->fresh()->error_message)->toContain('IA fora do ar');
});

it('a tela aprova, desfaz, gera outra versão e descarta', function () {
    ($this->cfg)();
    Queue::fake();
    session(['2fa_verified' => true]);
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDays(2));
    Storage::disk('public')->put('tenants/' . $this->tenant->id . '/social-auto/x.jpg', 'jpg');
    $post->update(['status' => 'pending_approval', 'caption' => 'Legenda', 'ai_meta' => $post->ai_meta + ['files' => ['tenants/' . $this->tenant->id . '/social-auto/x.jpg']],
        'media_items' => [['url' => 'https://x/1.jpg', 'type' => 'image']], 'media_url' => 'https://x/1.jpg']);

    $this->actingAs($this->admin)->get('/admin/redes-automaticas')->assertOk()
        ->assertSee('Aguardando aprovação')->assertSee('Aprovar e agendar')->assertSee('@vivensi.app');

    $when = now()->addDays(3)->setTime(10, 30)->format('Y-m-d\TH:i');
    $this->actingAs($this->admin)->post("/admin/redes-automaticas/{$post->id}/aprovar", ['caption' => "Nova legenda\r\n#osc", 'scheduled_at' => $when])->assertRedirect();
    $post->refresh();
    expect($post->status)->toBe('scheduled')->and($post->caption)->toBe("Nova legenda\n#osc")
        ->and($post->approved_by)->toBe($this->admin->id)->and($post->scheduled_at->format('Y-m-d H:i'))->toBe(now()->addDays(3)->format('Y-m-d') . ' 10:30');

    $this->actingAs($this->admin)->post("/admin/redes-automaticas/{$post->id}/desaprovar")->assertRedirect();
    expect($post->fresh()->status)->toBe('pending_approval');

    $this->actingAs($this->admin)->post("/admin/redes-automaticas/{$post->id}/nova-versao")->assertRedirect();
    expect($post->fresh()->status)->toBe('generating');
    Queue::assertPushed(GenerateAutoSocialPostJob::class, 2);

    $post->update(['status' => 'pending_approval']);
    $this->actingAs($this->admin)->post("/admin/redes-automaticas/{$post->id}/descartar")->assertRedirect();
    expect($post->fresh()->status)->toBe('discarded');
    Storage::disk('public')->assertMissing('tenants/' . $this->tenant->id . '/social-auto/x.jpg');

});

it('não aprova com data no passado e só o super admin entra na tela', function () {
    ($this->cfg)();
    Queue::fake();
    session(['2fa_verified' => true]);
    $post = app(SocialAutoPlanner::class)->createOne('frase', now()->addDay());
    $post->update(['status' => 'pending_approval', 'caption' => 'x']);

    $this->actingAs($this->admin)->post("/admin/redes-automaticas/{$post->id}/aprovar", ['caption' => 'x', 'scheduled_at' => now()->subHour()->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors('scheduled_at');
    expect($post->fresh()->status)->toBe('pending_approval');

    $other = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo']);
    $this->actingAs($other)->get('/admin/redes-automaticas')->assertStatus(403);
});

it('posts não aprovados ficam fora da lista geral e aparecem roxos no calendário', function () {
    ($this->cfg)();
    Queue::fake();
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay());
    $post->update(['status' => 'pending_approval', 'caption' => 'Post automático esperando']);
    session(['2fa_verified' => true]);

    $this->actingAs($this->admin)->get('/social/posts')->assertOk()->assertDontSee('Post automático esperando');
    $cal = $this->actingAs($this->admin)->getJson('/social/posts/calendar')->assertOk()->json();
    $ev = collect($cal)->firstWhere('id', $post->id);
    expect($ev['color'])->toBe('#a855f7')->and($ev['extendedProps']['edit_url'])->toContain('/admin/redes-automaticas#post-' . $post->id);
});

it('carrossel no Facebook sobe todas as imagens no mesmo post', function () {
    Http::fake([
        '*/photos' => Http::sequence()->push(['id' => 'f1'])->push(['id' => 'f2'])->push(['id' => 'f3']),
        '*/feed'   => Http::response(['id' => 'pg1_999']),
    ]);
    $post = ScheduledPost::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id, 'social_account_id' => $this->account->id, 'user_id' => $this->admin->id,
        'platform' => 'facebook', 'format' => 'feed', 'caption' => 'Carrossel', 'media_type' => 'image',
        'media_url' => 'https://cdn.test/1.jpg', 'scheduled_at' => now(), 'status' => 'scheduled',
        'media_items' => [['url' => 'https://cdn.test/1.jpg', 'type' => 'image'], ['url' => 'https://cdn.test/2.jpg', 'type' => 'image'], ['url' => 'https://cdn.test/3.jpg', 'type' => 'image']],
    ]);

    expect(app(MetaSocialPublisherService::class)->publish($post))->toBeTrue();
    Http::assertSentCount(4);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/feed') && json_decode($r['attached_media'], true) === [['media_fbid' => 'f1'], ['media_fbid' => 'f2'], ['media_fbid' => 'f3']]);
    expect($post->fresh()->status)->toBe('published');
});

it('o botão Ligar/Desligar funciona sem precisar salvar a configuração antes', function () {
    Queue::fake();
    session(['2fa_verified' => true]);
    expect(SocialAutoConfig::get()['enabled'])->toBeFalse();

    $this->actingAs($this->admin)->post('/admin/redes-automaticas/pauta')->assertSessionHas('error', fn ($m) => str_contains($m, 'Ligar posts automáticos'));

    $this->actingAs($this->admin)->post('/admin/redes-automaticas/ligar', ['enabled' => 1])->assertSessionHas('success');
    Cache::flush();
    $cfg = SocialAutoConfig::get();
    expect($cfg['enabled'])->toBeTrue()->and($cfg['tenant_id'])->toBe($this->tenant->id)->and($cfg['user_id'])->toBe($this->admin->id);

    $this->actingAs($this->admin)->get('/admin/redes-automaticas')->assertSee('Posts automáticos ligados')->assertSee('Desligar');
    $this->actingAs($this->admin)->post('/admin/redes-automaticas/pauta')->assertSessionHas('success');
    Queue::assertPushed(GenerateAutoSocialPostJob::class);

    // salvar a configuração não desliga
    $this->actingAs($this->admin)->post('/admin/redes-automaticas/config', ['platform' => 'both', 'horizon' => 7, 'slots' => [['dow' => 2, 'time' => '10:00', 'type' => 'dica']]]);
    Cache::flush();
    expect(SocialAutoConfig::get()['enabled'])->toBeTrue()->and(SocialAutoConfig::get()['slots'])->toHaveCount(1);

    $this->actingAs($this->admin)->post('/admin/redes-automaticas/ligar', ['enabled' => 0]);
    Cache::flush();
    expect(SocialAutoConfig::get()['enabled'])->toBeFalse();
});

it('"Gerar um post" funciona mesmo antes de salvar a configuração', function () {
    Queue::fake();
    session(['2fa_verified' => true]);
    $this->actingAs($this->admin)->post('/admin/redes-automaticas/avulso', [
        'type' => 'carrossel', 'tema' => 'assembleia anual', 'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
    ])->assertSessionHas('success');
    $post = ScheduledPost::withoutGlobalScopes()->where('origin', 'auto')->first();
    expect($post->status)->toBe('generating')->and($post->ai_meta['theme_label'])->toBe('assembleia anual')
        ->and($post->tenant_id)->toBe($this->tenant->id);
    Queue::assertPushed(GenerateAutoSocialPostJob::class, 1);
});

it('a geração vai para a fila "ai" (a "default" interrompe tarefa longa)', function () {
    Queue::fake();
    ($this->cfg)();
    app(SocialAutoPlanner::class)->createOne('dica', now()->addDay());
    Queue::assertPushedOn('ai', GenerateAutoSocialPostJob::class);
    expect((new GenerateAutoSocialPostJob(1))->timeout)->toBeLessThan(300);

    \App\Jobs\GenerateBlogPostJob::dispatch(1, 'tema');
    Queue::assertPushedOn('ai', \App\Jobs\GenerateBlogPostJob::class);
});

it('ia:destravar libera post parado em "gerando" e não mexe no que acabou de começar', function () {
    Queue::fake();
    ($this->cfg)();
    $velho = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay());
    $novo = app(SocialAutoPlanner::class)->createOne('frase', now()->addDays(2));
    ScheduledPost::withoutGlobalScopes()->whereKey($velho->id)->update(['updated_at' => now()->subMinutes(20)]);
    $blogVelho = \App\Models\Post::create(['title' => 'A', 'slug' => 'a', 'content' => '', 'is_published' => false, 'ai_status' => 'gerando']);
    \App\Models\Post::whereKey($blogVelho->id)->update(['updated_at' => now()->subMinutes(30)]);
    $blogNovo = \App\Models\Post::create(['title' => 'B', 'slug' => 'b', 'content' => '', 'is_published' => false, 'ai_status' => 'gerando']);

    $this->artisan('ia:destravar')->assertSuccessful();

    expect($velho->fresh()->status)->toBe('gen_error')->and($velho->fresh()->error_message)->toContain('Tentar de novo')
        ->and($novo->fresh()->status)->toBe('generating')
        ->and($blogVelho->fresh()->ai_status)->toBe('erro')
        ->and($blogNovo->fresh()->ai_status)->toBe('gerando');
});

it('publicar: reserva o post, não publica duas vezes e não repete a rede que já recebeu', function () {
    $mk = fn () => ScheduledPost::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id, 'social_account_id' => $this->account->id, 'user_id' => $this->admin->id,
        'platform' => 'both', 'format' => 'feed', 'caption' => 'Oi', 'media_type' => 'image',
        'media_url' => 'https://cdn.test/1.jpg', 'scheduled_at' => now()->subMinute(), 'status' => 'scheduled',
    ]);

    // Facebook sai, Instagram falha → falhou, mas guarda o id do Facebook
    Http::fake([
        '*/photos'            => Http::response(['id' => 'f1']),
        '*/feed'              => Http::response(['id' => 'pg1_1']),
        '*/ig1/media'         => Http::sequence()->push(['error' => ['message' => 'falhou', 'code' => 9004]], 400)->push(['id' => 'c1']),
        '*/ig1/media_publish' => Http::response(['id' => 'ig_9']),
        'graph.facebook.com/*/c1*' => Http::response(['status_code' => 'FINISHED']),
    ]);
    $post = $mk();
    (new \App\Jobs\PublishScheduledPostJob($post->id))->handle(app(MetaSocialPublisherService::class));
    $post->refresh();
    expect($post->status)->toBe('failed')->and($post->facebook_post_id)->toBe('pg1_1');

    // job repetido para um post que já não está "scheduled" não faz nada
    $sent = count(Http::recorded());
    (new \App\Jobs\PublishScheduledPostJob($post->id))->handle(app(MetaSocialPublisherService::class));
    expect(count(Http::recorded()))->toBe($sent);

    // nova tentativa: só o Instagram
    $post->update(['status' => 'scheduled']);
    (new \App\Jobs\PublishScheduledPostJob($post->id))->handle(app(MetaSocialPublisherService::class));
    $post->refresh();
    expect($post->status)->toBe('published')->and($post->error_message)->toBeNull()->and($post->instagram_post_id)->toBe('ig_9');
    $after = collect(Http::recorded())->slice($sent)->map(fn ($pair) => $pair[0]->url());
    expect($after->filter(fn ($u) => str_contains($u, '/photos') || str_contains($u, '/feed'))->all())->toBe([]);
});

it('publicação interrompida vira falha com aviso e pode tentar de novo pela tela', function () {
    Queue::fake();
    session(['2fa_verified' => true]);
    ($this->cfg)();
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay());
    $post->update(['status' => 'publishing', 'facebook_post_id' => 'pg1_7']);
    ScheduledPost::withoutGlobalScopes()->whereKey($post->id)->update(['updated_at' => now()->subMinutes(20)]);

    $this->artisan('ia:destravar')->assertSuccessful();
    expect($post->fresh()->status)->toBe('failed')->and($post->fresh()->error_message)->toContain('Confira');

    (new \App\Jobs\PublishScheduledPostJob($post->id))->failed(new RuntimeException('x')); // não mexe em quem não está "publishing"
    expect($post->fresh()->status)->toBe('failed');

    $this->actingAs($this->admin)->post("/admin/redes-automaticas/{$post->id}/publicar-de-novo")
        ->assertSessionHas('success', fn ($m) => str_contains($m, 'Já saiu no Facebook'));
    expect($post->fresh()->status)->toBe('scheduled')->and($post->fresh()->facebook_post_id)->toBe('pg1_7');
});

it('desenha os 3 visuais e "Trocar visual" redesenha sem chamar a IA', function () {
    $art = new SocialArtService();
    foreach (array_keys(SocialArtService::STYLES) as $v) {
        $jpg = $art->render('dica', $this->dica, $v)[0];
        expect(getimagesizefromstring($jpg)[0])->toBe(1080);
    }
    // cores diferentes de verdade (pixel do fundo)
    $px = fn ($v) => imagecolorat(imagecreatefromstring($art->render('frase', ['frase' => 'Teste.'], $v)[0]), 5, 600);
    expect(count(array_unique([$px('azul'), $px('claro'), $px('indigo')])))->toBe(3);

    Queue::fake();
    ($this->cfg)(['visual' => 'claro']);
    session(['2fa_verified' => true]);
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay());
    expect($post->ai_meta['visual'])->toBe('claro');

    // simula o post já gerado
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class)); // não pode ser chamado
    $store = app(\App\Services\Social\SocialArtStore::class);
    $out = $store->store($post, 'dica', ['categoria' => 'X', 'titulo' => 'Título', 'subtitulo' => '', 'itens' => ['a', 'b']], 'claro');
    $post->update(['status' => 'pending_approval', 'caption' => 'L', 'media_items' => $out['items'], 'media_url' => $out['items'][0]['url'],
        'ai_meta' => $post->ai_meta + ['art' => ['categoria' => 'X', 'titulo' => 'Título', 'subtitulo' => '', 'itens' => ['a', 'b']], 'files' => $out['files']]]);
    $old = $out['files'][0];

    $this->actingAs($this->admin)->post("/admin/redes-automaticas/{$post->id}/visual", ['visual' => 'indigo', 'caption' => 'Legenda nova'])->assertRedirect();
    $post->refresh();
    expect($post->ai_meta['visual'])->toBe('indigo')->and($post->caption)->toBe('Legenda nova')->and($post->status)->toBe('pending_approval');
    Storage::disk('public')->assertMissing($old);
    Storage::disk('public')->assertExists($post->ai_meta['files'][0]);
});

it('"alternar" gira o visual a cada post', function () {
    Queue::fake();
    ($this->cfg)(['visual' => 'alternar']);
    $p = app(SocialAutoPlanner::class);
    $v = collect(range(1, 4))->map(fn ($i) => $p->createOne('frase', now()->addDays($i))->ai_meta['visual'])->all();
    expect($v)->toBe(['azul', 'claro', 'indigo', 'azul']);
});

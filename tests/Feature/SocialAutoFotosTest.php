<?php

use App\Jobs\GenerateAutoSocialPostJob;
use App\Models\Project;
use App\Models\ProjectTimelineRecord;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use App\Models\SocialPhoto;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DeepSeekService;
use App\Services\Social\OrgSocialAutoConfig;
use App\Services\Social\SocialArtService;
use App\Services\Social\SocialArtStore;
use App\Services\Social\SocialAutoPlanner;
use App\Services\Social\SocialPhotoLibrary;
use App\Services\Social\SocialPostGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

/*
| Posts automáticos com fotos: artes "Editorial" e "Com foto", post de
| bastidores, banco de fotos da organização (com autorização de imagem,
| arquivo privado e isolado por organização) e "Trocar foto".
*/

uses(RefreshDatabase::class);

function fotoJpeg(int $w = 900, int $h = 700, array $rgb = [40, 120, 200]): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
    imagefilledellipse($im, (int) ($w / 2), (int) ($h / 2), (int) ($w / 3), (int) ($h / 3), imagecolorallocate($im, 250, 220, 120));
    ob_start(); imagejpeg($im, null, 85); $jpg = ob_get_clean();
    imagedestroy($im);
    return $jpg;
}

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 08:00:00');
    SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');
    Cache::flush();
    Storage::fake('public');
    Storage::fake('local');

    $this->tenant = Tenant::factory()->ngo()->create(['subscription_status' => 'active', 'name' => 'Instituto Girassol', 'brand_color' => '#e87722']);
    $this->gestor = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo']);
    $this->colab = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'employee']);
    SocialAccount::create([
        'tenant_id' => $this->tenant->id, 'platform' => 'facebook', 'page_id' => 'pg1', 'page_name' => 'Girassol',
        'access_token' => 'tok', 'instagram_business_id' => 'ig1', 'instagram_username' => 'institutogirassol', 'is_active' => true,
    ]);
    $this->outra = Tenant::factory()->ngo()->create(['subscription_status' => 'active']);
    $this->intruso = User::factory()->create(['tenant_id' => $this->outra->id, 'role' => 'ngo']);

    $this->cfg = fn () => OrgSocialAutoConfig::get($this->tenant->id);
    $this->on = fn (array $over = []) => OrgSocialAutoConfig::save($this->tenant->id, array_merge(['enabled' => true, 'user_id' => $this->gestor->id], $over));
    $this->upload = function (int $n = 1, ?Tenant $t = null) {
        $t ??= $this->tenant;
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = app(SocialPhotoLibrary::class)->store(UploadedFile::fake()->createWithContent("f{$i}.jpg", fotoJpeg(900 + $i, 700, [30 + 40 * $i, 100, 160])), $t->id, $this->gestor->id);
        }
        return $out;
    };
    $this->projectPhoto = function (Project $project, string $title = 'Oficina') {
        $path = "tenants/{$this->tenant->id}/projects/timeline/" . uniqid() . '.jpg';
        Storage::disk('public')->put($path, fotoJpeg(800, 800, [200, 60, 60]));
        return ProjectTimelineRecord::withoutGlobalScopes()->create([
            'project_id' => $project->id, 'tenant_id' => $this->tenant->id, 'title' => $title,
            'type' => 'photo', 'media_path' => $path, 'date' => now()->toDateString(),
        ]);
    };

    $this->ai = function (array $draft) {
        $answers = [json_encode($draft, JSON_UNESCAPED_UNICODE), json_encode($draft, JSON_UNESCAPED_UNICODE)];
        $this->prompts = [];
        $prompts = &$this->prompts;
        app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) use (&$answers, &$prompts) {
            $m->shouldReceive('chat')->times(2)->andReturnUsing(function ($messages) use (&$answers, &$prompts) {
                $prompts[] = $messages[1]['content'];
                return ['choices' => [['message' => ['content' => array_shift($answers)]]]];
            });
        }));
    };
    $this->run = fn (ScheduledPost $p) => (new GenerateAutoSocialPostJob($p->id))->handle(app(SocialPostGeneratorService::class), app(SocialArtStore::class));
    $this->dica = ['categoria' => 'Voluntariado', 'titulo' => '5 jeitos de ajudar sem gastar nada', 'subtitulo' => 'Pequenas atitudes.', 'itens' => ['Doe horas', 'Compartilhe', 'Indique'], 'legenda' => 'Ajude também.', 'hashtags' => ['osc']];
});

it('a paleta editorial tem bom contraste para qualquer cor da organização', function () {
    foreach (['#e87722', '#facc15', '#1e3a8a', '#16a34a', '#ffffff', '#000000', '#ec4899'] as $hex) {
        $e = SocialArtService::editorialPalette($hex);
        $c = fn ($a, $b) => SocialArtService::contrast($e[$a], $e[$b]);
        expect($c('brand', 'white'))->toBeGreaterThanOrEqual(3.0)      // título grande no branco
            ->and($c('on', 'brand'))->toBeGreaterThanOrEqual(3.0)          // texto do botão
            ->and($c('dark', 'pale'))->toBeGreaterThanOrEqual(7.0)         // texto das etiquetas
            ->and($c('white', 'panel'))->toBeGreaterThanOrEqual(4.5)       // título sob a foto
            ->and($c('panel_soft', 'panel'))->toBeGreaterThanOrEqual(4.5)  // texto sob a foto
            ->and($c('glow', 'shade'))->toBeGreaterThanOrEqual(4.5)        // aspas e traço na frase sobre foto
            ->and($c('grey', 'white'))->toBeGreaterThanOrEqual(4.5);
    }
});

it('desenha os visuais editorial e com foto em todos os tipos e o post de bastidores', function () {
    $art = new SocialArtService();
    $brand = ['nome' => 'Instituto Girassol', 'cor' => '#e87722', 'logo' => null, 'rodape' => '@institutogirassol'];
    $fotos = [fotoJpeg(), fotoJpeg(1200, 800, [200, 80, 40])];
    $dados = [
        'carrossel' => ['categoria' => 'Gestão', 'titulo' => 'O poder de uma boa prestação de contas', 'subtitulo' => 'Como fazer.',
            'passos' => [['titulo' => 'Registre', 'texto' => 'Anote tudo no dia.', 'destaque' => 'Lista no celular'], ['titulo' => 'Mostre', 'texto' => 'Conte os resultados.', 'destaque' => '']],
            'final' => ['titulo' => 'Faça parte', 'itens' => ['Doe', 'Ajude'], 'botao' => 'Link da bio']],
        'dica'    => ['categoria' => 'Dica', 'titulo' => 'Três jeitos de ajudar', 'subtitulo' => 'Simples.', 'itens' => ['Doe', 'Compartilhe', 'Indique']],
        'frase'   => ['categoria' => 'Para refletir', 'frase' => 'Ninguém come sozinho quando a gente cozinha junto.', 'autor' => 'Equipe'],
        'data'    => ['categoria' => 'Data', 'dia' => '5', 'mes' => 'dezembro', 'nome' => 'Dia do Voluntário', 'texto' => 'Obrigado.', 'icone' => 'coracao'],
        'numeros' => ['categoria' => 'Resultados de novembro', 'titulo' => 'Novembro', 'itens' => [['valor' => '1.240', 'rotulo' => 'atendimentos'], ['valor' => '86', 'rotulo' => 'pessoas']], 'texto' => 'Obrigado.'],
    ];
    foreach (['editorial', 'foto'] as $visual) {
        foreach ($dados as $type => $d) {
            $imgs = $art->render($type, $d, $visual, $brand, $fotos);
            expect($imgs)->toHaveCount($type === 'carrossel' ? 4 : 1);
            foreach ($imgs as $jpg) {
                $info = getimagesizefromstring($jpg);
                expect($info[0])->toBe(1080)->and($info[1])->toBe(1350)->and($info['mime'])->toBe('image/jpeg');
            }
        }
    }
    // editorial: fundo branco; com foto: o alto da capa é a foto (azul), não o fundo
    $ed = imagecreatefromstring($art->render('dica', $dados['dica'], 'editorial', $brand, $fotos)[0]);
    expect(imagecolorsforindex($ed, imagecolorat($ed, 1000, 600))['red'])->toBeGreaterThan(240);
    $ft = imagecreatefromstring($art->render('dica', $dados['dica'], 'foto', $brand, [fotoJpeg(900, 700, [40, 120, 200])])[0]);
    $px = imagecolorsforindex($ft, imagecolorat($ft, 1040, 300));
    expect($px['blue'])->toBeGreaterThan($px['red'] + 60);

    expect($art->render('bastidores', ['categoria' => 'Bastidores', 'titulo' => 'Quem faz acontecer', 'subtitulo' => 'O dia a dia.'], 'marca', $brand, $fotos))->toHaveCount(1)
        ->and($art->render('bastidores', ['titulo' => 'Uma foto só'], 'marca', $brand, [$fotos[0]]))->toHaveCount(1);
    // sem foto: o visual "foto" vira o da marca; bastidores não sai
    expect($art->render('dica', $dados['dica'], 'foto', $brand, []))->toHaveCount(1);
    expect(fn () => $art->render('bastidores', ['titulo' => 'x'], 'marca', $brand, []))->toThrow(RuntimeException::class, 'pelo menos uma foto');
});

it('o banco de fotos exige autorização de imagem e guarda em arquivo privado', function () {
    $foto = fn ($n = 'a.jpg') => UploadedFile::fake()->createWithContent($n, fotoJpeg());

    $this->actingAs($this->gestor)->post(route('social.auto.photos.upload'), ['fotos' => [$foto()]])
        ->assertSessionHasErrors('consent');
    expect(SocialPhoto::withoutGlobalScopes()->count())->toBe(0);

    $this->actingAs($this->gestor)->post(route('social.auto.photos.upload'), ['fotos' => [$foto(), $foto('b.jpg')], 'consent' => 1])
        ->assertRedirect(route('social.auto.index') . '#fotos')->assertSessionHas('success');
    $fotos = SocialPhoto::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->get();
    expect($fotos)->toHaveCount(2)
        ->and($fotos[0]->consent_by)->toBe($this->gestor->id)->and($fotos[0]->consent_at)->not->toBeNull()
        ->and($fotos[0]->toArray())->not->toHaveKey('path');
    Storage::disk('local')->assertExists($fotos[0]->path);
    Storage::disk('local')->assertExists(SocialPhotoLibrary::thumbPath($fotos[0]->path));
    expect(Storage::disk('public')->allFiles())->toBe([]); // nada fica público

    // arquivo que não é imagem (só o nome .jpg) não entra
    $this->actingAs($this->gestor)->post(route('social.auto.photos.upload'), ['fotos' => [UploadedFile::fake()->createWithContent('x.jpg', 'não sou foto')], 'consent' => 1])
        ->assertRedirect();
    expect(session()->has('errors') || str_contains((string) session('error'), 'JPG, PNG ou WEBP'))->toBeTrue();
    expect(SocialPhoto::withoutGlobalScopes()->count())->toBe(2);

    $this->actingAs($this->gestor)->get(route('social.auto.photos.show', ['photo' => $fotos[0]->id, 't' => 1]))
        ->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->actingAs($this->gestor)->get(route('social.auto.index'))->assertOk()
        ->assertSee('Banco de fotos')->assertSee('autorização de uso de imagem', false)
        ->assertSee(route('social.auto.photos.show', ['photo' => $fotos[0]->id, 't' => 1]), false);

    $this->actingAs($this->gestor)->post(route('social.auto.photos.delete', $fotos[1]->id))->assertRedirect();
    expect(SocialPhoto::withoutGlobalScopes()->count())->toBe(1);
    Storage::disk('local')->assertMissing($fotos[1]->path);
});

it('cada organização só vê e usa as próprias fotos; colaborador não entra', function () {
    [$minha] = ($this->upload)(1);
    [$dela] = ($this->upload)(1, $this->outra);

    $this->actingAs($this->intruso)->get(route('social.auto.photos.show', $minha->id))->assertNotFound();
    $this->actingAs($this->intruso)->post(route('social.auto.photos.delete', $minha->id))->assertNotFound();
    $this->actingAs($this->colab)->get(route('social.auto.photos.show', $minha->id))->assertForbidden();
    $this->actingAs($this->colab)->post(route('social.auto.photos.upload'), ['fotos' => [UploadedFile::fake()->createWithContent('a.jpg', fotoJpeg())], 'consent' => 1])->assertForbidden();

    $lib = app(SocialPhotoLibrary::class);
    $cfg = ($this->cfg)();
    expect(array_column($lib->all($this->tenant->id, $cfg), 'key'))->toBe(['up:' . $minha->id])
        ->and($lib->bytes($this->tenant->id, 'up:' . $dela->id, $cfg))->toBeNull()
        ->and($lib->bytes($this->tenant->id, 'up:' . $minha->id, $cfg))->not->toBeNull();
});

it('fotos dos projetos só entram com a opção ligada e a autorização confirmada', function () {
    $proj = Project::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'name' => 'Cozinha Solidária', 'status' => 'active', 'budget' => 0]);
    $rec = ($this->projectPhoto)($proj);
    $lib = app(SocialPhotoLibrary::class);
    expect($lib->all($this->tenant->id, ($this->cfg)()))->toBe([]);

    $this->actingAs($this->gestor)->post(route('social.auto.photos.projects'), ['project_photos' => 1])->assertSessionHasErrors('consent');
    expect(($this->cfg)()['project_photos'])->toBeFalse();
    $this->actingAs($this->gestor)->post(route('social.auto.photos.projects'), ['project_photos' => 1, 'consent' => 1])->assertSessionHas('success');
    expect(($this->cfg)()['project_photos'])->toBeTrue();

    $all = $lib->all($this->tenant->id, ($this->cfg)());
    expect(array_column($all, 'key'))->toBe(['pj:' . $rec->id])->and($all[0]['label'])->toContain('Cozinha Solidária')
        ->and($lib->bytes($this->tenant->id, 'pj:' . $rec->id, ($this->cfg)()))->not->toBeNull();

    // salvar a configuração da pauta não desliga a opção
    $this->actingAs($this->gestor)->post(route('social.auto.config'), ['platform' => 'both', 'horizon' => 7, 'slots' => [['dow' => 2, 'time' => '10:00', 'type' => 'bastidores']]])->assertSessionHasNoErrors();
    expect(($this->cfg)()['project_photos'])->toBeTrue()->and(($this->cfg)()['slots'][0]['type'])->toBe('bastidores');

    $this->actingAs($this->gestor)->post(route('social.auto.photos.projects'), ['project_photos' => 0])->assertSessionHas('success');
    expect($lib->bytes($this->tenant->id, 'pj:' . $rec->id, ($this->cfg)()))->toBeNull();
});

it('a escolha prefere fotos do projeto do post e as menos usadas', function () {
    ($this->on)(['project_photos' => true]);
    $proj = Project::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'name' => 'Horta', 'status' => 'active', 'budget' => 0]);
    [$a, $b] = ($this->upload)(2);
    $rec = ($this->projectPhoto)($proj);
    $lib = app(SocialPhotoLibrary::class);

    expect($lib->pick($this->tenant->id, ($this->cfg)(), 1, $proj->id))->toBe(['pj:' . $rec->id]);
    $lib->markUsed($this->tenant->id, ['up:' . $b->id]);
    expect($lib->pick($this->tenant->id, ($this->cfg)(), 1))->toBe(['up:' . $a->id])
        ->and($b->fresh()->use_count)->toBe(1);
});

it('o post com foto escolhe a foto, guarda qual usou e sem fotos sai na cor da organização', function () {
    ($this->on)(['visual' => 'foto']);
    $planner = app(SocialAutoPlanner::class);

    Queue::fake();
    $sem = $planner->createOne('dica', now()->addDay(), 'Bazar', 'foto', ($this->cfg)());
    ($this->ai)($this->dica);
    ($this->run)($sem);
    $sem->refresh();
    expect($sem->status)->toBe('pending_approval')->and($sem->ai_meta['visual'])->toBe('marca')->and($sem->ai_meta['photos'])->toBe([]);

    [$foto] = ($this->upload)(1);
    $com = $planner->createOne('dica', now()->addDays(2), 'Bazar', 'foto', ($this->cfg)());
    ($this->ai)($this->dica);
    ($this->run)($com);
    $com->refresh();
    expect($com->ai_meta['visual'])->toBe('foto')->and($com->ai_meta['photos'])->toBe(['up:' . $foto->id])
        ->and($foto->fresh()->use_count)->toBe(1);
    Storage::disk('public')->assertExists($com->ai_meta['files'][0]);
});

it('"Trocar foto" redesenha com outra foto sem chamar a IA e só com fotos da organização', function () {
    Queue::fake();
    ($this->on)();
    [$f1, $f2] = ($this->upload)(2);
    [$dela] = ($this->upload)(1, $this->outra);
    $post = app(SocialAutoPlanner::class)->createOne('dica', now()->addDay(), 'Bazar', 'foto', ($this->cfg)());
    $post->update(['status' => 'pending_approval', 'caption' => 'Legenda', 'ai_meta' => array_merge($post->ai_meta, [
        'art' => array_diff_key($this->dica, ['legenda' => 1, 'hashtags' => 1]), 'photos' => ['up:' . $f1->id],
    ])]);
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, fn (MockInterface $m) => $m->shouldNotReceive('chat')));

    $this->actingAs($this->gestor)->post(route('social.auto.photo', $post->id), ['photo' => 'outra', 'caption' => 'Legenda editada'])
        ->assertRedirect(route('social.auto.index') . '#post-' . $post->id)->assertSessionHas('success');
    $post->refresh();
    expect($post->ai_meta['photos'])->toBe(['up:' . $f2->id])->and($post->caption)->toBe('Legenda editada');
    Storage::disk('public')->assertExists($post->ai_meta['files'][0]);

    $this->actingAs($this->gestor)->post(route('social.auto.photo', $post->id), ['photo' => 'up:' . $f1->id])->assertSessionHas('success');
    expect($post->fresh()->ai_meta['photos'])->toBe(['up:' . $f1->id]);

    $this->actingAs($this->gestor)->post(route('social.auto.photo', $post->id), ['photo' => 'up:' . $dela->id])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'não está mais no banco'));
    $this->actingAs($this->gestor)->post(route('social.auto.photo', $post->id), ['photo' => '../../x'])->assertSessionHasErrors('photo');
    $this->actingAs($this->intruso)->post(route('social.auto.photo', $post->id), ['photo' => 'outra'])->assertNotFound();

    // arte sem foto: pede para trocar o visual
    $post->update(['ai_meta' => array_merge($post->fresh()->ai_meta, ['visual' => 'editorial'])]);
    $this->actingAs($this->gestor)->post(route('social.auto.photo', $post->id), ['photo' => 'outra'])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'não usa foto'));

    // trocar o visual para "editorial" e "Com foto" funciona pelo botão de visual
    $this->actingAs($this->gestor)->post(route('social.auto.restyle', $post->id), ['visual' => 'foto'])->assertSessionHas('success');
    expect($post->fresh()->ai_meta['visual'])->toBe('foto');
});

it('bastidores: só com fotos no avulso; na pauta sem fotos vira dica; a IA não descreve as fotos', function () {
    Queue::fake();
    ($this->on)();
    $this->actingAs($this->gestor)->post(route('social.auto.create'), ['type' => 'bastidores', 'scheduled_at' => now()->addDay()->format('Y-m-d H:i')])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'Banco de fotos'));

    $planner = app(SocialAutoPlanner::class);
    $acc = SocialAccount::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->first();
    $semFoto = $planner->create(($this->cfg)(), $acc, 'bastidores', now()->addDays(2), 'slot-1');
    expect($semFoto->ai_meta['type'])->toBe('dica');

    ($this->upload)(2);
    $this->actingAs($this->gestor)->post(route('social.auto.create'), ['type' => 'bastidores', 'scheduled_at' => now()->addDays(3)->format('Y-m-d H:i')])
        ->assertSessionHas('success');
    $post = ScheduledPost::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->latest('id')->first();
    expect($post->ai_meta['type'])->toBe('bastidores');

    ($this->ai)(['categoria' => 'Bastidores', 'titulo' => 'Quem faz acontecer', 'subtitulo' => 'O cuidado de cada dia.', 'legenda' => 'Obrigado, equipe!', 'hashtags' => ['osc']]);
    ($this->run)($post);
    $post->refresh();
    expect($post->status)->toBe('pending_approval')->and($post->ai_meta['photos'])->toHaveCount(2)
        ->and($post->ai_meta['art']['titulo'])->toBe('Quem faz acontecer')
        ->and($this->prompts[0])->toContain('você NÃO as vê')
        ->and($this->prompts[1])->toContain('a IA não vê as fotos');

    // fora das organizações (tela da Vivensi) o tipo não existe
    expect(fn () => app(SocialPostGeneratorService::class)->generate('bastidores', ['tema' => 'x']))->toThrow(RuntimeException::class, 'só para as organizações');
});

it('"alternar" inclui os visuais novos e pula o com foto quando não há fotos', function () {
    Queue::fake();
    ($this->on)(['visual' => 'alternar']);
    $planner = app(SocialAutoPlanner::class);
    // cada post "criado no mês passado", para não bater no limite de 3 por semana
    $make = function (string $tema, int $i) use ($planner) {
        $p = $planner->createOne('dica', now()->addDays($i), $tema, null, ($this->cfg)());
        ScheduledPost::withoutGlobalScopes()->whereKey($p->id)->update(['created_at' => now()->subMonth()]);
        return $p->ai_meta['visual'];
    };
    $seen = [];
    for ($i = 1; $i <= 4; $i++) $seen[] = $make('Bazar ' . $i, $i);
    expect($seen)->toBe(['marca', 'marca_clara', 'editorial', 'marca']);

    ($this->upload)(1);
    ScheduledPost::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->delete();
    $seen = [];
    for ($i = 1; $i <= 4; $i++) $seen[] = $make('Feira ' . $i, $i);
    expect($seen)->toBe(['marca', 'marca_clara', 'editorial', 'foto']);
});

it('Posts com IA: um item no menu e o antigo Social AI Hub vira uma aba, com o histórico', function () {
    $this->actingAs($this->gestor)->get(route('social.auto.index'))->assertOk()
        ->assertSee('Posts com IA')->assertDontSee('Social AI Hub</a>', false)
        ->assertSee('Criar com imagem de IA')->assertSee(route('social-ai.index'), false);
    $this->actingAs($this->gestor)->get(route('social-ai.index'))->assertOk()
        ->assertSee('Criar com imagem de IA')->assertSee(route('social.auto.index'), false);
    // colaborador não vê nenhuma das duas
    $this->actingAs($this->colab)->get(route('social-ai.index'))->assertForbidden();
});

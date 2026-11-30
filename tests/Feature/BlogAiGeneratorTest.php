<?php

use App\Jobs\GenerateBlogPostJob;
use App\Models\Post;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Blog\BlogCoverService;
use App\Services\Blog\BlogPostGeneratorService;
use App\Services\DeepSeekService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    SystemSetting::setValue('deepseek_api_key', 'sk-test-blog', 'api');
    Cache::flush();
    Storage::fake('public');
});

function makeSuperAdminForBlog(): User
{
    $tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    $u = User::factory()->create([
        'tenant_id'               => $tenant->id,
        'role'                    => 'super_admin',
        'two_factor_confirmed_at' => now(),
    ]);
    // RequireTwoFactor middleware exige sessao verificada
    session(['2fa_verified' => true]);
    return $u;
}

function makeEmployeeForBlog(): User
{
    $tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    return User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'employee']);
}

function blogPlan(array $over = []): array
{
    return array_merge([
        'publico'          => 'Coordenadores de OSCs pequenas',
        'duvida'           => 'Como cuidar dos dados dos beneficiários',
        'promessa'         => 'Saber o que guardar e por quanto tempo',
        'titulo'           => 'LGPD na sua OSC: o que fazer com os dados dos beneficiários',
        'titulo_capa'      => 'LGPD na sua OSC',
        'subtitulo_capa'   => 'O que guardar, por quanto tempo e com quem',
        'categoria'        => 'LGPD',
        'ilustracao'       => 'escudo',
        'secoes'           => [['titulo' => 'O que a lei pede', 'pontos' => ['consentimento']]],
        'exemplo'          => 'Uma associação de bairro',
        'perguntas'        => ['Preciso de um encarregado?', 'Posso usar WhatsApp?', 'E as fotos?'],
        'afirmacoes_legais'=> ['Lei 13.709/2018'],
        'resumo'           => 'Guia prático de LGPD para organizações sociais.',
        'meta_description' => 'Como sua OSC deve tratar os dados de beneficiários segundo a LGPD.',
        'tags'             => 'LGPD, terceiro setor, dados',
    ], $over);
}

function blogHtml(string $extra = ''): string
{
    $p = str_repeat('<p>Texto de exemplo com instruções concretas para a organização seguir no dia a dia. </p>', 40);
    return "<h2>O que a lei pede</h2>{$p}<h2>Checklist</h2><ul><li>Revisar a ficha</li></ul>{$extra}";
}

/** As três respostas da IA, em ordem: roteiro, texto, revisão. */
function mockBlogAi(?array $plan = null, ?string $draft = null, ?string $review = null, ?callable $spy = null): void
{
    $plan   ??= blogPlan();
    $draft  ??= blogHtml();
    $review ??= $draft . "\n===CONFERIR===\n- Confirmar o artigo 11 da LGPD\n- Confirmar o prazo de guarda";
    $answers = [json_encode($plan, JSON_UNESCAPED_UNICODE), $draft, $review];

    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) use ($answers, $spy) {
        $m->shouldReceive('chat')->times(3)->andReturnUsing(function ($messages, $model) use (&$answers, $spy) {
            if ($spy) $spy($messages, $model);
            return ['choices' => [['message' => ['content' => array_shift($answers)]]]];
        });
    }));
}

// ─── Botão "Gerar com IA" ─────────────────────────────────────────────────────

it('o botão cria o rascunho como "gerando" e manda a IA escrever na fila', function () {
    Queue::fake();
    $admin = makeSuperAdminForBlog();

    $response = $this->actingAs($admin)->post('/admin/blog/ai-draft', ['theme' => 'lgpd-terceiro-setor']);

    $post = Post::first();
    expect($post->ai_status)->toBe('gerando')
        ->and($post->is_published)->toBeFalse()
        ->and($post->cover_meta['theme'])->toBe('lgpd-terceiro-setor');
    Queue::assertPushed(GenerateBlogPostJob::class, fn ($job) => $job->postId === $post->id && $job->theme === 'lgpd-terceiro-setor');
    $response->assertRedirect(route('admin.blog.index'));
});

it('o job escreve o post em 3 etapas com o modelo pro e gera a capa', function () {
    $models = [];
    mockBlogAi(spy: function ($messages, $model) use (&$models) { $models[] = $model; });
    $admin = makeSuperAdminForBlog();

    $this->actingAs($admin)->post('/admin/blog/ai-draft', ['theme' => 'lgpd-terceiro-setor']);

    $post = Post::first();
    expect($models)->toBe(array_fill(0, 3, 'deepseek-v4-pro'))
        ->and($post->ai_status)->toBeNull()
        ->and($post->title)->toBe('LGPD na sua OSC: o que fazer com os dados dos beneficiários')
        ->and($post->slug)->toStartWith('lgpd-na-sua-osc')
        ->and($post->content)->toContain('<h2>Checklist</h2>')
        ->and($post->content)->not->toContain('===CONFERIR===')
        ->and($post->tags)->toBe('lgpd, terceiro setor, dados')
        ->and($post->cover_meta)->toMatchArray(['theme' => 'lgpd-terceiro-setor', 'illustration' => 'escudo', 'category' => 'LGPD'])
        ->and($post->ai_notes)->toContain('artigo 11')
        ->and($post->is_published)->toBeFalse();

    expect($post->image)->toStartWith('/storage/blog/capas/');
    $png = Storage::disk('public')->get(substr($post->image, strlen('/storage/')));
    expect(getimagesizefromstring($png))->toMatchArray([0 => 1200, 1 => 600]);
});

it('tema livre tem prioridade sobre tema curado', function () {
    Queue::fake();
    $admin = makeSuperAdminForBlog();

    $this->actingAs($admin)->post('/admin/blog/ai-draft', [
        'theme'        => 'lgpd-terceiro-setor',
        'custom_theme' => 'Como preparar sua ONG para o edital BNDES',
    ]);

    Queue::assertPushed(GenerateBlogPostJob::class, fn ($job) => $job->theme === 'Como preparar sua ONG para o edital BNDES');
    expect(Post::first()->title)->toContain('BNDES');
});

it('a revisão não pode encurtar demais o texto: fica a versão da etapa 2', function () {
    mockBlogAi(review: "<p>curto</p>\n===CONFERIR===\n- nada a conferir");

    $draft = app(BlogPostGeneratorService::class)->generateDraft('lgpd-terceiro-setor');

    expect($draft['content'])->toContain('<h2>O que a lei pede</h2>')
        ->and($draft['notes'])->toBe([]);
});

it('ilustração desconhecida vira "passos" e o h1 da IA é removido', function () {
    mockBlogAi(plan: blogPlan(['ilustracao' => 'foguete']), draft: '<h1>Título</h1>' . blogHtml());

    $draft = app(BlogPostGeneratorService::class)->generateDraft('lgpd-terceiro-setor');

    expect($draft['cover']['illustration'])->toBe('passos')
        ->and($draft['content'])->not->toContain('<h1>');
});

// ─── Gate e validação ────────────────────────────────────────────────────────

it('employee comum recebe 403 e nao cria post', function () {
    $employee = makeEmployeeForBlog();

    $this->actingAs($employee)->post('/admin/blog/ai-draft', ['theme' => 'lgpd-terceiro-setor'])->assertForbidden();
    expect(Post::count())->toBe(0);
});

it('convidado nao autenticado eh redirecionado pro login', function () {
    $this->post('/admin/blog/ai-draft', ['theme' => 'lgpd-terceiro-setor'])->assertRedirect('/login');
});

it('sem tema volta com erro de validação', function () {
    $admin = makeSuperAdminForBlog();
    $this->actingAs($admin)->post('/admin/blog/ai-draft', [])->assertSessionHasErrors(['theme']);
});

// ─── HTML malicioso é sanitizado ─────────────────────────────────────────────

it('script e iframe no texto da IA são removidos', function () {
    mockBlogAi(review: blogHtml('<script>alert("xss")</script><iframe src="//evil"></iframe>') . "\n===CONFERIR===\n- nada a conferir");
    $admin = makeSuperAdminForBlog();

    $this->actingAs($admin)->post('/admin/blog/ai-draft', ['theme' => 'lgpd-terceiro-setor']);

    $post = Post::first();
    expect($post->content)->not->toContain('<script>')->and($post->content)->not->toContain('<iframe');
});

// ─── Falhas ──────────────────────────────────────────────────────────────────

function runBlogJob(Post $post, string $theme): void
{
    $job = new GenerateBlogPostJob($post->id, $theme);
    try {
        app()->call([$job, 'handle']);
    } catch (\Throwable $e) {
        $job->failed($e);
    }
}

function gerandoPost(): Post
{
    return Post::create([
        'title' => 'Gerando: LGPD', 'slug' => 'gerando-x', 'content' => '',
        'is_published' => false, 'ai_status' => 'gerando', 'cover_meta' => ['theme' => 'lgpd-terceiro-setor'],
    ]);
}

it('roteiro inválido marca o post como "erro" com o motivo', function () {
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) {
        $m->shouldReceive('chat')->once()->andReturn(['choices' => [['message' => ['content' => 'não é json']]]]);
    }));
    $post = gerandoPost();

    runBlogJob($post, 'lgpd-terceiro-setor');

    $post->refresh();
    expect($post->ai_status)->toBe('erro')->and($post->ai_notes)->toContain('roteiro');
});

it('erro do provider (chave inválida) marca o post como "erro"', function () {
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) {
        $m->shouldReceive('chat')->once()->andReturn(['error' => 'Integração de IA com chave inválida.', 'error_code' => 'ai_invalid_key']);
    }));
    $post = gerandoPost();

    runBlogJob($post, 'lgpd-terceiro-setor');

    expect($post->refresh()->ai_status)->toBe('erro');
});

it('texto curto demais na etapa 2 é recusado', function () {
    // só 2 chamadas acontecem: o texto curto para tudo antes da revisão
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) {
        $answers = [json_encode(blogPlan()), '<p>curto</p>'];
        $m->shouldReceive('chat')->twice()->andReturnUsing(function () use (&$answers) {
            return ['choices' => [['message' => ['content' => array_shift($answers)]]]];
        });
    }));

    expect(fn () => app(BlogPostGeneratorService::class)->generateDraft('lgpd-terceiro-setor'))
        ->toThrow(RuntimeException::class, 'curto');
});

it('"Tentar de novo" volta o post para "gerando" e manda para a fila', function () {
    Queue::fake();
    $admin = makeSuperAdminForBlog();
    $post = gerandoPost();
    $post->update(['ai_status' => 'erro', 'ai_notes' => 'falhou']);

    $this->actingAs($admin)->post(route('admin.blog.ai-retry', $post->id))->assertSessionHas('success');

    expect($post->refresh()->ai_status)->toBe('gerando');
    Queue::assertPushed(GenerateBlogPostJob::class);
});

// ─── Capa ────────────────────────────────────────────────────────────────────

it('o editor gera a capa de novo com os textos escolhidos', function () {
    $admin = makeSuperAdminForBlog();
    $post = Post::create(['title' => 'Post', 'slug' => 'post', 'content' => '<p>x</p>', 'is_published' => false]);

    $this->actingAs($admin)->post(route('admin.blog.cover', $post->id), [
        'cover_category'     => 'Captação de recursos',
        'cover_title'        => 'Como captar recursos via editais',
        'cover_subtitle'     => 'Do edital certo à proposta aprovada.',
        'cover_illustration' => 'passos',
    ])->assertSessionHas('success');

    $post->refresh();
    expect($post->image)->toStartWith('/storage/blog/capas/')
        ->and($post->cover_meta['title'])->toBe('Como captar recursos via editais');
    Storage::disk('public')->assertExists(substr($post->image, strlen('/storage/')));
});

it('ilustração fora da lista é recusada na capa', function () {
    $admin = makeSuperAdminForBlog();
    $post = Post::create(['title' => 'Post', 'slug' => 'post', 'content' => '<p>x</p>', 'is_published' => false]);

    $this->actingAs($admin)->post(route('admin.blog.cover', $post->id), [
        'cover_category' => 'X', 'cover_title' => 'Y', 'cover_illustration' => 'foguete',
    ])->assertSessionHasErrors(['cover_illustration']);
});

it('todas as ilustrações desenham uma capa 1200 x 600', function () {
    $svc = new BlogCoverService();
    foreach (array_keys(BlogCoverService::ILLUSTRATIONS) as $ill) {
        $png = $svc->render('Categoria', 'Um título de teste com acentuação: ção', 'Subtítulo curto', $ill);
        expect(getimagesizefromstring($png))->toMatchArray([0 => 1200, 1 => 600, 'mime' => 'image/png']);
    }
});

// ─── Página pública ──────────────────────────────────────────────────────────

it('a página do post tem descrição, imagem de compartilhamento e link canônico', function () {
    Post::create([
        'title' => 'Prestação de contas sem susto', 'slug' => 'prestacao-sem-susto', 'content' => '<p>corpo</p>',
        'image' => '/storage/blog/capas/prestacao.png', 'meta_description' => 'Guia de prestação de contas para OSCs.',
        'is_published' => true, 'published_at' => now(),
    ]);

    $this->get('/blog/prestacao-sem-susto')
        ->assertOk()
        ->assertSee('<meta name="description" content="Guia de prestação de contas para OSCs.">', false)
        ->assertSee('property="og:image" content="' . url('/storage/blog/capas/prestacao.png') . '"', false)
        ->assertSee('rel="canonical"', false);
});

it('themeChoices retorna lista curada não vazia', function () {
    expect(BlogPostGeneratorService::themeChoices())->toHaveKey('lgpd-terceiro-setor')->toHaveKey('formalizar-associacao');
});

it('lista e editor abrem com posts gerando, com erro e com pontos a conferir', function () {
    $admin = makeSuperAdminForBlog();
    $g = gerandoPost();
    $e = Post::create(['title' => 'Falhou', 'slug' => 'falhou', 'content' => '', 'is_published' => false,
        'ai_status' => 'erro', 'ai_notes' => 'Não foi possível gerar o texto: timeout', 'cover_meta' => ['theme' => 'cebas-passo-a-passo']]);
    $ok = Post::create(['title' => 'Pronto', 'slug' => 'pronto', 'content' => '<p>x</p>', 'is_published' => false,
        'ai_notes' => "Confirmar o artigo 33\nConfirmar o prazo", 'cover_meta' => ['category' => 'MROSC', 'title' => 'Capa', 'illustration' => 'documento']]);

    $this->actingAs($admin)->get(route('admin.blog.index'))
        ->assertOk()->assertSee('Gerando com IA')->assertSee('Tentar de novo')->assertSee('window.location.reload', false);

    $this->actingAs($admin)->get(route('admin.blog.edit', $ok->id))
        ->assertOk()->assertSee('Confira antes de publicar')->assertSee('Confirmar o artigo 33')
        ->assertSee('Capa automática')->assertSee('value="documento" selected', false);

    $this->actingAs($admin)->get(route('admin.blog.edit', $g->id))->assertOk()->assertSee('A IA está escrevendo');
    $this->actingAs($admin)->get(route('admin.blog.edit', $e->id))->assertOk()->assertSee('A geração falhou');
});

it('post antigo com título longo vem com o título da capa já cortado em 80', function () {
    $admin = makeSuperAdminForBlog();
    $post = Post::create(['title' => str_repeat('Título muito longo de post antigo ', 5), 'slug' => 'antigo', 'content' => '<p>x</p>', 'is_published' => false]);

    $html = $this->actingAs($admin)->get(route('admin.blog.edit', $post->id))->assertOk()->getContent();
    preg_match('/name="cover_title"[^>]*value="([^"]*)"/s', $html, $m);

    expect(mb_strlen(html_entity_decode($m[1])))->toBeLessThanOrEqual(80);
});

it('o erro de tamanho chama o campo de "título da capa"', function () {
    $admin = makeSuperAdminForBlog();
    $post = Post::create(['title' => 'Post', 'slug' => 'post', 'content' => '<p>x</p>', 'is_published' => false]);

    $this->actingAs($admin)->post(route('admin.blog.cover', $post->id), [
        'cover_category' => 'X', 'cover_title' => str_repeat('a', 81), 'cover_illustration' => 'passos',
    ])->assertSessionHasErrors(['cover_title']);

    expect(session('errors')->first('cover_title'))->toContain('título da capa')->not->toContain('cover');
});

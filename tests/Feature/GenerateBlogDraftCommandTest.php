<?php

use App\Models\Post;
use App\Models\SystemSetting;
use App\Services\DeepSeekService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    SystemSetting::setValue('deepseek_api_key', 'sk-test-cmd', 'api');
    Cache::flush();
    \Illuminate\Support\Facades\Storage::fake('public');
});

function mockDeepSeekCmdOk(array $draft): void
{
    // as 3 etapas: roteiro (JSON), texto (HTML) e revisão (HTML + pontos a conferir)
    $plan = [
        'titulo' => $draft['title'], 'titulo_capa' => $draft['title'], 'subtitulo_capa' => 'Subtítulo',
        'categoria' => 'Gestão', 'ilustracao' => 'pessoas',
        'secoes' => [['titulo' => 'Seção', 'pontos' => ['ponto']]], 'perguntas' => ['a?', 'b?', 'c?'],
        'resumo' => $draft['excerpt'], 'meta_description' => $draft['meta_description'], 'tags' => $draft['tags'],
    ];
    $html = $draft['content'] . str_repeat('<p>Parágrafo com orientação prática para a organização seguir.</p>', 50);
    $answers = [json_encode($plan, JSON_UNESCAPED_UNICODE), $html, $html . "\n===CONFERIR===\n- nada a conferir"];
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) use ($answers) {
        $m->shouldReceive('chat')->times(3)->andReturnUsing(function () use (&$answers) {
            return ['choices' => [['message' => ['content' => array_shift($answers)]]]];
        });
    }));
}

it('comando gera rascunho com tema sorteado quando nao especificado', function () {
    mockDeepSeekCmdOk([
        'title'   => 'Voluntariado eficaz',
        'excerpt' => 'guia',
        'content' => '<p>corpo</p>',
        'meta_description' => 'x',
        'tags'    => 'voluntariado',
    ]);

    $this->artisan('blog:generate-draft')->assertSuccessful();

    $post = Post::first();
    expect($post)->not->toBeNull()
        ->and($post->is_published)->toBeFalse()
        ->and($post->title)->toBe('Voluntariado eficaz')
        ->and($post->image)->toStartWith('/storage/blog/capas/')
        ->and($post->cover_meta['theme'])->not->toBeEmpty();
});

it('comando aceita --theme e usa tema informado', function () {
    mockDeepSeekCmdOk([
        'title'   => 'CEBAS na prática',
        'excerpt' => 'x',
        'content' => '<p>corpo cebas</p>',
        'meta_description' => 'y',
        'tags'    => 'cebas',
    ]);

    $this->artisan('blog:generate-draft', ['--theme' => 'cebas-passo-a-passo'])->assertSuccessful();
    expect(Post::first()->title)->toBe('CEBAS na prática');
});

it('comando rejeita tema desconhecido', function () {
    $this->artisan('blog:generate-draft', ['--theme' => 'tema-que-nao-existe'])->assertFailed();
    expect(Post::count())->toBe(0);
});

it('dry-run chama IA mas nao grava Post', function () {
    mockDeepSeekCmdOk([
        'title'   => 'Teste dry-run',
        'excerpt' => 'x',
        'content' => '<p>x</p>',
        'meta_description' => 'y',
        'tags'    => 'a',
    ]);

    $this->artisan('blog:generate-draft', ['--dry-run' => true])->assertSuccessful();
    expect(Post::count())->toBe(0);
});

it('IA quebrada faz o comando retornar failure', function () {
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) {
        $m->shouldReceive('chat')->once()->andReturn([
            'error'      => 'Integração de IA com chave inválida.',
            'error_code' => 'ai_invalid_key',
        ]);
    }));

    $this->artisan('blog:generate-draft', ['--theme' => 'lgpd-terceiro-setor'])->assertFailed();
    expect(Post::count())->toBe(0);
});

it('tema usado nos últimos 60 dias (pela chave) não é sorteado de novo', function () {
    $themes = array_keys(\App\Services\Blog\BlogPostGeneratorService::themeChoices());
    $free = array_pop($themes);
    foreach ($themes as $key) {
        Post::create(['title' => 'Título livre ' . $key, 'content' => 'x', 'slug' => 'livre-' . $key, 'is_published' => false, 'cover_meta' => ['theme' => $key]]);
    }
    mockDeepSeekCmdOk(['title' => 'Post do tema livre', 'excerpt' => 'x', 'content' => '<p>x</p>', 'meta_description' => 'y', 'tags' => 'a']);

    $this->artisan('blog:generate-draft')->assertSuccessful();

    expect(Post::latest('id')->first()->cover_meta['theme'])->toBe($free);
});

it('quando todos os temas foram usados recentemente, comando avisa e sai OK sem gravar', function () {
    // Cria post recente cobrindo cada slug de tema — todos considerados usados
    foreach (\App\Services\Blog\BlogPostGeneratorService::themeChoices() as $key => $label) {
        Post::create([
            'title'        => $label, // slug do label vai colidir com o slug do label
            'content'      => 'x',
            'slug'         => $key . '-' . uniqid(),
            'is_published' => false,
        ]);
    }

    // NAO instala mock — se comando chamar IA, o Mock::shouldNotReceive n existe
    // aqui, mas o test do handle deve sair antes de tocar a IA.
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) {
        $m->shouldNotReceive('chat');
    }));

    $initialCount = Post::count();
    $this->artisan('blog:generate-draft')->assertSuccessful();
    expect(Post::count())->toBe($initialCount); // sem novo Post
});

<?php

use App\Jobs\SuggestBlogPautaJob;
use App\Jobs\WriteBlogPautaJob;
use App\Models\BlogPauta;
use App\Models\Post;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Blog\BlogAutoConfig;
use App\Services\Blog\BlogPautaPlanner;
use App\Services\DeepSeekService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    SystemSetting::setValue('deepseek_api_key', 'sk-test-pauta', 'api');
    Cache::flush();
    Storage::fake('public');
    // quinta-feira, 07/01/2027 08:00
    Carbon::setTestNow(Carbon::parse('2027-01-07 08:00'));
});

afterEach(fn () => Carbon::setTestNow());

function pautaAdmin(): User
{
    $u = User::factory()->create(['role' => 'super_admin', 'two_factor_confirmed_at' => now()]);
    session(['2fa_verified' => true]);
    return $u;
}

function pautaCfg(array $over = []): array
{
    return array_merge(BlogAutoConfig::defaults(), ['enabled' => true], $over);
}

/** A IA responde com uma lista de temas (sugestão de pauta). */
function mockPautaSuggestion(array $items, ?callable $spy = null): void
{
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) use ($items, $spy) {
        $m->shouldReceive('chat')->once()->andReturnUsing(function ($messages) use ($items, $spy) {
            if ($spy) $spy($messages);
            return ['choices' => [['message' => ['content' => "```json\n" . json_encode($items, JSON_UNESCAPED_UNICODE) . "\n```"]]]];
        });
    }));
}

function pautaItem(string $date, string $title): array
{
    return [
        'data' => $date, 'titulo' => $title, 'palavra_chave' => 'prestação de contas osc',
        'angulo' => 'Montar a prestação de contas sem correria', 'motivo' => 'Prazo do início do ano',
        'perguntas' => ['Quais documentos guardar?', 'Qual o prazo?', 'Quem assina?'],
    ];
}

/** As três respostas da IA ao escrever um texto: roteiro, texto, revisão. */
function mockPautaWriting(?callable $spy = null): void
{
    $plan = [
        'publico' => 'Dirigentes de OSCs pequenas', 'duvida' => 'Como prestar contas', 'promessa' => 'Prestar contas sem atraso',
        'titulo' => 'Prestação de contas da OSC: o passo a passo para não perder o prazo',
        'titulo_capa' => 'Prestação de contas', 'subtitulo_capa' => 'O passo a passo sem atraso', 'categoria' => 'Gestão',
        'ilustracao' => 'passos', 'palavra_chave' => 'prestação de contas osc',
        'secoes' => [['titulo' => 'O que entra na prestação', 'pontos' => ['notas']]],
        'exemplo' => 'Uma associação de bairro', 'modelo' => 'Ofício de encaminhamento',
        'titulo_passos' => 'Prestação de contas em 4 passos',
        'passos' => ['Junte as notas fiscais', 'Confira os extratos', 'Monte o relatório', 'Protocole no prazo'],
        'checklist' => ['Notas do período', 'Extratos bancários', 'Relatório de atividades', 'Ata de aprovação', 'Ofício assinado'],
        'links_internos' => [],
        'perguntas' => ['Qual o prazo?', 'Quem assina?', 'E se faltar nota?'],
        'afirmacoes_legais' => [], 'resumo' => 'Guia prático de prestação de contas.',
        'meta_description' => 'Como sua OSC monta a prestação de contas sem perder o prazo.', 'tags' => 'gestão, prestação de contas',
    ];
    $p = str_repeat('<p>Texto com instruções concretas sobre prestação de contas osc para a organização seguir. </p>', 40);
    $html = "<p>A prestação de contas osc começa pelas notas.</p><h2>O que entra na prestação</h2>{$p}"
        . '<h2>Checklist</h2><ul><li>Notas do período</li></ul>'
        . '<h2>Perguntas frequentes</h2><h3>Qual o prazo?</h3><p>Em geral, o prazo está no termo de parceria.</p><h3>Quem assina?</h3><p>O presidente e o tesoureiro.</p>';
    $answers = [json_encode($plan, JSON_UNESCAPED_UNICODE), $html, $html . "\n===CONFERIR===\n- Conferir o prazo no termo"];

    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) use ($answers, $spy) {
        $m->shouldReceive('chat')->times(3)->andReturnUsing(function ($messages) use (&$answers, $spy) {
            if ($spy) $spy($messages);
            return ['choices' => [['message' => ['content' => array_shift($answers)]]]];
        });
    }));
}

function makePauta(array $over = []): BlogPauta
{
    return BlogPauta::create(array_merge([
        'title' => 'Como montar a prestação de contas da OSC', 'keyword' => 'prestação de contas osc',
        'angle' => 'Sem correria', 'questions' => ['Qual o prazo?'],
        'scheduled_for' => Carbon::parse('2027-01-12 09:00'), 'status' => BlogPauta::APROVADA, 'source' => 'ia',
    ], $over));
}

function makePautaPost(bool $published = false): Post
{
    return Post::create(['title' => 'Texto da pauta', 'slug' => 'texto-da-pauta-' . uniqid(), 'content' => '<p>oi</p>', 'is_published' => $published]);
}

// ─── Datas da pauta ──────────────────────────────────────────────────────────

it('calcula as datas de terça e quinta às 9h dentro do horizonte', function () {
    $slots = app(BlogPautaPlanner::class)->slots(pautaCfg(['horizon' => 14]), now());

    expect(array_keys($slots))->toBe([
        '2027-01-12 09:00', '2027-01-14 09:00', '2027-01-19 09:00', '2027-01-21 09:00',
    ]);
});

it('datas com tema ficam ocupadas, descartado libera a vaga', function () {
    makePauta(['scheduled_for' => Carbon::parse('2027-01-12 09:00')]);
    makePauta(['scheduled_for' => Carbon::parse('2027-01-14 09:00'), 'status' => BlogPauta::DESCARTADA]);

    $empty = app(BlogPautaPlanner::class)->emptySlots(pautaCfg(['horizon' => 14]), now());

    expect(array_keys($empty))->toBe(['2027-01-14 09:00', '2027-01-19 09:00', '2027-01-21 09:00']);
});

// ─── Sugestão da IA ──────────────────────────────────────────────────────────

it('a IA sugere um tema para cada data livre, sem repetir o que já existe', function () {
    Post::create(['title' => 'LGPD na sua OSC', 'slug' => 'lgpd', 'content' => 'x', 'is_published' => true]);
    $prompt = '';
    mockPautaSuggestion([
        pautaItem('2027-01-12', 'Prestação de contas da OSC sem atraso'),
        pautaItem('2027-01-14', 'Como fazer a ata de eleição da diretoria'),
    ], function ($messages) use (&$prompt) { $prompt = $messages[1]['content']; });

    $n = app(BlogPautaPlanner::class)->suggest(now(), pautaCfg(['horizon' => 7]));

    expect($n)->toBe(2)
        ->and($prompt)->toContain('2027-01-12')->toContain('LGPD na sua OSC')
        ->and(BlogPauta::where('status', BlogPauta::SUGERIDA)->count())->toBe(2);
    $p = BlogPauta::orderBy('scheduled_for')->first();
    expect($p->title)->toBe('Prestação de contas da OSC sem atraso')
        ->and($p->scheduled_for->format('Y-m-d H:i'))->toBe('2027-01-12 09:00')
        ->and($p->keyword)->toBe('prestação de contas osc')
        ->and($p->questions)->toHaveCount(3)
        ->and($p->source)->toBe('ia');
});

it('tema com data errada da IA vai para a próxima data livre e o excesso é ignorado', function () {
    mockPautaSuggestion([
        pautaItem('2030-01-01', 'Tema A'),
        pautaItem('2027-01-12', 'Tema B'),
        pautaItem('2031-05-05', 'Tema C sobrando'),
    ]);

    app(BlogPautaPlanner::class)->suggest(now(), pautaCfg(['horizon' => 7, 'slots' => [['dow' => 2, 'time' => '09:00'], ['dow' => 4, 'time' => '09:00']]]));

    // horizonte de 7 dias = 12/01 e 14/01
    expect(BlogPauta::orderBy('scheduled_for')->pluck('title')->all())->toBe(['Tema B', 'Tema A']);
});

it('não chama a IA quando não há data livre', function () {
    makePauta(['scheduled_for' => Carbon::parse('2027-01-12 09:00')]);
    makePauta(['scheduled_for' => Carbon::parse('2027-01-14 09:00')]);
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, fn ($m) => $m->shouldNotReceive('chat')));

    expect(app(BlogPautaPlanner::class)->suggest(now(), pautaCfg(['horizon' => 7])))->toBe(0);
});

it('resposta fora do formato vira erro claro, sem criar nada', function () {
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function ($m) {
        $m->shouldReceive('chat')->once()->andReturn(['choices' => [['message' => ['content' => 'não sei']]]]);
    }));

    expect(fn () => app(BlogPautaPlanner::class)->suggest(now(), pautaCfg(['horizon' => 7])))
        ->toThrow(RuntimeException::class, 'formato inesperado');
    expect(BlogPauta::count())->toBe(0);
});

// ─── Escrita ─────────────────────────────────────────────────────────────────

it('manda escrever só os temas aprovados que estão a poucos dias da data', function () {
    Queue::fake();
    $perto = makePauta(['scheduled_for' => Carbon::parse('2027-01-12 09:00')]);
    $longe = makePauta(['scheduled_for' => Carbon::parse('2027-01-28 09:00')]);
    $sugerido = makePauta(['scheduled_for' => Carbon::parse('2027-01-09 09:00'), 'status' => BlogPauta::SUGERIDA]);

    $n = app(BlogPautaPlanner::class)->writeDue(now(), pautaCfg(['write_ahead' => 5]));

    expect($n)->toBe(1)
        ->and($perto->fresh()->status)->toBe(BlogPauta::ESCREVENDO)
        ->and($longe->fresh()->status)->toBe(BlogPauta::APROVADA)
        ->and($sugerido->fresh()->status)->toBe(BlogPauta::SUGERIDA);
    Queue::assertPushed(WriteBlogPautaJob::class, fn ($j) => $j->pautaId === $perto->id && $j->queue === 'ai');
    Queue::assertPushed(WriteBlogPautaJob::class, 1);
});

it('o job escreve o texto como rascunho, com imagens no meio e FAQ', function () {
    Post::create(['title' => 'Ata de eleição', 'slug' => 'ata-de-eleicao', 'content' => 'x', 'is_published' => true, 'published_at' => now()->subWeek()]);
    $prompts = [];
    mockPautaWriting(function ($messages) use (&$prompts) { $prompts[] = $messages[1]['content'] ?? ''; });
    $pauta = makePauta(['status' => BlogPauta::ESCREVENDO, 'questions' => ['Qual o prazo do termo?']]);

    app()->call([new WriteBlogPautaJob($pauta->id), 'handle']);

    $pauta->refresh();
    $post = $pauta->post;
    expect($pauta->status)->toBe(BlogPauta::RASCUNHO)
        ->and($post->is_published)->toBeFalse()
        ->and($post->cover_meta['pauta_id'])->toBe($pauta->id)
        ->and($post->title)->toBe('Prestação de contas da OSC: o passo a passo para não perder o prazo')
        ->and($prompts[0])->toContain('prestação de contas osc')->toContain('Qual o prazo do termo?')
        ->and($prompts[0])->toContain('https://vivensi.app.br/blog/ata-de-eleicao');

    // imagens de passo a passo e checklist dentro do texto
    preg_match_all('#<img src="(/storage/blog/imagens/[^"]+\.png)"#', $post->content, $m);
    expect($m[1])->toHaveCount(2);
    foreach ($m[1] as $src) {
        Storage::disk('public')->assertExists(substr($src, strlen('/storage/')));
    }
    expect(strpos($post->content, 'blog/imagens'))->toBeLessThan(strpos($post->content, '<h2>Checklist</h2>') + 200);

    // FAQ vira dado estruturado para o Google
    expect($post->faqItems())->toHaveCount(2)
        ->and($post->faqItems()[0])->toBe(['q' => 'Qual o prazo?', 'a' => 'Em geral, o prazo está no termo de parceria.']);
});

it('escrever de novo reaproveita o mesmo post e apaga as imagens antigas', function () {
    mockPautaWriting();
    $pauta = makePauta(['status' => BlogPauta::ESCREVENDO]);
    app()->call([new WriteBlogPautaJob($pauta->id), 'handle']);
    $post = $pauta->fresh()->post;
    preg_match_all('#/storage/(blog/imagens/[^"]+\.png)#', $post->content, $old);

    Carbon::setTestNow(now()->addMinute());
    mockPautaWriting();
    $pauta->refresh()->update(['status' => BlogPauta::ESCREVENDO]);
    app()->call([new WriteBlogPautaJob($pauta->id), 'handle']);

    expect(Post::count())->toBe(1)->and($pauta->fresh()->post_id)->toBe($post->id)
        ->and($pauta->fresh()->status)->toBe(BlogPauta::RASCUNHO)
        ->and($post->fresh()->content)->toContain('080100');
    foreach ($old[1] as $path) Storage::disk('public')->assertMissing($path);
});

it('falha na escrita vira "erro" com a mensagem', function () {
    $pauta = makePauta(['status' => BlogPauta::ESCREVENDO]);

    (new WriteBlogPautaJob($pauta->id))->failed(new RuntimeException('timeout da IA'));

    expect($pauta->fresh()->status)->toBe(BlogPauta::ERRO)
        ->and($pauta->fresh()->error)->toContain('timeout da IA');
});

it('o job ignora tema que não está mais esperando texto', function () {
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, fn ($m) => $m->shouldNotReceive('chat')));
    $pauta = makePauta(['status' => BlogPauta::DESCARTADA]);

    app()->call([new WriteBlogPautaJob($pauta->id), 'handle']);

    expect($pauta->fresh()->status)->toBe(BlogPauta::DESCARTADA)->and(Post::count())->toBe(0);
});

it('escrita travada há mais de 30 minutos vira erro', function () {
    $pauta = makePauta(['status' => BlogPauta::ESCREVENDO]);
    BlogPauta::whereKey($pauta->id)->update(['updated_at' => now()->subHour()]);

    expect(app(BlogPautaPlanner::class)->unstick())->toBe(1)
        ->and($pauta->fresh()->status)->toBe(BlogPauta::ERRO);
});

// ─── Publicação ──────────────────────────────────────────────────────────────

it('publica na data só o texto aprovado (agendado)', function () {
    $agendado = makePauta(['status' => BlogPauta::AGENDADA, 'post_id' => makePautaPost()->id, 'scheduled_for' => now()->subMinutes(5)]);
    $semAprovacao = makePauta(['status' => BlogPauta::RASCUNHO, 'post_id' => makePautaPost()->id, 'scheduled_for' => now()->subMinutes(5)]);
    $futuro = makePauta(['status' => BlogPauta::AGENDADA, 'post_id' => makePautaPost()->id, 'scheduled_for' => now()->addDay()]);

    expect(app(BlogPautaPlanner::class)->publishDue())->toBe(1);

    expect($agendado->fresh()->status)->toBe(BlogPauta::PUBLICADA)
        ->and($agendado->post->fresh()->is_published)->toBeTrue()
        ->and($agendado->post->fresh()->published_at->format('Y-m-d H:i'))->toBe(now()->subMinutes(5)->format('Y-m-d H:i'))
        ->and($semAprovacao->post->fresh()->is_published)->toBeFalse()
        ->and($semAprovacao->fresh()->status)->toBe(BlogPauta::RASCUNHO)
        ->and($futuro->post->fresh()->is_published)->toBeFalse();
});

it('publicação muito atrasada usa a hora real', function () {
    $p = makePauta(['status' => BlogPauta::AGENDADA, 'post_id' => makePautaPost()->id, 'scheduled_for' => now()->subDays(3)]);

    app(BlogPautaPlanner::class)->publishDue();

    expect($p->post->fresh()->published_at->format('Y-m-d H:i'))->toBe(now()->format('Y-m-d H:i'));
});

it('o comando --publicar publica mesmo com a pauta automática desligada e não chama a IA', function () {
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, fn ($m) => $m->shouldNotReceive('chat')));
    $p = makePauta(['status' => BlogPauta::AGENDADA, 'post_id' => makePautaPost()->id, 'scheduled_for' => now()->subMinute()]);

    $this->artisan('blog:pauta --publicar')->assertSuccessful();

    expect($p->fresh()->status)->toBe(BlogPauta::PUBLICADA);
});

it('o comando diário não sugere nem escreve com a pauta desligada', function () {
    Queue::fake();
    app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, fn ($m) => $m->shouldNotReceive('chat')));
    makePauta();

    $this->artisan('blog:pauta')->expectsOutputToContain('desligada')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('o comando diário com a pauta ligada sugere e manda escrever', function () {
    Queue::fake();
    BlogAutoConfig::save(pautaCfg(['horizon' => 7]));
    makePauta(['scheduled_for' => Carbon::parse('2027-01-12 09:00')]);
    mockPautaSuggestion([pautaItem('2027-01-14', 'Como fazer a ata de eleição')]);

    $this->artisan('blog:pauta')->assertSuccessful();

    expect(BlogPauta::where('status', BlogPauta::SUGERIDA)->count())->toBe(1);
    Queue::assertPushed(WriteBlogPautaJob::class, 1);
});

it('publicado ou apagado direto no CMS atualiza a pauta', function () {
    $publicado = makePauta(['status' => BlogPauta::RASCUNHO, 'post_id' => makePautaPost(true)->id]);
    $post = makePautaPost();
    $apagado = makePauta(['status' => BlogPauta::AGENDADA, 'post_id' => $post->id]);
    $post->delete();

    app(BlogPautaPlanner::class)->syncWithPosts();

    expect($publicado->fresh()->status)->toBe(BlogPauta::PUBLICADA)
        ->and($apagado->fresh()->status)->toBe(BlogPauta::ERRO);
});

// ─── Tela do Super Admin ─────────────────────────────────────────────────────

it('a tela mostra a pauta com os botões certos para cada etapa', function () {
    makePauta(['title' => 'Tema sugerido X', 'status' => BlogPauta::SUGERIDA, 'scheduled_for' => Carbon::parse('2027-01-12 09:00')]);
    makePauta(['title' => 'Tema com texto Y', 'status' => BlogPauta::RASCUNHO, 'post_id' => makePautaPost()->id, 'scheduled_for' => Carbon::parse('2027-01-14 09:00')]);
    makePauta(['title' => 'Tema descartado Z', 'status' => BlogPauta::DESCARTADA]);

    $this->actingAs(pautaAdmin())->get('/admin/blog-pauta')
        ->assertOk()
        ->assertSee('Pauta do blog')
        ->assertSee('Tema sugerido X')->assertSee('Aprovar tema')
        ->assertSee('Texto para revisar')->assertSee('Revisar texto')->assertSee('data-when="14/01 às 09:00"', false)
        ->assertDontSee('Tema descartado Z');
});

it('a tela abre na primeira aba com trabalho e aceita ?aba=', function () {
    $admin = pautaAdmin();
    makePauta(['status' => BlogPauta::RASCUNHO, 'post_id' => makePautaPost()->id]);

    $html = $this->actingAs($admin)->get('/admin/blog-pauta')->assertOk()->getContent();
    expect($html)->toMatch('/class="pt-tab active[^"]*" data-pt-tab="revisar"/');

    $html = $this->actingAs($admin)->get('/admin/blog-pauta?aba=calendario')->assertOk()->getContent();
    expect($html)->toMatch('/class="active" data-pt-view="calendario"/')
        ->and($html)->toContain('livre');

    $this->actingAs($admin)->get('/admin/blog-pauta?aba=<script>')->assertOk();
});

it('a prévia mostra o texto e o que a IA pediu para conferir', function () {
    $post = Post::create(['title' => 'Texto revisável', 'slug' => 'texto-revisavel', 'is_published' => false,
        'content' => '<h2>Seção</h2><p>Parágrafo.</p><script>alert(1)</script>', 'ai_notes' => "- Confirmar o prazo no termo\n- Confirmar o artigo 11"]);
    $p = makePauta(['status' => BlogPauta::RASCUNHO, 'post_id' => $post->id]);

    $this->actingAs(pautaAdmin())->get("/admin/blog-pauta/{$p->id}/previa")
        ->assertOk()->assertSee('Antes de aprovar, confira')->assertSee('Confirmar o prazo no termo')
        ->assertSee('<h2>Seção</h2>', false)->assertDontSee('<script>alert(1)</script>', false);

    $semTexto = makePauta(['status' => BlogPauta::APROVADA]);
    $this->actingAs(pautaAdmin())->get("/admin/blog-pauta/{$semTexto->id}/previa")->assertNotFound();

    $ngo = User::factory()->create(['role' => 'ngo']);
    $this->actingAs($ngo)->get("/admin/blog-pauta/{$p->id}/previa")->assertStatus(403);
});

it('só o super admin acessa a pauta', function () {
    $ngo = User::factory()->create(['role' => 'ngo']);
    $pauta = makePauta(['status' => BlogPauta::SUGERIDA]);

    $this->actingAs($ngo)->get('/admin/blog-pauta')->assertStatus(403);
    $this->actingAs($ngo)->post("/admin/blog-pauta/{$pauta->id}/aprovar")->assertStatus(403);
    expect($pauta->fresh()->status)->toBe(BlogPauta::SUGERIDA);
});

it('aprovar tema, aprovar todas e descartar', function () {
    $admin = pautaAdmin();
    $a = makePauta(['status' => BlogPauta::SUGERIDA]);
    $b = makePauta(['status' => BlogPauta::SUGERIDA, 'scheduled_for' => Carbon::parse('2027-01-14 09:00')]);
    $c = makePauta(['status' => BlogPauta::SUGERIDA, 'scheduled_for' => Carbon::parse('2027-01-19 09:00')]);

    $this->actingAs($admin)->post("/admin/blog-pauta/{$a->id}/aprovar")->assertRedirect();
    $this->actingAs($admin)->post("/admin/blog-pauta/{$b->id}/descartar")->assertRedirect();
    $this->actingAs($admin)->post('/admin/blog-pauta/aprovar-todas')->assertRedirect();

    expect($a->fresh()->status)->toBe(BlogPauta::APROVADA)->and($a->fresh()->approved_at)->not->toBeNull()
        ->and($b->fresh()->status)->toBe(BlogPauta::DESCARTADA)
        ->and($c->fresh()->status)->toBe(BlogPauta::APROVADA);
});

it('não aprova texto de tema que ainda não tem texto', function () {
    $p = makePauta(['status' => BlogPauta::APROVADA]);

    $this->actingAs(pautaAdmin())->post("/admin/blog-pauta/{$p->id}/aprovar-texto")->assertSessionHas('error');

    expect($p->fresh()->status)->toBe(BlogPauta::APROVADA);
});

it('aprovar o texto agenda; cancelar volta para revisão; data passada publica na hora', function () {
    $admin = pautaAdmin();
    $p = makePauta(['status' => BlogPauta::RASCUNHO, 'post_id' => makePautaPost()->id]);

    $this->actingAs($admin)->post("/admin/blog-pauta/{$p->id}/aprovar-texto")->assertSessionHas('success');
    expect($p->fresh()->status)->toBe(BlogPauta::AGENDADA)->and($p->post->fresh()->is_published)->toBeFalse();

    $this->actingAs($admin)->post("/admin/blog-pauta/{$p->id}/desagendar");
    expect($p->fresh()->status)->toBe(BlogPauta::RASCUNHO)->and($p->fresh()->text_approved_at)->toBeNull();

    $late = makePauta(['status' => BlogPauta::RASCUNHO, 'post_id' => makePautaPost()->id, 'scheduled_for' => now()->subHour()]);
    $this->actingAs($admin)->post("/admin/blog-pauta/{$late->id}/aprovar-texto");
    expect($late->fresh()->status)->toBe(BlogPauta::PUBLICADA)->and($late->post->fresh()->is_published)->toBeTrue();
});

it('escrever agora só para tema aprovado ou com erro', function () {
    Queue::fake();
    $admin = pautaAdmin();
    $sug = makePauta(['status' => BlogPauta::SUGERIDA]);
    $erro = makePauta(['status' => BlogPauta::ERRO, 'error' => 'x']);

    $this->actingAs($admin)->post("/admin/blog-pauta/{$sug->id}/escrever")->assertSessionHas('error');
    $this->actingAs($admin)->post("/admin/blog-pauta/{$erro->id}/escrever")->assertSessionHas('success');

    expect($erro->fresh()->status)->toBe(BlogPauta::ESCREVENDO)->and($erro->fresh()->error)->toBeNull();
    Queue::assertPushed(WriteBlogPautaJob::class, 1);
});

it('incluir tema manual entra aprovado; editar muda tema e data', function () {
    $admin = pautaAdmin();

    $this->actingAs($admin)->post('/admin/blog-pauta', [
        'title' => 'Como fazer a ata de eleição', 'keyword' => 'ata de eleição', 'questions' => "Quem assina?\nPrecisa registrar?",
        'date' => '2027-01-20', 'time' => '10:30',
    ])->assertSessionHas('success');

    $p = BlogPauta::first();
    expect($p->status)->toBe(BlogPauta::APROVADA)->and($p->source)->toBe('manual')
        ->and($p->questions)->toBe(['Quem assina?', 'Precisa registrar?'])
        ->and($p->scheduled_for->format('Y-m-d H:i'))->toBe('2027-01-20 10:30');

    $this->actingAs($admin)->post("/admin/blog-pauta/{$p->id}/editar", [
        'title' => 'Ata de eleição da diretoria', 'date' => '2027-01-21', 'time' => '09:00',
    ])->assertSessionHas('success');
    expect($p->fresh()->title)->toBe('Ata de eleição da diretoria')->and($p->fresh()->scheduled_for->format('d/m H:i'))->toBe('21/01 09:00');

    $this->actingAs($admin)->post('/admin/blog-pauta', ['title' => 'x', 'date' => 'amanhã', 'time' => '25:00'])->assertSessionHasErrors(['title', 'date', 'time']);
});

it('salva a configuração e exige ao menos um dia', function () {
    $admin = pautaAdmin();

    $this->actingAs($admin)->post('/admin/blog-pauta/config', [
        'enabled' => '1', 'write_ahead' => 4, 'horizon' => 21,
        'slots' => [['dow' => '1', 'time' => '08:30'], ['dow' => '', 'time' => ''], ['dow' => '5', 'time' => '14:00']],
    ])->assertSessionHas('success');

    $cfg = BlogAutoConfig::get();
    expect($cfg['enabled'])->toBeTrue()->and($cfg['write_ahead'])->toBe(4)->and($cfg['horizon'])->toBe(21)
        ->and($cfg['slots'])->toBe([['dow' => 1, 'time' => '08:30'], ['dow' => 5, 'time' => '14:00']]);

    $this->actingAs($admin)->post('/admin/blog-pauta/config', ['write_ahead' => 4, 'horizon' => 21, 'slots' => [['dow' => '', 'time' => '']]])
        ->assertSessionHasErrors('slots');
    expect(BlogAutoConfig::get()['enabled'])->toBeTrue();
});

it('o botão "sugerir" manda a IA trabalhar na fila e não duplica', function () {
    Queue::fake();
    $admin = pautaAdmin();

    $this->actingAs($admin)->post('/admin/blog-pauta/sugerir')->assertSessionHas('success');
    $this->actingAs($admin)->post('/admin/blog-pauta/sugerir')->assertSessionHas('success');

    Queue::assertPushed(SuggestBlogPautaJob::class, 1);
});

// ─── Página pública ──────────────────────────────────────────────────────────

it('o post publicado tem dados estruturados de artigo e de perguntas frequentes', function () {
    $post = Post::create([
        'title' => 'Prestação de contas da OSC', 'slug' => 'prestacao-de-contas-osc', 'is_published' => true, 'published_at' => now()->subDay(),
        'content' => '<p>Intro</p><h2>Perguntas frequentes</h2><h3>Qual o prazo?</h3><p>Está no termo.</p>',
    ]);

    $html = $this->get('/blog/' . $post->slug)->assertOk()->getContent();

    expect($html)->toContain('"@type":"BlogPosting"')->toContain('"@type":"FAQPage"')->toContain('Qual o prazo?');
});

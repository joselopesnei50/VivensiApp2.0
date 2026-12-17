<?php

use App\Jobs\Sdr\SdrDailyJob;
use App\Jobs\Sdr\SdrProposePlanJob;
use App\Jobs\Sdr\SdrWeeklyJob;
use App\Models\RadarFinding;
use App\Models\SalesLead;
use App\Models\SalesStage;
use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrPlan;
use App\Models\Sdr\SdrTarget;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DeepSeekService;
use App\Services\Sdr\SdrPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;

/*
| Agente SDR (super admin): plano da semana, pesquisa e qualificação,
| diagnóstico de editais, abordagem, aprovação (nada sai sem aprovação),
| contatos novos, funil de vendas e relatórios.
*/

uses(RefreshDatabase::class);

function sdrJson(array $a): string
{
    return json_encode($a, JSON_UNESCAPED_UNICODE);
}

beforeEach(function () {
    SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');
    SystemSetting::setValue('serper_api_key', 'serper-test', 'api');
    $tenant = Tenant::factory()->create(['subscription_status' => 'active']);
    $this->admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'super_admin', 'two_factor_confirmed_at' => now(), 'phone' => '(16) 99999-0000']);
    session(['2fa_verified' => true]);
    $this->ngo = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ngo']);
    $this->stage = SalesStage::create(['name' => 'Novo contato', 'color' => '#999', 'position' => 1, 'is_won' => false, 'is_lost' => false]);
    $this->won = SalesStage::create(['name' => 'Ganho', 'color' => '#0f0', 'position' => 9, 'is_won' => true, 'is_lost' => false]);

    // respostas da IA, em ordem
    $this->answers = [];
    $this->prompts = [];
    $this->aiMock = function () {
        $answers = &$this->answers;
        $prompts = &$this->prompts;
        app()->instance(DeepSeekService::class, Mockery::mock(DeepSeekService::class, function (MockInterface $m) use (&$answers, &$prompts) {
            $m->shouldReceive('chat')->andReturnUsing(function ($messages) use (&$answers, &$prompts) {
                $prompts[] = $messages[0]['content'] . "\n" . $messages[1]['content'];
                $next = array_shift($answers);
                return ['choices' => [['message' => ['content' => $next ?? '{}']]]];
            });
        }));
    };
    $this->planJson = sdrJson([
        'resumo' => 'Atacar ONGs de assistência social de Araraquara com o diagnóstico de editais.',
        'leitura' => 'Poucos contatos novos; o funil precisa de volume.',
        'publicos' => [['tipo' => 'ong', 'descricao' => 'ONGs de assistência social', 'por_que' => 'Dor de prestação de contas'], ['tipo' => 'empresa', 'descricao' => 'x', 'por_que' => 'y']],
        'argumentos' => ['ong' => 'Editais abertos e prestação de contas', 'orgao' => 'Acompanhar OSCs parceiras', 'lead' => 'Perguntar a dor'],
        'buscas' => [['tipo' => 'ong', 'termo' => 'associação assistência social crianças', 'local' => 'Araraquara - SP'], ['tipo' => 'invalido', 'termo' => 'x', 'local' => ''], ['tipo' => 'orgao', 'termo' => '', 'local' => 'SP']],
        'metas' => ['organizacoes' => 40, 'abordagens' => 20, 'respostas' => 4, 'reunioes' => 2],
        'ideias' => ['Parceria com o CMDCA'],
    ]);
    $this->approvedPlan = function () {
        $p = SdrPlan::create(['week_start' => now()->startOfWeek()->toDateString(), 'status' => 'aprovado', 'summary' => 'Plano', 'content' => [
            'buscas' => [['tipo' => 'ong', 'termo' => 'associação assistência social crianças', 'local' => 'Araraquara - SP']],
            'publicos' => [], 'argumentos' => ['ong' => 'Editais e prestação de contas'],
        ]]);
        return $p;
    };
});

it('só o super admin abre a tela do agente', function () {
    $this->actingAs($this->ngo)->get(route('admin.sdr.index'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.sdr.index'))->assertOk()
        ->assertSee('Agente SDR')->assertSee('Envio de e-mail desligado', false)
        ->assertSee('Ligar o agente')->assertSee('Relatórios no WhatsApp para');
    $this->actingAs($this->ngo)->post(route('admin.sdr.toggle'), ['enabled' => 1])->assertForbidden();
});

it('o estrategista monta o plano com números agregados e ele já entra em uso', function () {
    SalesLead::create(['name' => 'Fulana', 'stage_id' => $this->stage->id, 'origin' => 'manual']);
    $this->answers = [$this->planJson];
    ($this->aiMock)();

    $plan = app(SdrPlanner::class)->propose('Foque em Araraquara');
    expect($plan->status)->toBe('aprovado')->and(SdrPlan::approved()->id)->toBe($plan->id)
        ->and($plan->content['buscas'])->toHaveCount(1)              // só a busca válida
        ->and($plan->content['publicos'])->toHaveCount(1)            // tipo inválido fora
        ->and($plan->content['metas']['abordagens'])->toBe(20)
        ->and($plan->content['fatos']['contatos_novos_30_dias'])->toBe(1)
        ->and($this->prompts[0])->toContain('Foque em Araraquara')
        ->and($this->prompts[0])->toContain('NÃO é agendar demonstração')
        ->and($this->prompts[0])->not->toContain('Fulana');           // sem dados pessoais

    $this->actingAs($this->admin)->get(route('admin.sdr.index', ['aba' => 'plano']))->assertOk()
        ->assertSee('Atacar ONGs de assistência social')->assertSee('Em uso')->assertSee('Para quem')
        ->assertSee('Seu ajuste: Foque em Araraquara')->assertDontSee('Aprovar o plano');

    // plano sem buscas válidas: erro registrado e o plano em uso continua
    $this->answers = [sdrJson(['resumo' => 'x', 'buscas' => []])];
    ($this->aiMock)();
    (new SdrProposePlanJob('teste'))->handle(app(\App\Services\Sdr\SdrAgent::class));
    expect(SdrAction::where('type', 'erro')->latest('id')->first()->summary)->toContain('sem buscas')
        ->and(SdrPlan::approved()->id)->toBe($plan->id);
    $this->actingAs($this->admin)->get(route('admin.sdr.index'))->assertSee('Último problema');

    // com a aprovação manual ligada, o plano novo aparece para aprovar (mesmo havendo um em uso)
    config(['sdr.auto_approve_plan' => false]);
    $this->answers = [$this->planJson];
    ($this->aiMock)();
    $novo = app(SdrPlanner::class)->propose('Mais órgãos');
    expect($novo->status)->toBe('proposto')->and(SdrPlan::current()->id)->toBe($novo->id);
    $this->actingAs($this->admin)->get(route('admin.sdr.index', ['aba' => 'plano']))->assertSee('Aprovar o plano');
    $this->actingAs($this->admin)->post(route('admin.sdr.plan.approve', $novo->id))->assertSessionHas('success');
    expect($novo->fresh()->status)->toBe('aprovado')->and($plan->fresh()->status)->toBe('substituido');
});

it('pedir ajuste mostra que o agente está trabalhando e a tela atualiza sozinha', function () {
    Queue::fake();
    $this->actingAs($this->admin)->post(route('admin.sdr.plan'), ['feedback' => ''])->assertSessionHasErrors('feedback');
    $this->actingAs($this->admin)->post(route('admin.sdr.plan'), ['feedback' => 'Inclua CMDCAs'])
        ->assertRedirect(route('admin.sdr.index', ['aba' => 'plano']));
    Queue::assertPushed(SdrProposePlanJob::class, fn ($j) => $j->feedback === 'Inclua CMDCAs');

    $this->actingAs($this->admin)->get(route('admin.sdr.index', ['aba' => 'plano']))->assertOk()
        ->assertSee('O agente está trabalhando')->assertSee('refazendo o plano com o seu ajuste')
        ->assertSee(route('admin.sdr.status'), false);
    $this->actingAs($this->admin)->getJson(route('admin.sdr.status'))->assertOk()->assertJsonPath('busy.what', 'plano');
    $this->actingAs($this->ngo)->getJson(route('admin.sdr.status'))->assertForbidden();

    // o job refaz o plano com o ajuste, limpa o "trabalhando" e, ligado e sem pesquisa hoje, sai pesquisando
    SystemSetting::setValue('sdr_enabled', '1', 'sdr');
    Http::fake(['google.serper.dev/*' => Http::response(['organic' => []]), '*' => Http::response(['ok' => true])]);
    $this->answers = [$this->planJson];
    ($this->aiMock)();
    (new SdrProposePlanJob('Inclua CMDCAs'))->handle(app(\App\Services\Sdr\SdrAgent::class));
    expect(SdrPlan::approved()->feedback)->toBe('Inclua CMDCAs')
        ->and($this->prompts[0])->toContain('Inclua CMDCAs')
        ->and(\App\Services\Sdr\SdrAgent::busy())->toBeNull()
        ->and(SdrAction::where('summary', 'like', '%busca(s) feitas%')->exists())->toBeTrue();
    $this->actingAs($this->admin)->getJson(route('admin.sdr.status'))->assertJsonPath('busy', null);
});

it('ligar o agente já começa a trabalhar sozinho', function () {
    Queue::fake();
    $this->actingAs($this->admin)->post(route('admin.sdr.toggle'), ['enabled' => 1])->assertSessionHas('success', fn ($m) => str_contains($m, 'já começou'));
    Queue::assertPushed(SdrDailyJob::class);
    expect(\App\Services\Sdr\SdrAgent::busy()['what'])->toBe('rodada');
    $this->actingAs($this->admin)->get(route('admin.sdr.index'))->assertSee('Ligado: trabalha sozinho')->assertSee('Rodar agora');

    // o agendador tem as rodadas automáticas
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => $e->description)->implode(' ');
    expect($events)->toContain('SdrDailyJob')->toContain('SdrLeadsJob')->toContain('SdrWeeklyJob');
});

it('pesquisa, qualifica, diagnostica com editais do Radar e prepara a abordagem sem enviar nada', function () {
    $plan = ($this->approvedPlan)();
    SdrTarget::create(['kind' => 'ong', 'name' => 'Já conhecida', 'dedupe_key' => 'site:jaconhecida.org.br', 'status' => 'enviado']);
    RadarFinding::create(['source' => 'transferegov', 'dedupe_hash' => 'h1', 'title' => 'Chamamento para projetos de convivência com crianças e adolescentes',
        'excerpt' => 'Apoio a projetos de assistência social para crianças', 'source_url' => 'https://exemplo.gov.br/edital', 'published_at' => now()->toDateString(),
        'keyword_matched' => 'chamamento', 'raw_payload' => [], 'status' => 'aprovado', 'areas' => ['assistência social', 'crianças'],
        'deadline' => now()->addDays(20)->toDateString(), 'value_total' => 150000]);
    RadarFinding::create(['source' => 'transferegov', 'dedupe_hash' => 'h2', 'title' => 'Edital vencido de crianças', 'excerpt' => 'crianças',
        'source_url' => 'https://exemplo.gov.br/velho', 'published_at' => now()->toDateString(), 'keyword_matched' => 'x', 'raw_payload' => [],
        'status' => 'aprovado', 'areas' => ['crianças'], 'deadline' => now()->subDay()->toDateString()]);

    Http::fake([
        'google.serper.dev/*' => Http::response(['organic' => [
            ['title' => 'Página no Facebook', 'link' => 'https://facebook.com/ongx', 'snippet' => 'x'],
            ['title' => 'Associação Sementes do Amanhã', 'link' => 'https://sementes.org.br', 'snippet' => 'Atendemos 120 crianças em situação de vulnerabilidade em Araraquara. Tel (16) 3333-4444'],
            ['title' => 'Notícia: ONGs da cidade', 'link' => 'https://jornal.com.br/noticia', 'snippet' => 'Matéria'],
            ['title' => 'Instituto Pequeno', 'link' => 'https://pequeno.org.br', 'snippet' => 'Instituto'],
            ['title' => 'Já conhecida', 'link' => 'https://www.jaconhecida.org.br/', 'snippet' => 'x'],
        ]]),
        'sementes.org.br*' => Http::response('<html><a href="mailto:contato@sementes.org.br">fale</a></html>'),
        '*' => Http::response('<html>sem email</html>'),
    ]);
    $this->answers = [
        sdrJson(['itens' => [
            ['i' => 0, 'organizacao' => true, 'tipo' => 'ong', 'nome' => 'Associação Sementes do Amanhã', 'cidade' => 'Araraquara', 'uf' => 'SP', 'areas' => ['assistência social', 'crianças'], 'nota' => 85, 'motivos' => ['Atende 120 crianças']],
            ['i' => 1, 'organizacao' => false, 'tipo' => 'outro', 'nota' => 10],
            ['i' => 2, 'organizacao' => true, 'tipo' => 'ong', 'nome' => 'Instituto Pequeno', 'nota' => 40],
        ]]),
        sdrJson(['canal' => 'email', 'assunto' => 'Um edital aberto para as crianças da Sementes', 'mensagem' => 'Olá, equipe da Sementes do Amanhã. Encontramos um chamamento aberto para projetos com crianças, com prazo em 20 dias. Para disputar, ajuda muito ter os atendimentos e as metas organizados.']),
    ];
    ($this->aiMock)();
    Http::preventStrayRequests(false);

    $stats = app(\App\Services\Sdr\SdrResearcher::class)->run($plan);
    expect($stats)->toMatchArray(['buscas' => 1, 'encontradas' => 3, 'qualificadas' => 1, 'preparadas' => 1]);

    $boa = SdrTarget::where('dedupe_key', 'site:sementes.org.br')->first();
    expect($boa->status)->toBe('preparado')->and($boa->email)->toBe('contato@sementes.org.br')->and($boa->phone)->toBe('(16) 3333-4444')
        ->and($boa->city)->toBe('Araraquara')->and($boa->score)->toBe(85)
        ->and($boa->diagnosis)->toHaveCount(1)->and($boa->diagnosis[0]['titulo'])->toContain('convivência')
        ->and($boa->approach_channel)->toBe('email')
        ->and($boa->approach_body)->toContain('José Lopes Nei')->toContain('responder "sair"')->toContain('vivensi.app.br/conversar');
    expect(SdrTarget::where('dedupe_key', 'site:jornal.com.br')->first()->status)->toBe('descartado')
        ->and(SdrTarget::where('dedupe_key', 'site:pequeno.org.br')->first()->discard_reason)->toContain('Nota 40')
        ->and(SdrTarget::where('name', 'like', '%Facebook%')->exists())->toBeFalse()
        ->and(SdrTarget::count())->toBe(4);
    // a IA de escrita recebeu os editais e foi proibida de inventar
    expect($this->prompts[1])->toContain('convivência com crianças')->and($this->prompts[1])->toContain('Abra com o presente');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evo.'));          // nada de WhatsApp para a organização

    // tela mostra para aprovar
    $this->actingAs($this->admin)->get(route('admin.sdr.index'))->assertOk()
        ->assertSee('Associação Sementes do Amanhã')->assertSee('Editais abertos que combinam com ela')->assertSee('Aprovar');
});

it('aprovar sem a caixa de prospecção não envia; marcar enviada leva ao funil; respondeu atualiza', function () {
    $t = SdrTarget::create(['kind' => 'ong', 'name' => 'ONG Teste', 'dedupe_key' => 'site:ongteste.org.br', 'email' => 'contato@ongteste.org.br',
        'status' => 'preparado', 'approach_channel' => 'email', 'approach_subject' => 'Assunto', 'approach_body' => 'Mensagem original com mais de vinte letras.']);

    $this->actingAs($this->admin)->post(route('admin.sdr.approve', $t->id), [
        'approach_channel' => 'email', 'approach_subject' => 'Assunto editado', 'approach_body' => 'Mensagem editada pelo Nei antes de aprovar.', 'email' => 'contato@ongteste.org.br',
    ])->assertSessionHas('success', fn ($m) => str_contains($m, 'Copie a mensagem'));
    $t->refresh();
    expect($t->status)->toBe('aprovado')->and($t->approach_body)->toBe('Mensagem editada pelo Nei antes de aprovar.')
        ->and(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);

    $this->actingAs($this->admin)->post(route('admin.sdr.sent', $t->id))->assertSessionHas('success');
    $t->refresh();
    $lead = SalesLead::find($t->sales_lead_id);
    expect($t->status)->toBe('enviado')->and($lead->stage->is_won)->toBeFalse()->and($lead->stage->is_lost)->toBeFalse()->and($lead->origin)->toBe('manual')
        ->and($lead->notes)->toContain('agente SDR');

    $this->actingAs($this->admin)->post(route('admin.sdr.replied', $t->id))->assertSessionHas('success');
    expect($t->fresh()->status)->toBe('respondeu')->and(SalesLead::count())->toBe(1);

    $outra = SdrTarget::create(['kind' => 'ong', 'name' => 'Outra', 'dedupe_key' => 'nome:outra', 'status' => 'preparado', 'approach_body' => 'x']);
    $this->actingAs($this->admin)->post(route('admin.sdr.discard', $outra->id))->assertSessionHas('success');
    expect($outra->fresh()->status)->toBe('descartado');
});

it('com a caixa de prospecção configurada, aprovar envia o e-mail e respeita o limite do dia', function () {
    config(['sdr.mailer' => 'array', 'sdr.from_address' => 'nei@prospeccao-vivensi.com.br', 'sdr.daily_send_limit' => 1]);
    $mk = fn ($n) => SdrTarget::create(['kind' => 'ong', 'name' => "ONG {$n}", 'dedupe_key' => "nome:ong{$n}", 'email' => "contato@ong{$n}.org.br",
        'status' => 'preparado', 'approach_channel' => 'email', 'approach_subject' => 'Assunto', 'approach_body' => 'Mensagem com mais de vinte letras.']);
    [$a, $b] = [$mk(1), $mk(2)];
    $post = fn ($t) => $this->actingAs($this->admin)->post(route('admin.sdr.approve', $t->id), ['approach_channel' => 'email', 'approach_subject' => 'Oi', 'approach_body' => 'Mensagem com mais de vinte letras.']);

    $post($a)->assertSessionHas('success', fn ($m) => str_contains($m, 'E-mail enviado'));
    $msgs = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    expect($msgs)->toHaveCount(1)->and($a->fresh()->status)->toBe('enviado');
    $sent = $msgs[0]->getOriginalMessage();
    expect($sent->getTo()[0]->getAddress())->toBe('contato@ong1.org.br')->and($sent->getFrom()[0]->getAddress())->toBe('nei@prospeccao-vivensi.com.br');

    $post($b)->assertSessionHas('error', fn ($m) => str_contains($m, 'Limite'));
    expect($b->fresh()->status)->toBe('aprovado');
});

it('contatos novos ganham o próximo passo focado na dor; ganhos e os do próprio agente ficam fora', function () {
    $novo = SalesLead::create(['name' => 'Maria', 'company' => 'Casa Esperança', 'phone' => '16999998888', 'stage_id' => $this->stage->id, 'origin' => 'manual', 'notes' => 'Veio do anúncio']);
    SalesLead::create(['name' => 'Ganho', 'stage_id' => $this->won->id, 'origin' => 'manual']);
    $doAgente = SalesLead::create(['name' => 'Do agente', 'stage_id' => $this->stage->id, 'origin' => 'manual']);
    SdrTarget::create(['kind' => 'ong', 'name' => 'Do agente', 'dedupe_key' => 'nome:do agente', 'status' => 'enviado', 'sales_lead_id' => $doAgente->id]);
    $this->answers = [sdrJson(['canal' => 'whatsapp', 'assunto' => '', 'mensagem' => 'Oi, Maria! Obrigado por falar com a gente. Como vocês organizam hoje os atendimentos e as famílias da Casa Esperança?'])];
    ($this->aiMock)();

    expect(app(\App\Services\Sdr\SdrLeadReview::class)->run(null))->toBe(1);
    $t = SdrTarget::where('sales_lead_id', $novo->id)->first();
    expect($t->kind)->toBe('lead')->and($t->status)->toBe('preparado')->and($t->approach_channel)->toBe('whatsapp')
        ->and($t->approach_body)->not->toContain('responder "sair"')
        ->and($this->prompts[0])->toContain('JÁ entrou em contato')->and($this->prompts[0])->toContain('Não comece vendendo');
    expect(app(\App\Services\Sdr\SdrLeadReview::class)->run(null))->toBe(0);   // não repete

    $this->actingAs($this->admin)->post(route('admin.sdr.approve', $t->id), ['approach_channel' => 'whatsapp', 'approach_body' => $t->approach_body])->assertSessionHas('success');
    $this->actingAs($this->admin)->get(route('admin.sdr.index'))->assertSee('Abrir no WhatsApp')->assertSee('wa.me/5516999998888', false);
});

it('o dia e a semana do agente: desligado não faz nada; ligado manda o resumo no WhatsApp e o relatório por e-mail', function () {
    SystemSetting::setValue('bot_enabled', '1', 'bot');
    SystemSetting::setValue('bot_instance_name', 'vivensi-bot', 'bot');
    config(['whatsapp.evolution_global_key' => 'evo-key']);
    Http::fake(['*' => Http::response(['key' => ['id' => 'x']], 200)]);
    $this->answers = [];
    ($this->aiMock)();

    (new SdrDailyJob())->handle(app(\App\Services\Sdr\SdrAgent::class));
    expect(SdrAction::count())->toBe(0);

    SystemSetting::setValue('sdr_enabled', '1', 'sdr');
    (new SdrDailyJob())->handle(app(\App\Services\Sdr\SdrAgent::class));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendText') && str_contains((string) json_encode($r->data()), 'montar o plano'));
    Http::assertSent(fn ($r) => str_contains((string) json_encode($r->data()), '5516957829177'));      // número dos relatórios
    Http::assertNotSent(fn ($r) => str_contains((string) json_encode($r->data()), '5516999990000'));

    config(['mail.from.address' => 'nao-responda@vivensi.app.br', 'mail.from.name' => 'Vivensi']);
    $this->answers = [$this->planJson];
    ($this->aiMock)();
    (new SdrWeeklyJob())->handle(app(\App\Services\Sdr\SdrAgent::class));
    expect(SdrPlan::where('status', 'aprovado')->count())->toBe(1);
    $mails = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    expect($mails)->toHaveCount(1)->and($mails[0]->getOriginalMessage()->getSubject())->toBe('Agente SDR: relatório da semana')
        ->and($mails[0]->getOriginalMessage()->getTextBody())->toContain('Atacar ONGs');

    // ligar/desligar pela tela
    $this->actingAs($this->admin)->post(route('admin.sdr.toggle'), ['enabled' => 0])->assertSessionHas('success');
    expect(\App\Services\Sdr\SdrAgent::enabled())->toBeFalse();
});

it('quem não respondeu ganha até 2 retornos, com intervalo, sem chamar a IA à toa', function () {
    $mk = fn ($name, $days, $fu = 0) => SdrTarget::create(['kind' => 'ong', 'name' => $name, 'dedupe_key' => 'nome:' . $name, 'status' => 'enviado',
        'email' => 'a@b.org', 'approach_channel' => 'email', 'approach_subject' => 'Editais para vocês', 'followups' => $fu,
        'approach_body' => "Olá, mensagem original sobre o edital de convivência.\n\n" . config('sdr.signature'), 'sent_at' => now()->subDays($days)]);
    $due = $mk('Vencida', 5);
    $mk('Recente', 2);
    $mk('Já teve dois', 9, 2);
    $this->answers = [sdrJson(['mensagem' => 'Oi! Saiu mais um chamamento com prazo curto que combina com vocês. Como fazem hoje o controle das crianças atendidas?'])];
    ($this->aiMock)();

    expect(app(\App\Services\Sdr\SdrFollowUps::class)->run())->toBe(1)->and($this->prompts)->toHaveCount(1);
    $due->refresh();
    expect($due->status)->toBe('preparado')->and($due->followups)->toBe(1)->and($due->approach_subject)->toBe('Re: Editais para vocês')
        ->and($due->approach_body)->toContain('José Lopes Nei')->toContain('responder "sair"')
        ->and($this->prompts[0])->toContain('mensagem original sobre o edital')->and($this->prompts[0])->not->toContain('Fundador da Vivensi');
    $this->actingAs($this->admin)->get(route('admin.sdr.index'))->assertSee('Retorno 1: ainda não respondeu');

    // enviado de novo: o próximo retorno só depois do intervalo
    $this->actingAs($this->admin)->post(route('admin.sdr.sent', $due->id));
    expect(app(\App\Services\Sdr\SdrFollowUps::class)->run())->toBe(0);
});

it('relatórios vão para o número escolhido; contatos novos ao longo do dia avisam no WhatsApp', function () {
    $this->actingAs($this->admin)->post(route('admin.sdr.settings'), ['report_phones' => 'abc'])->assertSessionHas('error');
    $this->actingAs($this->admin)->post(route('admin.sdr.settings'), ['report_phones' => '16 95782-9177, (16) 3333-4444'])
        ->assertSessionHas('success', fn ($m) => str_contains($m, '(16) 95782-9177') && str_contains($m, '(16) 3333-4444'));
    expect(\App\Services\Sdr\SdrNotifier::reportPhones())->toBe(['5516957829177', '551633334444']);
    $this->actingAs($this->admin)->get(route('admin.sdr.index'))->assertSee('(16) 95782-9177, (16) 3333-4444', false);

    SystemSetting::setValue('sdr_enabled', '1', 'sdr');
    SystemSetting::setValue('bot_enabled', '1', 'bot');
    SystemSetting::setValue('bot_instance_name', 'vivensi-bot', 'bot');
    config(['whatsapp.evolution_global_key' => 'evo-key']);
    Http::fake(['*' => Http::response(['key' => ['id' => 'x']], 200)]);
    SalesLead::create(['name' => 'Ana', 'company' => 'Lar Feliz', 'stage_id' => $this->stage->id, 'origin' => 'manual']);
    $this->answers = [sdrJson(['canal' => 'whatsapp', 'mensagem' => 'Oi, Ana! Obrigado pelo contato. Como vocês organizam hoje as famílias atendidas no Lar Feliz?'])];
    ($this->aiMock)();
    (new \App\Jobs\Sdr\SdrLeadsJob())->handle(app(\App\Services\Sdr\SdrAgent::class));
    Http::assertSent(fn ($r) => str_contains((string) json_encode($r->data()), '5516957829177') && str_contains((string) json_encode($r->data()), 'contato(s) novo(s)'));
    Http::assertSent(fn ($r) => str_contains((string) json_encode($r->data()), '551633334444'));
});

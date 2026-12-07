<?php

namespace Tests\Feature\StrategyRoom;

use App\Jobs\AnswerStrategyQuestionJob;
use App\Jobs\RunStrategyDebateJob;
use App\Models\KanbanCard;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StrategyRoom\ChiefStrategistAgentService;
use App\Services\StrategyRoom\PromptRules;
use App\Services\StrategyRoom\StrategyLabels;
use App\Services\TenantContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Sala de Estratégia — diálogo com o gestor: pauta, perguntas depois da
 * reunião, ações aprovadas/descartadas e textos legíveis.
 */
class StrategyRoomDialogTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['strategy_room.enabled' => true]);

        $this->tenant = Tenant::factory()->create();
        $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo']);
    }

    private function concluded(array $extra = []): StrategySession
    {
        $session = StrategySession::create(array_merge([
            'tenant_id'    => $this->tenant->id,
            'trigger_type' => 'manual_ui',
            'status'       => 'concluida',
        ], $extra));

        StrategyMessage::create([
            'tenant_id' => $this->tenant->id, 'strategy_session_id' => $session->id,
            'agent' => 'financeiro', 'content' => 'Baseado no `saldo_mes`, o caixa está positivo.',
            'facts_used' => ['saldo_mes', 'tool:frequencia_e_evasao'], 'confidence' => 'alta',
        ]);
        StrategyMessage::create([
            'tenant_id' => $this->tenant->id, 'strategy_session_id' => $session->id,
            'agent' => 'estrategista_chefe', 'content' => 'Como a Olga mostrou, o caixa está positivo.',
            'facts_used' => ['financeiro'], 'confidence' => 'alta',
        ]);

        return $session;
    }

    private function withActions(): StrategySession
    {
        return $this->concluded(['proposed_action' => [
            'titulo' => 'Revisar orçamento', 'descricao' => 'Olga apontou gasto alto.',
            'acoes'  => [
                ['titulo' => 'Revisar orçamento', 'descricao' => 'Olga apontou gasto alto.', 'prazo_dias' => 7, 'area' => 'financeiro', 'status' => 'proposta'],
                ['titulo' => 'Ligar para doadores', 'descricao' => 'Retomar contato.', 'prazo_dias' => 14, 'area' => 'mobilizacao', 'status' => 'proposta'],
            ],
        ]]);
    }

    /** @test */
    public function convoca_reuniao_com_pauta(): void
    {
        Bus::fake([RunStrategyDebateJob::class]);

        $this->actingAs($this->user)
            ->post(route('strategy-room.store'), ['agenda' => 'Como fechar o ano no azul?'])
            ->assertRedirect();

        $session = StrategySession::where('tenant_id', $this->tenant->id)->latest('id')->first();
        $this->assertSame('Como fechar o ano no azul?', $session->agenda);
        Bus::assertDispatched(RunStrategyDebateJob::class);
    }

    /** @test */
    public function pauta_longa_demais_e_recusada(): void
    {
        Bus::fake([RunStrategyDebateJob::class]);

        $this->actingAs($this->user)
            ->post(route('strategy-room.store'), ['agenda' => str_repeat('a', 501)])
            ->assertSessionHasErrors('agenda');

        Bus::assertNotDispatched(RunStrategyDebateJob::class);
    }

    /** @test */
    public function pergunta_do_gestor_vira_fala_e_vai_para_a_fila(): void
    {
        Bus::fake([AnswerStrategyQuestionJob::class]);
        $session = $this->concluded();

        $this->actingAs($this->user)
            ->post(route('strategy-room.ask', $session), ['agent' => 'financeiro', 'question' => 'E se cortarmos o evento?'])
            ->assertRedirect();

        $q = StrategyMessage::where('strategy_session_id', $session->id)->where('agent', 'gestor')->first();
        $this->assertSame('E se cortarmos o evento?', $q->content);
        $this->assertSame(['para:financeiro'], $q->facts_used);
        $this->assertSame('em_andamento', $session->fresh()->status);

        Bus::assertDispatched(AnswerStrategyQuestionJob::class, fn ($job) => $job->agent === 'financeiro'
            && $job->sessionId === $session->id && $job->question === 'E se cortarmos o evento?');
    }

    /** @test */
    public function nao_aceita_pergunta_com_a_reuniao_em_andamento_nem_acima_do_limite(): void
    {
        Bus::fake([AnswerStrategyQuestionJob::class]);

        $rodando = StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'em_andamento']);
        $this->actingAs($this->user)
            ->post(route('strategy-room.ask', $rodando), ['agent' => 'financeiro', 'question' => 'Pergunta?'])
            ->assertSessionHas('error');

        $cheia = $this->concluded();
        for ($i = 0; $i < 10; $i++) {
            StrategyMessage::create([
                'tenant_id' => $this->tenant->id, 'strategy_session_id' => $cheia->id,
                'agent' => 'gestor', 'content' => "Pergunta {$i}", 'facts_used' => ['para:financeiro'], 'confidence' => 'alta',
            ]);
        }
        $this->actingAs($this->user)
            ->post(route('strategy-room.ask', $cheia), ['agent' => 'financeiro', 'question' => 'Mais uma?'])
            ->assertSessionHas('error');

        Bus::assertNotDispatched(AnswerStrategyQuestionJob::class);
    }

    /** @test */
    public function pergunta_para_agente_invalido_ou_de_outra_organizacao_e_bloqueada(): void
    {
        Bus::fake([AnswerStrategyQuestionJob::class]);
        $session = $this->concluded();

        $this->actingAs($this->user)
            ->post(route('strategy-room.ask', $session), ['agent' => 'gestor', 'question' => 'Oi?'])
            ->assertSessionHasErrors('agent');

        $outro = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'role' => 'ngo']);
        $status = $this->actingAs($outro)
            ->post(route('strategy-room.ask', $session), ['agent' => 'financeiro', 'question' => 'Oi?'])
            ->getStatusCode();
        $this->assertContains($status, [403, 404]);

        Bus::assertNotDispatched(AnswerStrategyQuestionJob::class);
    }

    /** @test */
    public function aprovar_acao_cria_card_com_titulo_ajustado_e_prazo(): void
    {
        $session = $this->withActions();

        $this->actingAs($this->user)
            ->post(route('strategy-room.decide-action', [$session->id, 1]), [
                'decision' => 'aprovar', 'titulo' => 'Ligar para os 10 maiores doadores', 'prazo_dias' => 10,
            ])->assertRedirect();

        $card = KanbanCard::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->first();
        $this->assertSame('Ligar para os 10 maiores doadores', $card->title);
        $this->assertSame(now()->addDays(10)->toDateString(), $card->due_date->toDateString());
        $this->assertSame(1, $card->meta['strategy_action']);

        $acoes = $session->fresh()->proposed_action['acoes'];
        $this->assertSame('aprovada', $acoes[1]['status']);
        $this->assertSame($card->id, $acoes[1]['card_id']);
        $this->assertSame('proposta', $acoes[0]['status']);

        // Aprovar de novo não duplica.
        $this->actingAs($this->user)
            ->post(route('strategy-room.decide-action', [$session->id, 1]), ['decision' => 'aprovar']);
        $this->assertSame(1, KanbanCard::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count());
    }

    /** @test */
    public function descartar_acao_nao_cria_card(): void
    {
        $session = $this->withActions();

        $this->actingAs($this->user)
            ->post(route('strategy-room.decide-action', [$session->id, 0]), ['decision' => 'descartar'])
            ->assertRedirect();

        $this->assertSame('descartada', $session->fresh()->proposed_action['acoes'][0]['status']);
        $this->assertSame(0, KanbanCard::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count());

        $this->actingAs($this->user)
            ->post(route('strategy-room.decide-action', [$session->id, 9]), ['decision' => 'aprovar'])
            ->assertNotFound();
    }

    /** @test */
    public function tela_mostra_pauta_pergunta_acoes_e_texto_sem_codigos(): void
    {
        $session = $this->withActions();
        $session->update(['agenda' => 'Como fechar o ano no azul?']);
        StrategyMessage::create([
            'tenant_id' => $this->tenant->id, 'strategy_session_id' => $session->id,
            'agent' => 'gestor', 'content' => 'Olga, dá para cortar o evento?', 'facts_used' => ['para:financeiro'], 'confidence' => 'alta',
        ]);

        $html = $this->actingAs($this->user)
            ->get(route('strategy-room.show', $session))
            ->assertOk()
            ->assertSee('Como fechar o ano no azul?')
            ->assertSee('Olga, dá para cortar o evento?')
            ->assertSee('Aprovar e criar tarefa')
            ->assertSee('<input type="hidden" name="decision" value="aprovar">', false)
            ->assertSee('Converse com a diretoria')
            ->assertSee('saldo do mês')
            ->assertSee('frequência e evasão')
            ->getContent();

        $this->assertStringNotContainsString('`saldo_mes`', $html);
    }

    /** @test */
    public function rotulos_legiveis_e_html_escapado(): void
    {
        $this->assertSame('saldo do mês', StrategyLabels::fact('saldo_mes'));
        $this->assertSame('disparos de WhatsApp', StrategyLabels::fact('tool:metricas_whatsapp_broadcasts'));
        $this->assertSame('edital #12', StrategyLabels::fact('edital:12'));
        $this->assertSame('Olga', StrategyLabels::fact('financeiro'));
        $this->assertSame('algo novo', StrategyLabels::fact('algo_novo'));

        $html = StrategyLabels::renderContent('<script>x</script> pelo `receita_mes`');
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('<strong>receita do mês</strong>', $html);
    }

    /** @test */
    public function pauta_e_pergunta_vao_para_o_agente_como_dado(): void
    {
        $turn = PromptRules::userTurn('Analise.', 'Fechar <o ano>', 'E o caixa?', 'Olga (Financeiro): positivo');

        $this->assertStringContainsString('<pauta>', $turn);
        $this->assertStringContainsString('Fechar ‹o ano›', $turn);
        $this->assertStringContainsString('<pergunta>', $turn);
        $this->assertStringContainsString('Olga (Financeiro): positivo', $turn);
        $this->assertSame('Analise.', PromptRules::userTurn('Analise.'));
    }

    /** @test */
    public function receita_do_mes_nao_soma_o_mesmo_mes_de_outro_ano(): void
    {
        Transaction::create(['tenant_id' => $this->tenant->id, 'description' => 'Este mês', 'amount' => 100, 'type' => 'income', 'status' => 'paid', 'date' => now()->toDateString()]);
        Transaction::create(['tenant_id' => $this->tenant->id, 'description' => 'Ano passado', 'amount' => 900, 'type' => 'income', 'status' => 'paid', 'date' => now()->subYear()->toDateString()]);

        $ctx = app(TenantContextService::class)->for($this->tenant->id);

        $this->assertEquals(100.0, $ctx['income']);
    }

    /** @test */
    public function bruce_propoe_ate_tres_acoes_com_prazo(): void
    {
        SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');
        $session = $this->concluded(['status' => 'em_andamento', 'agenda' => 'Como fechar o ano?']);
        StrategyMessage::where('strategy_session_id', $session->id)->where('agent', 'estrategista_chefe')->delete();

        Http::fake(['api.deepseek.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'fala'   => 'Como a Olga mostrou, o caixa está positivo.',
            'acoes'  => [
                ['titulo' => 'Revisar orçamento', 'descricao' => 'Gasto alto.', 'prazo_dias' => 7, 'area' => 'financeiro'],
                ['titulo' => 'Ligar para doadores', 'descricao' => 'Retomar.', 'prazo_dias' => 500, 'area' => 'xyz'],
                ['titulo' => 'Terceira', 'descricao' => '', 'prazo_dias' => 30, 'area' => 'programas'],
                ['titulo' => 'Quarta não entra', 'descricao' => '', 'prazo_dias' => 3, 'area' => 'programas'],
            ],
            'fatos_usados' => [],
            'confianca'    => 'alta',
        ])]]]])]);

        $out = app(ChiefStrategistAgentService::class)->synthesize($session->id);
        $this->assertArrayNotHasKey('error', $out);

        $proposed = $session->fresh()->proposed_action;
        $this->assertCount(3, $proposed['acoes']);
        $this->assertSame('Revisar orçamento', $proposed['titulo']);
        $this->assertSame(14, $proposed['acoes'][1]['prazo_dias']); // prazo fora da faixa → padrão
        $this->assertNull($proposed['acoes'][1]['area']);
        $this->assertSame('proposta', $proposed['acoes'][2]['status']);

        // Citou a Olga pelo nome → conta como referência ao Financeiro.
        $chefe = StrategyMessage::where('strategy_session_id', $session->id)->where('agent', 'estrategista_chefe')->first();
        $this->assertContains('financeiro', $chefe->facts_used);

        Http::assertSent(fn ($req) => str_contains(json_encode($req->data()), 'Como fechar o ano?'));
    }

    /** @test */
    public function resposta_do_bruce_e_gravada_e_reuniao_volta_a_concluida(): void
    {
        SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');
        $session = $this->concluded(['status' => 'em_andamento']);

        Http::fake(['api.deepseek.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'fala' => 'Pergunte à Olga: ela tem o número.', 'fatos_usados' => ['financeiro'], 'confianca' => 'media',
        ])]]]])]);

        (new AnswerStrategyQuestionJob($this->tenant->id, $session->id, 'estrategista_chefe', 'Quanto temos em caixa?'))->handle();

        $last = StrategyMessage::where('strategy_session_id', $session->id)->latest('id')->first();
        $this->assertSame('estrategista_chefe', $last->agent);
        $this->assertSame('Pergunte à Olga: ela tem o número.', $last->content);
        $this->assertSame('concluida', $session->fresh()->status);
    }

    /** @test */
    public function se_a_ia_falhar_a_pergunta_recebe_aviso_e_a_reuniao_fecha(): void
    {
        $session = $this->concluded(['status' => 'em_andamento']);
        // Sem chave de IA configurada → erro controlado.

        (new AnswerStrategyQuestionJob($this->tenant->id, $session->id, 'estrategista_chefe', 'Quanto temos?'))->handle();

        $last = StrategyMessage::where('strategy_session_id', $session->id)->latest('id')->first();
        $this->assertSame('baixa', $last->confidence);
        $this->assertSame(['sistema:falha'], $last->facts_used);
        $this->assertStringContainsString('Não consegui', $last->content);
        $this->assertSame('concluida', $session->fresh()->status);
    }
}

<?php

namespace Tests\Feature\StrategyRoom;

use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\KanbanColumn;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\KanbanService;
use App\Services\StrategyRoom\ChiefStrategistAgentService;
use App\Services\StrategyRoom\DebateReactionService;
use App\Services\StrategyRoom\FinancialAgentService;
use App\Services\StrategyRoom\IntelligenceAgentService;
use App\Services\StrategyRoom\MobilizationAgentService;
use App\Services\StrategyRoom\ProgramsAgentService;
use App\Services\StrategyRoom\PromptRules;
use App\Services\StrategyRoom\StrategyDebateOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * Sala de Estratégia — pacote 3: rodada de debate, memória da reunião
 * anterior e estilo das falas (curtas, R$ antes do número).
 */
class StrategyRoomDebateTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['strategy_room.enabled' => true]);
        SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');

        $this->tenant = Tenant::factory()->create();
        $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo']);
    }

    private function fala(StrategySession $s, string $agent, string $content, array $facts = [], string $conf = 'alta'): StrategyMessage
    {
        return StrategyMessage::create([
            'tenant_id' => $this->tenant->id, 'strategy_session_id' => $s->id,
            'agent' => $agent, 'content' => $content, 'facts_used' => $facts, 'confidence' => $conf,
        ]);
    }

    private function fakeAi(array $json): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode($json)]]]])]);
    }

    private function mkSession(array $extra = []): StrategySession
    {
        return StrategySession::create(array_merge([
            'tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'em_andamento',
        ], $extra));
    }

    /** @test */
    public function reacao_grava_fala_curta_ligada_a_colega(): void
    {
        $s = $this->mkSession();
        $this->fala($s, 'financeiro', 'Caixa positivo.');
        $this->fala($s, 'inteligencia', 'Dois editais abertos.');

        // O modelo devolve o NOME da colega e uma posição inválida.
        $this->fakeAi(['fala' => 'Concordo com a Maria: o edital cobre o projeto.', 'sobre' => 'Maria', 'posicao' => 'apoia', 'confianca' => 'alta']);

        $r = app(DebateReactionService::class)->react($s->id, 'financeiro');

        $this->assertArrayNotHasKey('error', $r);
        $m = StrategyMessage::find($r['message_id']);
        $this->assertSame('financeiro', $m->agent);
        $this->assertSame(['inteligencia', 'reacao:complementa'], $m->facts_used);
        $this->assertTrue(DebateReactionService::isReaction($m));

        // A conversa vai para a IA com os nomes das pessoas.
        Http::assertSent(fn ($req) => str_contains(json_encode($req->data(), JSON_UNESCAPED_UNICODE), 'Maria (Inteligência): Dois editais abertos.'));
    }

    /** @test */
    public function reacao_sem_colegas_nao_chama_a_ia(): void
    {
        Http::fake();
        $s = $this->mkSession();
        $this->fala($s, 'financeiro', 'Caixa positivo.');

        $this->assertArrayHasKey('error', app(DebateReactionService::class)->react($s->id, 'financeiro'));
        Http::assertNothingSent();
    }

    /** @test */
    public function orquestrador_faz_a_rodada_de_debate_so_com_quem_falou(): void
    {
        $fin = Mockery::mock(FinancialAgentService::class);    $fin->shouldReceive('speak')->once()->andReturn(['message_id' => 1]);
        $int = Mockery::mock(IntelligenceAgentService::class); $int->shouldReceive('speak')->once()->andReturn(['error' => 'falhou']);
        $mob = Mockery::mock(MobilizationAgentService::class); $mob->shouldReceive('speak')->once()->andReturn(['message_id' => 2]);
        $pro = Mockery::mock(ProgramsAgentService::class);     $pro->shouldReceive('speak')->once()->andReturn(['message_id' => 3]);
        $chefe = Mockery::mock(ChiefStrategistAgentService::class); $chefe->shouldReceive('synthesize')->once()->andReturn(['session_id' => 1]);

        $debate = Mockery::mock(DebateReactionService::class);
        $debate->shouldReceive('react')->times(3)->withArgs(fn ($sid, $agent) => in_array($agent, ['financeiro', 'mobilizacao', 'programas'], true))
            ->andReturn(['message_id' => 9]);

        $orq = new StrategyDebateOrchestrator($fin, $int, $mob, $pro, $chefe, $debate);
        $out = $orq->run($this->tenant->id, $this->mkSession()->id);

        $this->assertNotNull($out['programas']);
    }

    /** @test */
    public function rodada_de_debate_pode_ser_desligada(): void
    {
        config(['strategy_room.debate_round' => false]);
        $fin = Mockery::mock(FinancialAgentService::class);    $fin->shouldReceive('speak')->andReturn(['message_id' => 1]);
        $int = Mockery::mock(IntelligenceAgentService::class); $int->shouldReceive('speak')->andReturn(['message_id' => 2]);
        $mob = Mockery::mock(MobilizationAgentService::class); $mob->shouldReceive('speak')->andReturn(['message_id' => 3]);
        $pro = Mockery::mock(ProgramsAgentService::class);     $pro->shouldReceive('speak')->andReturn(['message_id' => 4]);
        $chefe = Mockery::mock(ChiefStrategistAgentService::class); $chefe->shouldReceive('synthesize')->andReturn(['session_id' => 1]);
        $debate = Mockery::mock(DebateReactionService::class); $debate->shouldNotReceive('react');

        (new StrategyDebateOrchestrator($fin, $int, $mob, $pro, $chefe, $debate))->run($this->tenant->id, $this->mkSession()->id);
        $this->addToAssertionCount(1);
    }

    /** @test */
    public function bruce_lembra_a_reuniao_anterior_e_ve_as_reacoes(): void
    {
        // Reunião anterior: 1 ação aprovada e concluída no Kanban, 1 descartada, 1 nunca decidida.
        $board  = app(KanbanService::class)->ensureDefaultBoard($this->tenant, $this->user);
        $feito  = KanbanColumn::withoutGlobalScopes()->where('board_id', $board->id)->where('name', 'like', 'Conclu%')->first();
        $card   = KanbanCard::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id, 'board_id' => $board->id, 'column_id' => $feito->id,
            'title' => 'Revisar orçamento', 'position' => 1,
        ]);
        $this->mkSession([
            'status' => 'concluida', 'agenda' => 'Como fechar o ano?',
            'proposed_action' => ['titulo' => 'Revisar orçamento', 'acoes' => [
                ['titulo' => 'Revisar orçamento', 'status' => 'aprovada', 'card_id' => $card->id],
                ['titulo' => 'Fazer bazar', 'status' => 'descartada'],
                ['titulo' => 'Ligar para doadores', 'status' => 'proposta'],
            ]],
        ]);

        $s = $this->mkSession(['agenda' => 'Onde buscar recursos?']);
        $this->fala($s, 'financeiro', 'Caixa positivo.');
        $this->fala($s, 'inteligencia', 'Dois editais abertos.');
        $this->fala($s, 'financeiro', 'Discordo da Maria: falta contrapartida.', ['inteligencia', 'reacao:discorda']);

        $this->fakeAi(['fala' => 'Na última reunião a revisão do orçamento foi concluída.', 'acoes' => [['titulo' => 'Inscrever no edital', 'descricao' => 'x', 'prazo_dias' => 10, 'area' => 'inteligencia']], 'fatos_usados' => ['financeiro'], 'confianca' => 'media']);

        app(ChiefStrategistAgentService::class)->synthesize($s->id);

        Http::assertSent(function ($req) {
            $body = json_encode($req->data(), JSON_UNESCAPED_UNICODE);
            return str_contains($body, 'REUNIAO ANTERIOR')
                && str_contains($body, 'Como fechar o ano?')
                && str_contains($body, 'CONCLUIDA no Kanban')
                && str_contains($body, 'o gestor descartou')
                && str_contains($body, 'o gestor nao decidiu')
                && str_contains($body, 'REACAO no debate (discorda de Maria)');
        });
    }

    /** @test */
    public function primeira_reuniao_nao_tem_memoria(): void
    {
        $s = $this->mkSession();
        $this->fala($s, 'financeiro', 'Caixa positivo.');
        $this->fakeAi(['fala' => 'Ok.', 'acoes' => [['titulo' => 'Revisar', 'prazo_dias' => 7]], 'fatos_usados' => [], 'confianca' => 'media']);

        app(ChiefStrategistAgentService::class)->synthesize($s->id);

        Http::assertSent(fn ($req) => !str_contains(json_encode($req->data()), 'REUNIAO ANTERIOR'));
    }

    /** @test */
    public function tela_mostra_o_debate(): void
    {
        $s = $this->mkSession(['status' => 'concluida']);
        $this->fala($s, 'financeiro', 'Caixa positivo.');
        $this->fala($s, 'inteligencia', 'Dois editais abertos.');
        $this->fala($s, 'financeiro', 'Discordo da Maria: falta contrapartida.', ['inteligencia', 'reacao:discorda']);
        $this->fala($s, 'estrategista_chefe', 'Síntese.', ['financeiro']);

        $this->actingAs($this->user)->get(route('strategy-room.show', $s))
            ->assertOk()
            ->assertSee('Debate')
            ->assertSee('Discorda da Maria')
            ->assertSee('falta contrapartida');
    }

    /** @test */
    public function regras_de_estilo_vao_em_todo_prompt(): void
    {
        $p = PromptRules::withLanguage('Prompt.');
        $this->assertStringContainsString('90 palavras', $p);
        $this->assertStringContainsString('R$ 1.234,56', $p);
    }
}

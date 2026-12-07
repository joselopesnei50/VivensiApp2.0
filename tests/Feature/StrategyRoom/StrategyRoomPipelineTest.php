<?php

namespace Tests\Feature\StrategyRoom;

use App\Jobs\FinishStrategyDebateJob;
use App\Jobs\RunStrategyDebateJob;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StrategyRoom\ChiefStrategistAgentService;
use App\Services\StrategyRoom\DebateReactionService;
use App\Services\StrategyRoom\StrategyDebateOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\TestCase;

/**
 * Sala de Estratégia — reunião em duas fases (falas / debate + síntese) e
 * o botão "Pedir a síntese de novo".
 */
class StrategyRoomPipelineTest extends TestCase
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

    private function mkSession(string $status = 'em_andamento'): StrategySession
    {
        return StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => $status]);
    }

    private function fala(StrategySession $s, string $agent, array $facts = []): void
    {
        StrategyMessage::create([
            'tenant_id' => $this->tenant->id, 'strategy_session_id' => $s->id,
            'agent' => $agent, 'content' => "Fala de {$agent}.", 'facts_used' => $facts, 'confidence' => 'media',
        ]);
    }

    /** @test */
    public function job_das_falas_passa_o_debate_e_a_sintese_para_outro_job(): void
    {
        Bus::fake([FinishStrategyDebateJob::class]);
        $s = $this->mkSession();

        $orq = Mockery::mock(StrategyDebateOrchestrator::class);
        $orq->shouldReceive('runAgents')->once()->andReturn([
            'financeiro' => ['message_id' => 1], 'inteligencia' => null, 'mobilizacao' => ['message_id' => 2], 'programas' => null,
        ]);
        $orq->shouldNotReceive('finish');

        (new RunStrategyDebateJob($this->tenant->id, $s->id))->handle($orq);

        Bus::assertDispatched(FinishStrategyDebateJob::class, fn ($j) => $j->sessionId === $s->id
            && $j->falaram === ['financeiro', 'mobilizacao'] && $j->withDebate === true);
        $this->assertSame('em_andamento', $s->fresh()->status);
    }

    /** @test */
    public function sem_nenhuma_fala_a_reuniao_fecha_sem_chamar_o_bruce(): void
    {
        Bus::fake([FinishStrategyDebateJob::class]);
        $s = $this->mkSession();

        $orq = Mockery::mock(StrategyDebateOrchestrator::class);
        $orq->shouldReceive('runAgents')->andReturn(['financeiro' => null, 'inteligencia' => null, 'mobilizacao' => null, 'programas' => null]);

        (new RunStrategyDebateJob($this->tenant->id, $s->id))->handle($orq);

        Bus::assertNotDispatched(FinishStrategyDebateJob::class);
        $this->assertSame('concluida', $s->fresh()->status);
    }

    /** @test */
    public function fase_final_sem_debate_so_chama_o_bruce(): void
    {
        $s = $this->mkSession();
        $this->fala($s, 'financeiro');
        $this->fala($s, 'programas');

        $debate = Mockery::mock(DebateReactionService::class); $debate->shouldNotReceive('react');
        $chefe  = Mockery::mock(ChiefStrategistAgentService::class); $chefe->shouldReceive('synthesize')->once()->with($s->id)->andReturn(['session_id' => $s->id]);
        $this->app->instance(DebateReactionService::class, $debate);
        $this->app->instance(ChiefStrategistAgentService::class, $chefe);

        app(StrategyDebateOrchestrator::class)->finish($s->id, [], false);
        $this->addToAssertionCount(1);
    }

    /** @test */
    public function se_o_bruce_falha_a_reuniao_fecha_e_a_tela_oferece_tentar_de_novo(): void
    {
        $s = $this->mkSession();
        $this->fala($s, 'financeiro');
        $this->fala($s, 'inteligencia');

        $debate = Mockery::mock(DebateReactionService::class); $debate->shouldReceive('react')->andReturn(['error' => 'x']);
        $chefe  = Mockery::mock(ChiefStrategistAgentService::class); $chefe->shouldReceive('synthesize')->andReturn(['error' => 'timeout']);
        $this->app->instance(DebateReactionService::class, $debate);
        $this->app->instance(ChiefStrategistAgentService::class, $chefe);

        (new FinishStrategyDebateJob($this->tenant->id, $s->id, ['financeiro', 'inteligencia']))->handle(app(StrategyDebateOrchestrator::class));

        $this->assertSame('concluida', $s->fresh()->status);
        $this->actingAs($this->user)->get(route('strategy-room.show', $s))
            ->assertOk()
            ->assertSee('Pedir a síntese de novo');
    }

    /** @test */
    public function pedir_a_sintese_de_novo_nao_repete_o_debate(): void
    {
        Bus::fake([FinishStrategyDebateJob::class]);
        $s = $this->mkSession('concluida');
        $this->fala($s, 'financeiro');
        $this->fala($s, 'inteligencia');
        $this->fala($s, 'financeiro', ['inteligencia', 'reacao:concorda']);

        $this->actingAs($this->user)->post(route('strategy-room.resynthesize', $s))->assertRedirect();

        $this->assertSame('em_andamento', $s->fresh()->status);
        Bus::assertDispatched(FinishStrategyDebateJob::class, fn ($j) => $j->withDebate === false
            && $j->falaram === ['financeiro', 'inteligencia']);
    }

    /** @test */
    public function nao_pede_sintese_se_o_bruce_ja_falou_ou_a_reuniao_esta_rodando(): void
    {
        Bus::fake([FinishStrategyDebateJob::class]);

        $feita = $this->mkSession('concluida');
        $this->fala($feita, 'financeiro');
        $this->fala($feita, 'estrategista_chefe');
        $this->actingAs($this->user)->post(route('strategy-room.resynthesize', $feita));

        $rodando = $this->mkSession('em_andamento');
        $this->fala($rodando, 'financeiro');
        $this->actingAs($this->user)->post(route('strategy-room.resynthesize', $rodando))->assertSessionHas('error');

        Bus::assertNotDispatched(FinishStrategyDebateJob::class);
        $this->actingAs($this->user)->get(route('strategy-room.show', $feita))->assertDontSee('Pedir a síntese de novo');
    }
}

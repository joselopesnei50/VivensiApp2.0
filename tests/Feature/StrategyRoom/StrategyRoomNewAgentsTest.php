<?php

namespace Tests\Feature\StrategyRoom;

use App\Jobs\AnswerStrategyQuestionJob;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StrategyRoom\AttendanceAgentService;
use App\Services\StrategyRoom\ChiefStrategistAgentService;
use App\Services\StrategyRoom\DebateReactionService;
use App\Services\StrategyRoom\FinancialAgentService;
use App\Services\StrategyRoom\IntelligenceAgentService;
use App\Services\StrategyRoom\MarketingAgentService;
use App\Services\StrategyRoom\MobilizationAgentService;
use App\Services\StrategyRoom\ProgramsAgentService;
use App\Services\StrategyRoom\StrategyDebateOrchestrator;
use App\Services\StrategyRoom\StrategyLabels;
use App\Services\StrategyRoom\StrategyMinutesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * Cristiane e Noêmia na Sala de Estratégia: mesa, reunião em etapas,
 * perguntas, debate, síntese do Bruce e ata.
 */
class StrategyRoomNewAgentsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['strategy_room.enabled' => true]);
        SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');
        $this->tenant = Tenant::factory()->create(['type' => 'ngo', 'subscription_status' => 'active']);
        $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo']);
    }

    private function mkSession(string $status = 'em_andamento'): StrategySession
    {
        return StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => $status]);
    }

    private function fala(StrategySession $s, string $agent, string $content, array $facts = []): StrategyMessage
    {
        return StrategyMessage::create([
            'tenant_id' => $this->tenant->id, 'strategy_session_id' => $s->id,
            'agent' => $agent, 'content' => $content, 'facts_used' => $facts, 'confidence' => 'media',
        ]);
    }

    /** @test */
    public function equipe_e_etapas_por_modo(): void
    {
        $this->assertSame(
            [['financeiro', 'inteligencia', 'mobilizacao'], ['programas', 'marketing', 'atendimentos']],
            StrategyLabels::stages('institucional'),
        );
        $this->assertSame([['financeiro', 'inteligencia', 'mobilizacao', 'programas']], StrategyLabels::stages('negocio'));
        $this->assertSame(
            'Olga (Financeiro), Maria (Inteligência), Time Vibra (Mobilização), Sofia (Programas), Cristiane (Marketing e Captação) e Noêmia (Atendimentos)',
            StrategyLabels::teamLine('institucional'),
        );
        $this->assertSame('Concorda com a Noêmia', StrategyLabels::reactionLabel('concorda', 'atendimentos'));
        $this->assertSame('Discorda da Cristiane', StrategyLabels::reactionLabel('discorda', 'marketing'));
    }

    /** @test */
    public function orquestrador_roda_so_a_etapa_pedida_e_registra_quem_pulou(): void
    {
        $nao = fn ($class) => tap(Mockery::mock($class), fn ($m) => $m->shouldNotReceive('speak'));
        $pro = Mockery::mock(ProgramsAgentService::class);   $pro->shouldReceive('speak')->once()->andReturn(['message_id' => 1]);
        $mkt = Mockery::mock(MarketingAgentService::class);  $mkt->shouldReceive('speak')->once()->andReturn(['message_id' => 2]);
        $atd = Mockery::mock(AttendanceAgentService::class); $atd->shouldReceive('speak')->once()->andReturn(['skipped' => 'Sem atendimentos.']);

        $orq = new StrategyDebateOrchestrator(
            $nao(FinancialAgentService::class), $nao(IntelligenceAgentService::class), $nao(MobilizationAgentService::class),
            $pro, Mockery::mock(ChiefStrategistAgentService::class), Mockery::mock(DebateReactionService::class), $mkt, $atd,
        );
        $out = $orq->runAgents($this->tenant->id, $this->mkSession()->id, false, ['programas', 'marketing', 'atendimentos']);

        $this->assertNotNull($out['marketing']);
        $this->assertNull($out['atendimentos']);
        $this->assertSame([], $out['erros']);
        $this->assertSame('atendimentos', $out['pulados'][0]['agente']);
    }

    /** @test */
    public function container_monta_o_orquestrador_com_as_seis(): void
    {
        $orq = app(StrategyDebateOrchestrator::class);
        $speakers = (fn () => $this->speakers())->call($orq);

        $this->assertInstanceOf(MarketingAgentService::class, $speakers['marketing']);
        $this->assertInstanceOf(AttendanceAgentService::class, $speakers['atendimentos']);
    }

    /** @test */
    public function mesa_mostra_cristiane_e_noemia_so_no_modo_institucional(): void
    {
        $this->actingAs($this->user)->get(route('strategy-room.index'))
            ->assertOk()->assertSee('Cristiane')->assertSee('Noêmia')->assertSee('class="sr-mesa sr-mesa-6"', false);

        $mei  = Tenant::factory()->create(['type' => 'common', 'subscription_status' => 'active']);
        $dono = User::factory()->create(['tenant_id' => $mei->id, 'role' => 'ngo']);
        $this->actingAs($dono)->get(route('strategy-room.index'))
            ->assertOk()->assertDontSee('Cristiane')->assertDontSee('Noêmia')->assertDontSee('class="sr-mesa sr-mesa-6"', false);
    }

    /** @test */
    public function pergunta_para_noemia_vai_para_ela_e_negocio_nao_pode_perguntar(): void
    {
        Bus::fake([AnswerStrategyQuestionJob::class]);
        $s = $this->mkSession('concluida');
        $this->fala($s, 'atendimentos', 'Dois encaminhamentos sem retorno.');
        $this->fala($s, 'estrategista_chefe', 'Síntese.');

        $this->actingAs($this->user)->get(route('strategy-room.show', $s))
            ->assertOk()->assertSee('use o código (ex.: B-00042), nunca o nome', false);

        $this->actingAs($this->user)->post(route('strategy-room.ask', $s), ['agent' => 'atendimentos', 'question' => 'Qual caso olhar primeiro?'])
            ->assertRedirect();
        Bus::assertDispatched(AnswerStrategyQuestionJob::class, fn ($j) => $j->agent === 'atendimentos');

        $mei  = Tenant::factory()->create(['type' => 'common', 'subscription_status' => 'active']);
        $dono = User::factory()->create(['tenant_id' => $mei->id, 'role' => 'ngo']);
        $sm   = StrategySession::create(['tenant_id' => $mei->id, 'trigger_type' => 'manual_ui', 'status' => 'concluida']);
        $this->actingAs($dono)->post(route('strategy-room.ask', $sm), ['agent' => 'marketing', 'question' => 'E a campanha?'])
            ->assertSessionHasErrors('agent');
    }

    /** @test */
    public function job_de_pergunta_chama_a_cristiane(): void
    {
        $s = $this->mkSession();
        $mkt = Mockery::mock(MarketingAgentService::class);
        $mkt->shouldReceive('speak')->once()->with($this->tenant->id, $s->id, null, 'Qual campanha?')->andReturn(['message_id' => 1]);
        $this->app->instance(MarketingAgentService::class, $mkt);

        (new AnswerStrategyQuestionJob($this->tenant->id, $s->id, 'marketing', 'Qual campanha?'))->handle();
        $this->addToAssertionCount(1);
    }

    /** @test */
    public function bruce_conhece_a_equipe_nova_e_aceita_acao_da_noemia(): void
    {
        $s = $this->mkSession();
        $this->fala($s, 'financeiro', 'Caixa positivo.');
        $this->fala($s, 'atendimentos', 'Verificar o caso B-00003 com o Conselho Tutelar.');
        $this->fala($s, 'marketing', 'Complemento a Noemia: campanha de Natal.', ['atendimentos', 'reacao:complementa']);

        Http::fake(['api.deepseek.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'fala' => 'A Noemia trouxe um caso urgente e a Cristiane uma campanha.',
            'acoes' => [['titulo' => 'Verificar o caso com o Conselho Tutelar', 'descricao' => 'x', 'prazo_dias' => 3, 'area' => 'atendimentos']],
            'fatos_usados' => [],
            'confianca' => 'media',
        ])]]]])]);

        app(ChiefStrategistAgentService::class)->synthesize($s->id);

        Http::assertSent(function ($req) {
            $body = json_encode($req->data(), JSON_UNESCAPED_UNICODE);
            return str_contains($body, 'Cristiane (Marketing e Captação)')
                && str_contains($body, 'Noêmia (Atendimentos)')
                && str_contains($body, '\"atendimentos\"')
                && str_contains($body, 'REACAO no debate (complementa de Noêmia)');
        });
        $s->refresh();
        $this->assertSame('atendimentos', $s->proposed_action['acoes'][0]['area']);
        $chefe = StrategyMessage::where('agent', 'estrategista_chefe')->first();
        // "Noemia" sem acento na fala também conta como referência.
        $this->assertContains('atendimentos', $chefe->facts_used);
        $this->assertContains('marketing', $chefe->facts_used);
    }

    /** @test */
    public function noemia_reage_no_debate(): void
    {
        $s = $this->mkSession();
        $this->fala($s, 'atendimentos', 'Dois encaminhamentos ao CREAS sem retorno.');
        $this->fala($s, 'marketing', 'Campanha de Natal com vaquinha.');
        Http::fake(['api.deepseek.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'fala' => 'Concordo com a Cristiane, desde que a campanha não exponha as famílias.', 'sobre' => 'Cristiane', 'posicao' => 'concorda', 'confianca' => 'media',
        ])]]]])]);

        $r = app(DebateReactionService::class)->react($s->id, 'atendimentos');

        $this->assertSame('marketing', $r['sobre']);
    }

    /** @test */
    public function ata_esconde_o_codigo_do_beneficiario(): void
    {
        $s = $this->mkSession('concluida');
        $this->fala($s, 'atendimentos', 'Verificar B-00003 e B-00012 (CREAS sem retorno).');
        $this->fala($s, 'estrategista_chefe', 'Prioridade: o caso B-00003.');
        $s->update(['proposed_action' => ['titulo' => 'Verificar B-00003', 'acoes' => [['titulo' => 'Verificar B-00003', 'descricao' => 'Ligar sobre B-00003.', 'status' => 'proposta']]]]);

        $ata = app(StrategyMinutesService::class)->data($s);

        $noemia = collect($ata['falas'])->firstWhere('nome', 'Noêmia');
        $this->assertSame('Atendimentos', $noemia['area']);
        $this->assertStringNotContainsString('B-00003', $noemia['texto']);
        $this->assertStringContainsString('B-••• e B-•••', $noemia['texto']);
        $this->assertStringContainsString(StrategyMinutesService::CODES_NOTE, $noemia['texto']);
        $this->assertStringNotContainsString('B-00003', $ata['sintese']);
        $this->assertSame('Bruce (Estrategista-Chefe) e Noêmia (Atendimentos)', $ata['participantes']);

        $this->assertSame('Verificar B-•••', $ata['acoes'][0]['titulo']);
        $this->assertStringNotContainsString('B-00003', $ata['acoes'][0]['descricao']);

        // E o PDF renderiza com o texto mascarado.
        $this->assertStringStartsWith('%PDF', app(StrategyMinutesService::class)->pdf($s));
    }

    /** @test */
    public function tela_da_reuniao_mostra_as_falas_novas(): void
    {
        $s = $this->mkSession('concluida');
        $this->fala($s, 'marketing', 'Proponho uma vaquinha de Natal.', ['tool:vitrine_de_captacao']);
        $this->fala($s, 'atendimentos', 'Acompanhamento em dia.', ['tool:panorama_atendimentos']);

        $this->actingAs($this->user)->get(route('strategy-room.show', $s))
            ->assertOk()
            ->assertSee('Cristiane')->assertSee('Marketing e Captação')
            ->assertSee('Noêmia')->assertSee('Atendimentos')
            ->assertSee('vaquinhas, rifas e páginas de captação')
            ->assertSee('panorama dos atendimentos');
    }
}

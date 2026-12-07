<?php

namespace Tests\Feature\StrategyRoom;

use App\Http\Controllers\StrategyRoomController;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Página inicial da Sala de Estratégia (novo design): mesa da diretoria com
 * a identidade BruceIA, cartões de situação e lista de reuniões.
 */
class StrategyRoomHomeTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['strategy_room.enabled' => true]);
        $this->tenant = Tenant::factory()->create(['subscription_status' => 'active']);
        $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo']);
    }

    /** @test */
    public function mostra_a_mesa_com_a_identidade_bruceia(): void
    {
        $this->actingAs($this->user)->get(route('strategy-room.index'))
            ->assertOk()
            ->assertSee('img/bruce/bruceia-logo-escuro.png', false)
            ->assertSee('img/bruce/bruceia-icone-256.png', false)
            ->assertSee('Diretoria executiva com IA')
            ->assertSee('Qual é a pauta de hoje?')
            ->assertSee('Nenhuma reunião ainda')
            ->assertSee('Nada pendente')
            ->assertSee('Desligada')
            ->assertDontSee('Conheça a diretoria');
    }

    /** @test */
    public function cartoes_e_lista_mostram_pendencias_ata_e_origem(): void
    {
        $pend = StrategySession::create([
            'tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'concluida',
            'agenda' => 'Vale entrar no edital?', 'ata_sent_at' => now()->subMinutes(5),
            'proposed_action' => ['titulo' => 'A', 'acoes' => [
                ['titulo' => 'A', 'status' => 'proposta'],
                ['titulo' => 'B', 'status' => 'aprovada'],
                ['titulo' => 'C', 'status' => 'descartada'],
            ]],
        ]);
        StrategySession::create([
            'tenant_id' => $this->tenant->id, 'trigger_type' => 'mensal', 'status' => 'concluida',
            'proposed_action' => ['titulo' => 'X', 'acoes' => [['titulo' => 'X', 'status' => 'aprovada']]],
        ]);
        $semSintese = StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'concluida']);
        StrategyMessage::create(['tenant_id' => $this->tenant->id, 'strategy_session_id' => $semSintese->id, 'agent' => 'financeiro', 'content' => 'x', 'facts_used' => [], 'confidence' => 'media']);

        $this->actingAs($this->user)->get(route('strategy-room.index'))
            ->assertOk()
            ->assertSee('Aguardando sua decisão')
            ->assertSee('1 ação')
            ->assertSee(route('strategy-room.show', $pend->id) . '#sr-decisao', false)
            ->assertSee('Última ata')
            ->assertSee('3 ações · 1 aguardando · 1 aprovada · 1 descartada')
            ->assertSee('Reunião mensal')
            ->assertSee('data-automatica="1"', false)
            ->assertSee('Sem síntese');
    }

    /** @test */
    public function proxima_reuniao_mensal(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 07:00')); // 1ª segunda, antes do horário
        $this->assertSame('2026-12-07', StrategyRoomController::nextMonthlyDate($this->tenant->id)->toDateString());

        $this->travelTo(Carbon::parse('2026-12-07 10:00')); // já passou o horário
        $this->assertSame('2027-01-04', StrategyRoomController::nextMonthlyDate($this->tenant->id)->toDateString());

        $this->travelTo(Carbon::parse('2026-12-01 09:00')); // terça, antes da 1ª segunda
        $this->assertSame('2026-12-07', StrategyRoomController::nextMonthlyDate($this->tenant->id)->toDateString());

        StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'mensal', 'status' => 'concluida']);
        $this->travelTo(Carbon::parse('2026-12-07 07:00')); // já houve a deste mês
        $this->assertSame('2027-01-04', StrategyRoomController::nextMonthlyDate($this->tenant->id)->toDateString());
    }

    /** @test */
    public function reuniao_mostra_o_bruce_com_o_icone_da_bruceia(): void
    {
        $s = StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'concluida']);
        StrategyMessage::create(['tenant_id' => $this->tenant->id, 'strategy_session_id' => $s->id, 'agent' => 'estrategista_chefe', 'content' => 'Síntese.', 'facts_used' => [], 'confidence' => 'alta']);

        $this->actingAs($this->user)->get(route('strategy-room.show', $s))
            ->assertOk()
            ->assertSee('/img/bruce/bruceia-icone-256.png', false)
            ->assertSee('BruceIA');
    }
}

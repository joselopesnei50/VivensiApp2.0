<?php

namespace Tests\Feature\StrategyRoom;

use App\Models\Campaign;
use App\Models\NgoDonor;
use App\Models\Raffle;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Services\StrategyRoom\MarketingAgentService;
use App\Services\StrategyRoom\MarketingAgentTools;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Cristiane (Marketing e Captação): números agregados da captação, sem
 * dado de doador, e o calendário de datas de mobilização.
 */
class MarketingAgentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['strategy_room.enabled' => true]);
        SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');
        $this->tenant = Tenant::factory()->create(['type' => 'ngo']);
    }

    private function doacao(NgoDonor $d, int $diasAtras, float $valor): void
    {
        Transaction::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id, 'ngo_donor_id' => $d->id, 'type' => 'income', 'status' => 'paid',
            'amount' => $valor, 'date' => now()->subDays($diasAtras)->toDateString(), 'description' => 'Doação',
        ]);
    }

    /** @test */
    public function vitrine_mostra_vaquinhas_rifas_e_paginas(): void
    {
        Campaign::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'title' => 'Natal Solidário', 'slug' => 'natal', 'target_amount' => 10000, 'current_amount' => 2500, 'status' => 'active']);
        Campaign::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'title' => 'Rascunho', 'slug' => 'rasc', 'target_amount' => 1000, 'current_amount' => 0, 'status' => 'draft']);

        $rifa = Raffle::factory()->create(['tenant_id' => $this->tenant->id, 'ticket_price' => 10, 'total_tickets' => 100, 'status' => 'active']);
        foreach ([1, 2, 3] as $n) {
            DB::table('raffle_tickets')->insert(['raffle_id' => $rifa->id, 'number' => $n, 'status' => 'paid', 'buyer_name' => 'SENTX-COMPRADOR', 'buyer_phone' => '16988887777', 'created_at' => now(), 'updated_at' => now()]);
        }

        $r = MarketingAgentTools::execute('vitrine_de_captacao', [], $this->tenant->id);

        $this->assertSame(1, $r['vaquinhas']['ativas']);
        $this->assertSame(1, $r['vaquinhas']['rascunhos']);
        $this->assertEquals(25.0, $r['vaquinhas']['ativas_detalhe'][0]['pct_meta']);
        $this->assertSame(3, $r['rifas']['ativas_detalhe'][0]['bilhetes_pagos']);
        $this->assertEquals(30.0, $r['rifas']['ativas_detalhe'][0]['receita']);
        $this->assertStringNotContainsString('SENTX', json_encode($r));
        $this->assertStringNotContainsString('16988887777', json_encode($r));
    }

    /** @test */
    public function doadores_compara_periodos_sem_expor_o_doador(): void
    {
        $fiel = NgoDonor::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'SENTX-DOADOR', 'email' => 'sentx@doador.org', 'phone' => '16977776666']);
        $sumido = NgoDonor::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'SENTX-SUMIDO']);
        // Fiel: doou em 3 meses diferentes, dentro dos últimos 90 dias.
        $this->doacao($fiel, 5, 100);
        $this->doacao($fiel, 35, 100);
        $this->doacao($fiel, 65, 100);
        // Sumido: só há 200 dias.
        $this->doacao($sumido, 200, 300);
        // Doação cancelada não conta.
        Transaction::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'ngo_donor_id' => $fiel->id, 'type' => 'income', 'status' => 'canceled', 'amount' => 999, 'date' => now()->toDateString(), 'description' => 'x']);

        $r = MarketingAgentTools::execute('doadores_e_recorrencia', [], $this->tenant->id);

        $this->assertSame(3, $r['ultimos_90_dias']['doacoes']);
        $this->assertEquals(300.0, $r['ultimos_90_dias']['valor_total']);
        $this->assertEquals(100.0, $r['ultimos_90_dias']['ticket_medio']);
        $this->assertSame(1, $r['doadores_recorrentes_6m']);
        $this->assertSame(1, $r['doadores_esfriando']);
        $this->assertSame(2, $r['base']['doadores_cadastrados']);

        $json = json_encode($r);
        $this->assertStringNotContainsString('SENTX', $json);
        $this->assertStringNotContainsString('sentx@doador.org', $json);
    }

    /** @test */
    public function calendario_traz_dia_de_doar_e_pascoa_nas_datas_certas(): void
    {
        $this->assertSame('2027-03-28', MarketingAgentTools::pascoa(2027)->toDateString());
        $this->assertSame('2026-04-05', MarketingAgentTools::pascoa(2026)->toDateString());

        $r = MarketingAgentTools::calendario(['dias' => 60], Carbon::create(2026, 11, 10));
        $marcos = array_column($r['datas'], 'data', 'data_marco');

        $this->assertSame('20/11/2026', $marcos['Dia da Consciência Negra']);
        $this->assertSame('01/12/2026', $marcos['Dia de Doar (Giving Tuesday)']);
        $this->assertSame('25/12/2026', $marcos['Natal']);
        $this->assertArrayNotHasKey('Dia das Crianças', $marcos);
        $this->assertSame(10, $r['datas'][0]['faltam_dias']);

        // Virada do ano: janela de dezembro pega datas do ano seguinte.
        $r = MarketingAgentTools::calendario(['dias' => 90], Carbon::create(2026, 12, 20));
        $this->assertContains('08/03/2027', array_column($r['datas'], 'data'));
    }

    /** @test */
    public function cristiane_fala_com_as_ferramentas_e_grava_na_reuniao(): void
    {
        NgoDonor::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'SENTX-DOADOR']);
        Http::fake(['api.deepseek.com/*' => Http::sequence()
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [
                ['id' => 'a', 'type' => 'function', 'function' => ['name' => 'vitrine_de_captacao', 'arguments' => '{}']],
                ['id' => 'b', 'type' => 'function', 'function' => ['name' => 'calendario_de_captacao', 'arguments' => '{"dias":60}']],
            ]]]]])
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '{"fala":"Nenhuma vaquinha no ar; proponho uma para o Natal.","fatos_usados":["tool:vitrine_de_captacao"],"confianca":"alta"}']]]]),
        ]);
        $s = StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'em_andamento']);

        $r = app(MarketingAgentService::class)->speak($this->tenant->id, $s->id);

        $msg = StrategyMessage::find($r['message_id']);
        $this->assertSame('marketing', $msg->agent);
        $this->assertSame(['tool:vitrine_de_captacao', 'tool:calendario_de_captacao'], $msg->facts_used);
        // "Nenhuma vaquinha" = base fraca: rebaixa a confiança.
        $this->assertSame('media', $msg->confidence);
        foreach (Http::recorded() as [$req]) {
            $this->assertStringNotContainsString('SENTX', $req->body());
        }
    }
}

<?php

namespace Tests\Feature\StrategyRoom;

use App\Jobs\GeocodeAddressJob;
use App\Models\Attendance;
use App\Models\AttendanceComplement;
use App\Models\AttendanceReferral;
use App\Models\Beneficiary;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Services\StrategyRoom\AttendanceAgentService;
use App\Services\StrategyRoom\AttendanceAgentTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Noêmia (Atendimentos): alertas calculados em PHP e a regra dura de que
 * nome, CPF, NIS, endereço e textos livres nunca chegam ao modelo.
 */
class AttendanceAgentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([GeocodeAddressJob::class]);
        config(['strategy_room.enabled' => true]);
        SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');
        $this->tenant = Tenant::factory()->create(['type' => 'ngo']);
    }

    private function benef(string $name, ?string $nascimento = null, array $extra = []): Beneficiary
    {
        $b = Beneficiary::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'name' => $name,
            'status' => 'active',
            'birth_date' => $nascimento,
        ], $extra));
        // Cadastro antigo, para não cair no "recém-cadastrado".
        DB::table('beneficiaries')->where('id', $b->id)->update(['created_at' => now()->subYear()]);

        return $b->fresh();
    }

    private function atend(Beneficiary $b, int $diasAtras, ?string $tip = null, string $texto = 'Evolução comum'): Attendance
    {
        return Attendance::create([
            'tenant_id' => $this->tenant->id,
            'beneficiary_id' => $b->id,
            'user_id' => 1,
            'date' => now()->subDays($diasAtras)->toDateString(),
            'type' => 'Atendimento Social',
            'description' => $texto,
            'gratuito' => true,
            'tipificacao_suas' => $tip,
        ]);
    }

    private function enc(Attendance $a, string $destino, int $diasAtras, bool $retornou = false, ?string $detalhe = null): AttendanceReferral
    {
        $r = AttendanceReferral::create([
            'tenant_id' => $this->tenant->id,
            'beneficiary_id' => $a->beneficiary_id,
            'attendance_id' => $a->id,
            'destino' => $destino,
            'detalhe' => $detalhe,
        ]);
        DB::table('attendance_referrals')->where('id', $r->id)->update([
            'created_at' => now()->subDays($diasAtras),
            'retorno_em' => $retornou ? now()->subDays(max(0, $diasAtras - 5)) : null,
            'retorno_obs' => $retornou ? 'SENTX-RETORNO-OBS' : null,
        ]);

        return $r;
    }

    /** @test */
    public function alertas_apontam_os_tres_casos_pelo_codigo(): void
    {
        // 1) Ativo sem atendimento há 90 dias.
        $parado = $this->benef('Pessoa Parada', '1980-01-01');
        $this->atend($parado, 90);

        // 2) Encaminhamento ao CREAS sem retorno há 40 dias.
        $semRetorno = $this->benef('Pessoa Encaminhada', '1985-01-01');
        $a = $this->atend($semRetorno, 40);
        $this->enc($a, 'creas', 40, false, 'SENTX-DETALHE');

        // 3) Criança com PAEFI e sem Conselho Tutelar.
        $crianca = $this->benef('Criança Sem CT', now()->subYears(8)->toDateString());
        $this->atend($crianca, 10, 'paefi');

        // Não alerta: adolescente com PAEFI e encaminhado ao CT; adulto com PAEFI.
        $comCt = $this->benef('Adolescente Com CT', now()->subYears(15)->toDateString());
        $x = $this->atend($comCt, 20, 'paefi');
        $this->enc($x, 'conselho_tutelar', 20);
        $adulto = $this->benef('Adulto PAEFI', '1970-05-05');
        $this->atend($adulto, 5, 'paefi');

        $r = AttendanceAgentTools::execute('alertas_de_acompanhamento', [], $this->tenant->id);

        $this->assertSame(1, $r['sem_atendimento_ha_mais_de_60_dias']['total']);
        $this->assertSame([$parado->codigo . ' (90 dias)'], $r['sem_atendimento_ha_mais_de_60_dias']['codigos']);

        $this->assertSame(1, $r['encaminhamento_sem_retorno_ha_mais_de_30_dias']['total']);
        $this->assertSame(['CREAS' => 1], $r['encaminhamento_sem_retorno_ha_mais_de_30_dias']['por_destino']);
        $this->assertStringStartsWith($semRetorno->codigo . ' → CREAS', $r['encaminhamento_sem_retorno_ha_mais_de_30_dias']['codigos'][0]);

        $ct = $r['crianca_ou_adolescente_violacao_sem_conselho_tutelar'];
        $this->assertSame(1, $ct['total']);
        $this->assertStringStartsWith($crianca->codigo . ' · criança · PAEFI', $ct['codigos'][0]);
    }

    /** @test */
    public function panorama_conta_tipificacao_encaminhamentos_e_retornos(): void
    {
        $b = $this->benef('Fulana', '1990-01-01');
        $a1 = $this->atend($b, 5, 'paif');
        $this->atend($b, 15, null);
        $this->enc($a1, 'cras', 5, true);
        $this->enc($a1, 'saude', 5, false);
        AttendanceComplement::create(['tenant_id' => $this->tenant->id, 'attendance_id' => $a1->id, 'user_id' => 1, 'text' => 'SENTX-COMPLEMENTO']);

        // Outro tenant não entra na conta.
        $outro = Tenant::factory()->create(['type' => 'ngo']);
        $bo = Beneficiary::create(['tenant_id' => $outro->id, 'name' => 'Outro', 'status' => 'active']);
        Attendance::create(['tenant_id' => $outro->id, 'beneficiary_id' => $bo->id, 'user_id' => 1, 'date' => now()->toDateString(), 'type' => 'Atendimento Social', 'description' => 'x']);

        $r = AttendanceAgentTools::execute('panorama_atendimentos', [], $this->tenant->id);

        $this->assertSame(2, $r['atendimentos']);
        $this->assertSame(1, $r['beneficiarios_atendidos']);
        $this->assertSame(1, $r['por_tipificacao']['PAIF – Proteção e Atendimento Integral à Família']);
        $this->assertSame(1, $r['por_tipificacao']['Sem tipificação']);
        $this->assertEquals(50.0, $r['sem_tipificacao_pct']);
        $this->assertSame(2, $r['encaminhamentos']['total']);
        $this->assertEquals(50.0, $r['encaminhamentos']['taxa_retorno_pct']);
        $this->assertSame(1, $r['complementos_registrados']);
        $this->assertSame(['adulto' => 1], $r['faixa_etaria_atendidos']);
    }

    /** @test */
    public function nada_de_dado_pessoal_ou_texto_livre_vai_para_o_modelo(): void
    {
        $b = $this->benef('SENTX-NOME Completo', now()->subYears(9)->toDateString(), [
            'cpf' => '12345678909', 'nis' => '12345678901', 'phone' => '16999990000',
            'address' => 'SENTX-ENDERECO Rua das Flores', 'address_street' => 'SENTX-RUA',
        ]);
        $a = $this->atend($b, 100, 'paefi', 'SENTX-EVOLUCAO relato sigiloso');
        $this->enc($a, 'creas', 100, false, 'SENTX-DETALHE CREAS Centro');
        $this->enc($a, 'outros', 100, true, 'SENTX-OUTROS');
        AttendanceComplement::create(['tenant_id' => $this->tenant->id, 'attendance_id' => $a->id, 'user_id' => 1, 'text' => 'SENTX-COMPLEMENTO']);

        $tools = AttendanceAgentTools::execute('panorama_atendimentos', ['periodo_dias' => 365], $this->tenant->id)
            + AttendanceAgentTools::execute('alertas_de_acompanhamento', [], $this->tenant->id);
        $json = json_encode($tools, JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('SENTX', $json);
        $this->assertStringNotContainsString('12345678909', $json);
        $this->assertStringNotContainsString('12345678901', $json);
        $this->assertStringNotContainsString('16999990000', $json);
        $this->assertStringContainsString($b->codigo, $json);

        // E o fluxo completo da fala, com as duas ferramentas.
        $this->fakeAi();
        $s = StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'em_andamento']);
        $r = app(AttendanceAgentService::class)->speak($this->tenant->id, $s->id, 'Pauta SENTX-PAUTA-OK');

        $this->assertArrayHasKey('message_id', $r);
        $enviados = Http::recorded();
        $this->assertCount(2, $enviados);
        foreach ($enviados as [$req]) {
            $body = $req->body();
            // A pauta é do gestor (vai); nenhum dado do beneficiário vai.
            $this->assertStringContainsString('SENTX-PAUTA-OK', $body);
            $this->assertDoesNotMatchRegularExpression('/SENTX-(NOME|ENDERECO|RUA|EVOLUCAO|DETALHE|OUTROS|COMPLEMENTO|RETORNO)|12345678909|12345678901|16999990000/', $body);
        }
        // A segunda chamada leva o resultado das ferramentas (com o código).
        $this->assertStringContainsString($b->codigo, $enviados[1][0]->body());
        $msg = StrategyMessage::find($r['message_id']);
        $this->assertSame('atendimentos', $msg->agent);
        $this->assertContains('tool:alertas_de_acompanhamento', $msg->facts_used);
        $this->assertContains('tool:panorama_atendimentos', $msg->facts_used);
        $this->assertSame('alta', $msg->confidence);
    }

    /** @test */
    public function sem_atendimentos_a_noemia_nao_fala_na_reuniao_mas_responde_pergunta(): void
    {
        $this->fakeAi();
        $s = StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'em_andamento']);

        $r = app(AttendanceAgentService::class)->speak($this->tenant->id, $s->id);
        $this->assertArrayHasKey('skipped', $r);
        Http::assertNothingSent();
        $this->assertSame(0, StrategyMessage::count());

        $r = app(AttendanceAgentService::class)->speak($this->tenant->id, $s->id, null, 'Como estão os encaminhamentos?');
        $this->assertArrayHasKey('message_id', $r);
    }

    private function fakeAi(): void
    {
        $toolCall = ['choices' => [['message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [
            ['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'panorama_atendimentos', 'arguments' => '{}']],
            ['id' => 'c2', 'type' => 'function', 'function' => ['name' => 'alertas_de_acompanhamento', 'arguments' => '{}']],
        ]]]]];
        $final = ['choices' => [['message' => ['role' => 'assistant', 'content' => json_encode([
            'fala' => 'Há 1 encaminhamento ao CREAS sem retorno; verificar o caso B-00001.',
            'fatos_usados' => ['tool:alertas_de_acompanhamento'],
            'confianca' => 'alta',
        ])]]]];
        Http::fake(['api.deepseek.com/*' => Http::sequence()->push($toolCall)->push($final)]);
    }
}

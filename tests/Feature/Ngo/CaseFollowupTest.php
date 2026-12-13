<?php

namespace Tests\Feature\Ngo;

use App\Jobs\GeocodeAddressJob;
use App\Models\Attendance;
use App\Models\AttendanceComplement;
use App\Models\AttendanceReferral;
use App\Models\Beneficiary;
use App\Models\BeneficiaryCaseReview;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StrategyRoom\AttendanceAgentTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Acompanhamento caso a caso (Noêmia, etapa 3): tela de casos, alerta no
 * cadastro, orientação por caso sem dado pessoal e isolamento por organização.
 */
class CaseFollowupTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([GeocodeAddressJob::class]);
        config(['strategy_room.enabled' => true]);
        SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');

        $this->tenant = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
        $this->admin  = $this->user('ngo');
    }

    private function user(string $role, ?Tenant $t = null): User
    {
        return User::factory()->create(['tenant_id' => ($t ?? $this->tenant)->id, 'role' => $role, 'email' => $role . uniqid() . '@example.com']);
    }

    private function benef(string $name, ?string $nasc = null, ?Tenant $t = null, array $extra = []): Beneficiary
    {
        $t ??= $this->tenant;
        $b = Beneficiary::withoutGlobalScopes()->create(array_merge(['tenant_id' => $t->id, 'name' => $name, 'status' => 'active', 'birth_date' => $nasc], $extra));
        DB::table('beneficiaries')->where('id', $b->id)->update(['created_at' => now()->subYear()]);

        return $b->fresh();
    }

    private function atend(Beneficiary $b, int $dias, ?string $tip = null, string $texto = 'Evolução', string $tipo = 'Atendimento Social'): Attendance
    {
        return Attendance::withoutGlobalScopes()->create([
            'tenant_id' => $b->tenant_id, 'beneficiary_id' => $b->id, 'user_id' => 1, 'type' => $tipo,
            'date' => now()->subDays($dias)->toDateString(), 'description' => $texto, 'tipificacao_suas' => $tip,
        ]);
    }

    private function enc(Attendance $a, string $destino, int $dias, ?string $detalhe = null): void
    {
        $r = AttendanceReferral::withoutGlobalScopes()->create(['tenant_id' => $a->tenant_id, 'beneficiary_id' => $a->beneficiary_id, 'attendance_id' => $a->id, 'destino' => $destino, 'detalhe' => $detalhe]);
        DB::table('attendance_referrals')->where('id', $r->id)->update(['created_at' => now()->subDays($dias)]);
    }

    /** Um caso de cada alerta, mais um de outra organização. */
    private function cenario(): array
    {
        $crianca = $this->benef('Criança Alfa', now()->subYears(7)->toDateString());
        $this->atend($crianca, 10, 'paefi');

        $enc = $this->benef('Adulto Beta', '1980-01-01');
        $this->enc($this->atend($enc, 40, 'paif'), 'creas', 40, 'CREAS Centro');

        $parado = $this->benef('Idosa Gama', '1950-01-01');
        $this->atend($parado, 90, 'scfv');

        $outra = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
        $alheio = $this->benef('Caso De Outra ONG', now()->subYears(6)->toDateString(), $outra);
        $this->atend($alheio, 5, 'paefi');

        return compact('crianca', 'enc', 'parado', 'outra', 'alheio');
    }

    /** @test */
    public function tela_de_casos_mostra_os_tres_alertas_so_da_organizacao(): void
    {
        $c = $this->cenario();

        $this->actingAs($this->admin)->get('/ngo/beneficiaries/acompanhamento')
            ->assertOk()
            ->assertSee('Casos para acompanhar')
            ->assertSee('Criança Alfa')->assertSee($c['crianca']->codigo)
            ->assertSee('Criança com atendimento de PAEFI há 10 dias', false)
            ->assertSee('comunicar o Conselho Tutelar (ECA, art. 13)', false)
            ->assertSee('Adulto Beta')->assertSee('Encaminhado a CREAS há 40 dias', false)
            ->assertSee('Idosa Gama')->assertSee('Último atendimento há 90 dias', false)
            ->assertDontSee('Caso De Outra ONG');

        // A lista de beneficiários mostra o atalho com a contagem.
        $this->actingAs($this->admin)->get('/ngo/beneficiaries')
            ->assertOk()->assertSee('Casos para acompanhar')->assertSee('<strong>(3)</strong>', false);
    }

    /** @test */
    public function equipe_tecnica_abre_a_tela_e_o_super_admin_nao_ve_casos_de_cliente(): void
    {
        $c = $this->cenario();

        $this->actingAs($this->user('employee'))->get('/ngo/beneficiaries/acompanhamento')
            ->assertOk()->assertSee('Criança Alfa');
        $this->actingAs($this->user('manager'))->get('/ngo/beneficiaries/acompanhamento')
            ->assertOk()->assertSee('Adulto Beta');

        $matriz = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
        // O super admin é levado ao painel dele ou vê só a própria matriz — nunca o cliente.
        $this->actingAs($this->user('super_admin', $matriz))->get('/ngo/beneficiaries/acompanhamento')
            ->assertDontSee('Criança Alfa')->assertDontSee('Caso De Outra ONG');
    }

    /** @test */
    public function codigo_abre_o_cadastro_so_dentro_da_organizacao(): void
    {
        $c = $this->cenario();

        $this->actingAs($this->admin)->get('/ngo/beneficiaries/codigo/' . $c['crianca']->codigo)
            ->assertRedirect(url('/ngo/beneficiaries/' . $c['crianca']->id));
        $this->actingAs($this->admin)->get('/ngo/beneficiaries/codigo/b' . $c['crianca']->codigo_seq)
            ->assertRedirect(url('/ngo/beneficiaries/' . $c['crianca']->id));

        // Mesmo número de código na outra organização: abre o daqui, nunca o de lá.
        $this->actingAs($this->user('ngo', $c['outra']))->get('/ngo/beneficiaries/codigo/' . $c['crianca']->codigo)
            ->assertRedirect(url('/ngo/beneficiaries/' . $c['alheio']->id));
        $this->actingAs($this->admin)->get('/ngo/beneficiaries/codigo/B-09999')->assertNotFound();
        $this->actingAs($this->admin)->get('/ngo/beneficiaries/codigo/qualquer')->assertNotFound();
    }

    /** @test */
    public function cadastro_mostra_o_alerta_e_o_botao_da_noemia(): void
    {
        $c = $this->cenario();

        $this->actingAs($this->admin)->get('/ngo/beneficiaries/' . $c['crianca']->id)
            ->assertOk()
            ->assertSee('Acompanhamento do caso')
            ->assertSee('Indício de violação de direitos sem Conselho Tutelar')
            ->assertSee('Pedir orientação da Noêmia');

        $this->actingAs($this->admin)->get('/ngo/beneficiaries/' . $c['enc']->id)
            ->assertOk()->assertSee('Cobrar a contrarreferência do serviço (CREAS)', false);
    }

    /** @test */
    public function orientacao_vai_a_ia_sem_dado_pessoal_e_fica_no_cadastro(): void
    {
        $b = $this->benef('SENTX-NOME Silva', now()->subYears(9)->toDateString(), null, [
            'cpf' => '12345678909', 'nis' => '12345678901', 'phone' => '16999990000', 'address' => 'SENTX-ENDERECO',
        ]);
        $a = $this->atend($b, 10, 'paefi', 'SENTX-EVOLUCAO relato sigiloso');
        $this->enc($a, 'creas', 10, 'SENTX-DETALHE');
        AttendanceComplement::withoutGlobalScopes()->create(['tenant_id' => $this->tenant->id, 'attendance_id' => $a->id, 'user_id' => 1, 'text' => 'SENTX-COMPLEMENTO']);
        // Dado antigo: texto livre nos campos de tipo e tipificação.
        $this->atend($b, 30, 'SENTX-TIPIFICACAO-LIVRE', 'x', 'SENTX-TIPO-LIVRE');

        Http::fake(['api.deepseek.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'orientacao' => 'O caso B-00001 tem indício de violação e nenhum encaminhamento ao Conselho Tutelar.',
            'passos' => ['Verificar com o Conselho Tutelar em até 2 dias', 'Cobrar a contrarreferência do CREAS'],
            'atencao' => 'Não expor a família em grupos de mensagem.',
        ])]]]])]);

        $this->actingAs($this->user('employee'))->post('/ngo/beneficiaries/' . $b->id . '/orientacao')
            ->assertRedirect(url('/ngo/beneficiaries/' . $b->id) . '#acompanhamento');

        Http::assertSentCount(1);
        $body = Http::recorded()[0][0]->body();
        $prompt = json_decode($body, true)['messages'][1]['content'];
        $this->assertDoesNotMatchRegularExpression('/SENTX|12345678909|12345678901|16999990000/', $body);
        $this->assertDoesNotMatchRegularExpression('/SENTX|12345678909|16999990000/', $prompt);
        $this->assertStringContainsString($b->codigo, $prompt);
        $this->assertStringContainsString('"faixa_etaria": "criança"', $prompt);
        $this->assertStringContainsString('aguardando retorno há 10 dias', $prompt);
        $this->assertStringContainsString('Outra (texto antigo)', $prompt);

        $r = BeneficiaryCaseReview::first();
        $this->assertSame($b->id, $r->beneficiary_id);
        $this->assertCount(2, $r->passos);

        $this->actingAs($this->admin)->get('/ngo/beneficiaries/' . $b->id)
            ->assertOk()
            ->assertSee('Orientação da Noêmia')
            ->assertSee('Verificar com o Conselho Tutelar em até 2 dias')
            ->assertSee('Não expor a família em grupos de mensagem.')
            ->assertSee('Pedir nova orientação');
    }

    /** @test */
    public function orientacao_respeita_organizacao_e_limite_diario(): void
    {
        $c = $this->cenario();
        Http::fake();

        $this->actingAs($this->admin)->post('/ngo/beneficiaries/' . $c['alheio']->id . '/orientacao')->assertNotFound();

        config(['strategy_room.case_review_daily_quota' => 1]);
        BeneficiaryCaseReview::create(['tenant_id' => $this->tenant->id, 'beneficiary_id' => $c['enc']->id, 'orientacao' => 'x']);
        $this->actingAs($this->admin)->post('/ngo/beneficiaries/' . $c['crianca']->id . '/orientacao')
            ->assertSessionHas('error');

        Http::assertNothingSent();
    }

    /** @test */
    public function panorama_da_noemia_nao_repassa_texto_antigo_de_tipo_ou_tipificacao(): void
    {
        $b = $this->benef('Fulano', '1990-01-01');
        $this->atend($b, 5, 'SENTX-TIPIFICACAO-LIVRE', 'x', 'SENTX-TIPO-LIVRE');
        $this->atend($b, 6, 'paif');

        $r = AttendanceAgentTools::execute('panorama_atendimentos', [], $this->tenant->id);

        $this->assertStringNotContainsString('SENTX', json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame(1, $r['por_tipificacao']['Outra (texto antigo)']);
        $this->assertSame(1, $r['por_tipo']['Outro']);
    }

    /** @test */
    public function na_sala_o_codigo_vira_link_para_o_caso(): void
    {
        $s = StrategySession::create(['tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'concluida']);
        StrategyMessage::create(['tenant_id' => $this->tenant->id, 'strategy_session_id' => $s->id, 'agent' => 'atendimentos', 'content' => 'Verificar o caso B-00007 com o Conselho.', 'facts_used' => [], 'confidence' => 'media']);

        $this->actingAs($this->admin)->get(route('strategy-room.show', $s))
            ->assertOk()
            ->assertSee('<a href="' . url('/ngo/beneficiaries/codigo/B-00007') . '" class="sr-codigo"', false);
    }
}

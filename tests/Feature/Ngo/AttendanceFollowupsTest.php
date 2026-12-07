<?php

namespace Tests\Feature\Ngo;

use App\Jobs\GeocodeAddressJob;
use App\Models\Attendance;
use App\Models\AttendanceComplement;
use App\Models\AttendanceReferral;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/**
 * Código do beneficiário, encaminhamentos, tipificação, complementos e as
 * regras de evolução não editável / exclusão só pela administração.
 */
class AttendanceFollowupsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([GeocodeAddressJob::class]);

        $this->tenant = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
        $this->admin = $this->makeUser('ngo');
        $this->actingAs($this->admin);
    }

    private function makeUser(string $role, ?Tenant $tenant = null): User
    {
        return User::factory()->create([
            'tenant_id' => ($tenant ?? $this->tenant)->id,
            'role' => $role,
            'email' => $role.'_'.uniqid().'@example.com',
        ]);
    }

    private function makeBeneficiary(string $name = 'Maria Silva', ?Tenant $tenant = null): Beneficiary
    {
        return Beneficiary::create([
            'tenant_id' => ($tenant ?? $this->tenant)->id,
            'name' => $name,
            'status' => 'active',
        ]);
    }

    private function makeAttendance(Beneficiary $b, array $attrs = []): Attendance
    {
        return Attendance::create(array_merge([
            'tenant_id' => $b->tenant_id,
            'beneficiary_id' => $b->id,
            'user_id' => $this->admin->id,
            'date' => '2026-12-01',
            'type' => 'Atendimento Social',
            'description' => 'Evolucao original',
        ], $attrs));
    }

    // ── Código ───────────────────────────────────────────────────────────────

    /** @test */
    public function codigo_e_sequencial_por_organizacao(): void
    {
        $a = $this->makeBeneficiary('Ana');
        $b = $this->makeBeneficiary('Beto');

        $outro = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
        $c = $this->makeBeneficiary('Caio', $outro);

        expect($a->fresh()->codigo)->toBe('B-00001');
        expect($b->fresh()->codigo)->toBe('B-00002');
        expect($c->fresh()->codigo)->toBe('B-00001');
        expect($a->codigo)->toBe('B-00001'); // já preenchido na instância criada
    }

    /** @test */
    public function busca_pelo_codigo_e_codigo_aparece_na_ficha(): void
    {
        $this->makeBeneficiary('Ana Primeira');
        $b = $this->makeBeneficiary('Beto Segundo');

        $this->get('/ngo/beneficiaries?q=B-00002')
            ->assertOk()
            ->assertSee('Beto Segundo')
            ->assertDontSee('Ana Primeira');

        $this->get('/ngo/beneficiaries?q=b2')->assertOk()->assertSee('Beto Segundo');

        $this->get("/ngo/beneficiaries/{$b->id}")->assertOk()->assertSee('B-00002');
    }

    /** @test */
    public function parse_codigo_aceita_formatos_e_recusa_texto(): void
    {
        expect(Beneficiary::parseCodigo('B-00042'))->toBe(42);
        expect(Beneficiary::parseCodigo('b 42'))->toBe(42);
        expect(Beneficiary::parseCodigo('Beto'))->toBeNull();
        expect(Beneficiary::parseCodigo('42'))->toBeNull();
    }

    // ── Registro com encaminhamentos e tipificação ───────────────────────────

    /** @test */
    public function registra_evolucao_com_encaminhamentos_tipificacao_e_gratuito(): void
    {
        $b = $this->makeBeneficiary();

        $this->post("/ngo/beneficiaries/{$b->id}/attendance", [
            'date' => '2026-12-05',
            'type' => 'Atendimento Social',
            'description' => 'Familia relata falta de alimentos.',
            'tipificacao_suas' => 'scfv',
            'gratuito' => '1',
            'encaminhamentos' => ['cras', 'saude', 'cesta_basica'],
            'encaminhamento_detalhe' => ['saude' => 'UBS Vila Xavier', 'cras' => ''],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $a = Attendance::where('beneficiary_id', $b->id)->firstOrFail();
        expect($a->tipificacao_suas)->toBe('scfv');
        expect($a->gratuito)->toBeTrue();

        $refs = AttendanceReferral::where('attendance_id', $a->id)->orderBy('id')->get();
        expect($refs->pluck('destino')->all())->toBe(['cras', 'saude', 'cesta_basica']);
        expect($refs[0]->detalhe)->toBeNull();
        expect($refs[1]->detalhe)->toBe('UBS Vila Xavier');
        expect($refs[1]->fullLabel())->toBe('Saúde (UBS Vila Xavier)');
        expect((int) $refs[0]->tenant_id)->toBe($this->tenant->id);
        expect($refs->every(fn ($r) => $r->retorno_em === null))->toBeTrue();
    }

    /** @test */
    public function outros_exige_descricao(): void
    {
        $b = $this->makeBeneficiary();

        $this->post("/ngo/beneficiaries/{$b->id}/attendance", [
            'date' => '2026-12-05',
            'type' => 'Atendimento Social',
            'description' => 'Texto',
            'encaminhamentos' => ['outros'],
        ])->assertSessionHasErrors('encaminhamento_detalhe.outros');

        expect(Attendance::where('beneficiary_id', $b->id)->count())->toBe(0);

        $this->post("/ngo/beneficiaries/{$b->id}/attendance", [
            'date' => '2026-12-05',
            'type' => 'Atendimento Social',
            'description' => 'Texto',
            'encaminhamentos' => ['outros'],
            'encaminhamento_detalhe' => ['outros' => 'Defensoria Pública'],
        ])->assertSessionHasNoErrors();

        expect(AttendanceReferral::firstOrFail()->fullLabel())->toBe('Defensoria Pública');
    }

    /** @test */
    public function recusa_encaminhamento_e_tipificacao_fora_da_lista(): void
    {
        $b = $this->makeBeneficiary();

        $this->post("/ngo/beneficiaries/{$b->id}/attendance", [
            'date' => '2026-12-05',
            'type' => 'Atendimento Social',
            'description' => 'Texto',
            'tipificacao_suas' => 'inventada',
            'encaminhamentos' => ['policia'],
        ])->assertSessionHasErrors(['tipificacao_suas', 'encaminhamentos.0']);

        expect(Attendance::count())->toBe(0);
    }

    /** @test */
    public function sem_encaminhamentos_continua_funcionando(): void
    {
        $b = $this->makeBeneficiary();

        $this->post("/ngo/beneficiaries/{$b->id}/attendance", [
            'date' => '2026-12-05',
            'type' => 'Visita Domiciliar',
            'description' => 'Visita sem encaminhamento',
        ])->assertSessionHasNoErrors();

        $a = Attendance::firstOrFail();
        expect($a->gratuito)->toBeFalse();
        expect($a->tipificacao_suas)->toBeNull();
        expect(AttendanceReferral::count())->toBe(0);
    }

    // ── Retorno do encaminhamento ────────────────────────────────────────────

    /** @test */
    public function registra_retorno_uma_vez_so(): void
    {
        $b = $this->makeBeneficiary();
        $a = $this->makeAttendance($b);
        $r = AttendanceReferral::create([
            'tenant_id' => $this->tenant->id, 'beneficiary_id' => $b->id,
            'attendance_id' => $a->id, 'destino' => 'cras',
        ]);

        $this->post("/ngo/beneficiaries/{$b->id}/referrals/{$r->id}/return", ['retorno_obs' => 'Inserida no CadÚnico'])
            ->assertRedirect();

        $r->refresh();
        expect($r->retorno_em)->not->toBeNull();
        expect($r->retorno_obs)->toBe('Inserida no CadÚnico');
        expect((int) $r->retorno_user_id)->toBe($this->admin->id);

        $primeiro = $r->retorno_em->toDateTimeString();
        $this->post("/ngo/beneficiaries/{$b->id}/referrals/{$r->id}/return", ['retorno_obs' => 'Outro texto'])
            ->assertSessionHas('error');
        expect($r->fresh()->retorno_obs)->toBe('Inserida no CadÚnico');
        expect($r->fresh()->retorno_em->toDateTimeString())->toBe($primeiro);
    }

    /** @test */
    public function retorno_de_outra_organizacao_retorna_404(): void
    {
        $outro = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
        $bAlheio = $this->makeBeneficiary('Alheio', $outro);
        $aAlheio = $this->makeAttendance($bAlheio);
        $r = AttendanceReferral::create([
            'tenant_id' => $outro->id, 'beneficiary_id' => $bAlheio->id,
            'attendance_id' => $aAlheio->id, 'destino' => 'creas',
        ]);

        $this->post("/ngo/beneficiaries/{$bAlheio->id}/referrals/{$r->id}/return")->assertNotFound();

        // Beneficiário próprio + encaminhamento alheio também não passa
        $meu = $this->makeBeneficiary();
        $this->post("/ngo/beneficiaries/{$meu->id}/referrals/{$r->id}/return")->assertNotFound();

        expect($r->fresh()->retorno_em)->toBeNull();
    }

    // ── Complementos e edição ────────────────────────────────────────────────

    /** @test */
    public function complemento_fica_abaixo_da_evolucao_sem_alterar_o_original(): void
    {
        $b = $this->makeBeneficiary();
        $a = $this->makeAttendance($b);
        $tecnica = $this->makeUser('employee');
        $this->actingAs($tecnica);

        $this->post("/ngo/beneficiaries/{$b->id}/attendance/{$a->id}/complement", ['text' => 'Mãe compareceu ao CRAS no dia seguinte.'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $c = AttendanceComplement::firstOrFail();
        expect((int) $c->attendance_id)->toBe($a->id);
        expect((int) $c->user_id)->toBe($tecnica->id);
        expect($a->fresh()->description)->toBe('Evolucao original');

        $this->actingAs($this->admin)->get("/ngo/beneficiaries/{$b->id}")
            ->assertOk()
            ->assertSee('Mãe compareceu ao CRAS no dia seguinte.')
            ->assertSee('Complemento ·', false)
            ->assertDontSee('toggleAttendanceEdit');
    }

    /** @test */
    public function complemento_vazio_ou_de_outra_organizacao_e_recusado(): void
    {
        $b = $this->makeBeneficiary();
        $a = $this->makeAttendance($b);

        $this->post("/ngo/beneficiaries/{$b->id}/attendance/{$a->id}/complement", ['text' => ''])
            ->assertSessionHasErrors('text');

        $outro = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
        $bAlheio = $this->makeBeneficiary('Alheio', $outro);
        $aAlheio = $this->makeAttendance($bAlheio);
        $this->post("/ngo/beneficiaries/{$bAlheio->id}/attendance/{$aAlheio->id}/complement", ['text' => 'x'])
            ->assertNotFound();
        $this->post("/ngo/beneficiaries/{$b->id}/attendance/{$aAlheio->id}/complement", ['text' => 'x'])
            ->assertNotFound();

        expect(AttendanceComplement::count())->toBe(0);
    }

    // ── Exclusão ─────────────────────────────────────────────────────────────

    /** @test */
    public function equipe_nao_exclui_evolucao(): void
    {
        $b = $this->makeBeneficiary();
        $a = $this->makeAttendance($b);

        foreach (['employee', 'common'] as $role) {
            $this->actingAs($this->makeUser($role))
                ->delete("/ngo/beneficiaries/{$b->id}/attendance/{$a->id}", ['motivo' => 'Registro duplicado por engano'])
                ->assertForbidden();
        }

        expect(Attendance::whereKey($a->id)->exists())->toBeTrue();

        $this->actingAs($this->makeUser('employee'))->get("/ngo/beneficiaries/{$b->id}")
            ->assertOk()->assertDontSee('Motivo da exclusão');
    }

    /** @test */
    public function administracao_exclui_com_motivo_e_fica_no_log(): void
    {
        $b = $this->makeBeneficiary();
        $a = $this->makeAttendance($b);
        AttendanceComplement::create(['tenant_id' => $this->tenant->id, 'attendance_id' => $a->id, 'user_id' => $this->admin->id, 'text' => 'compl']);
        AttendanceReferral::create(['tenant_id' => $this->tenant->id, 'beneficiary_id' => $b->id, 'attendance_id' => $a->id, 'destino' => 'cras']);

        $this->delete("/ngo/beneficiaries/{$b->id}/attendance/{$a->id}", ['motivo' => 'curto'])
            ->assertSessionHasErrors('motivo');
        expect(Attendance::whereKey($a->id)->exists())->toBeTrue();

        $this->delete("/ngo/beneficiaries/{$b->id}/attendance/{$a->id}", ['motivo' => 'Registrado no beneficiário errado'])
            ->assertRedirect()->assertSessionHasNoErrors();

        expect(Attendance::whereKey($a->id)->exists())->toBeFalse();
        expect(AttendanceComplement::count())->toBe(0);
        expect(AttendanceReferral::count())->toBe(0);

        $log = AuditLog::withoutGlobalScopes()->where('event', 'exclusao_motivo')->firstOrFail();
        expect($log->new_values['motivo'])->toBe('Registrado no beneficiário errado');
        expect($log->new_values['description'])->toBe('Evolucao original');
        expect($log->new_values['complementos'])->toBe(['compl']);
        expect($log->new_values['encaminhamentos'])->toBe(['cras']);
    }

    /** @test */
    public function formulario_que_volta_com_erro_reabre_com_o_texto_digitado(): void
    {
        $b = $this->makeBeneficiary();
        $a = $this->makeAttendance($b);

        $this->from("/ngo/beneficiaries/{$b->id}")
            ->delete("/ngo/beneficiaries/{$b->id}/attendance/{$a->id}", ['motivo' => 'curto', 'delete_for' => $a->id])
            ->assertRedirect("/ngo/beneficiaries/{$b->id}");

        $html = $this->get("/ngo/beneficiaries/{$b->id}")->assertOk()->getContent();
        expect($html)->toContain('value="curto"');
        expect($html)->toMatch('/<form id="attDel'.$a->id.'"\s+method="POST"/');
        expect($html)->toMatch('/<form id="attComp'.$a->id.'"\s+hidden/');

        $this->from("/ngo/beneficiaries/{$b->id}")
            ->post("/ngo/beneficiaries/{$b->id}/attendance/{$a->id}/complement", ['text' => str_repeat('a', 5001), 'complement_for' => $a->id])
            ->assertSessionHasErrors('text');
        $html = $this->get("/ngo/beneficiaries/{$b->id}")->getContent();
        expect($html)->toMatch('/<form id="attComp'.$a->id.'"\s+method="POST"/');
        expect($html)->toContain(str_repeat('a', 5001));
    }

    // ── Tela ─────────────────────────────────────────────────────────────────

    /** @test */
    public function ficha_mostra_encaminhamentos_com_status_e_tipificacao(): void
    {
        $b = $this->makeBeneficiary();
        $a = $this->makeAttendance($b, ['tipificacao_suas' => 'scfv']);
        AttendanceReferral::create(['tenant_id' => $this->tenant->id, 'beneficiary_id' => $b->id, 'attendance_id' => $a->id, 'destino' => 'conselho_tutelar', 'detalhe' => 'CT I']);
        AttendanceReferral::create(['tenant_id' => $this->tenant->id, 'beneficiary_id' => $b->id, 'attendance_id' => $a->id, 'destino' => 'creas', 'detalhe' => 'CREAS Centro']);
        $ok = AttendanceReferral::create(['tenant_id' => $this->tenant->id, 'beneficiary_id' => $b->id, 'attendance_id' => $a->id, 'destino' => 'educacao']);
        $ok->retorno_em = now();
        $ok->retorno_obs = 'Matrícula feita';
        $ok->save();

        $this->get("/ngo/beneficiaries/{$b->id}")
            ->assertOk()
            ->assertSee('SCFV – Convivência e Fortalecimento de Vínculos')
            ->assertSee('Conselho Tutelar (CT I)')
            ->assertSee('CREAS Centro')
            ->assertDontSee('CREAS (CREAS Centro)')
            ->assertSee('Aguardando retorno')
            ->assertSee('Matrícula feita')
            ->assertSee('Encaminhamentos dados')
            ->assertSee('Cesta básica');
    }

    /** @test */
    public function impressao_e_csv_trazem_encaminhamentos_e_complementos(): void
    {
        $b = $this->makeBeneficiary();
        $a = $this->makeAttendance($b, ['tipificacao_suas' => 'scfv']);
        AttendanceReferral::create(['tenant_id' => $this->tenant->id, 'beneficiary_id' => $b->id, 'attendance_id' => $a->id, 'destino' => 'saude', 'detalhe' => 'CAPS']);
        AttendanceComplement::create(['tenant_id' => $this->tenant->id, 'attendance_id' => $a->id, 'user_id' => $this->admin->id, 'text' => 'Complemento impresso']);

        $this->get("/ngo/beneficiaries/{$b->id}/attendance/print")
            ->assertOk()
            ->assertSee('Saúde (CAPS)')
            ->assertSee('Complemento impresso');

        $csv = $this->get("/ngo/beneficiaries/{$b->id}/attendance/export")->streamedContent();
        expect($csv)->toContain('Tipificação SUAS');
        expect($csv)->toContain('Saúde (CAPS) (aguardando retorno)');
        expect($csv)->toContain('Complemento impresso');
    }
}

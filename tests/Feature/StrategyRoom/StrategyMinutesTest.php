<?php

namespace Tests\Feature\StrategyRoom;

use App\Jobs\FinishStrategyDebateJob;
use App\Jobs\RunStrategyDebateJob;
use App\Jobs\SendStrategyMinutesJob;
use App\Mail\StrategyMinutesMail;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StrategyRoom\StrategyDebateOrchestrator;
use App\Services\StrategyRoom\StrategyMinutesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

/**
 * Sala de Estratégia — pacote 4: ata por e-mail (com PDF), configurações e
 * reunião mensal automática.
 */
class StrategyMinutesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['strategy_room.enabled' => true]);
        $this->tenant = Tenant::factory()->create(['name' => 'Instituto Teste', 'subscription_status' => 'active']);
        $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo', 'email' => 'admin@teste.org']);
    }

    private function meeting(bool $comSintese = true): StrategySession
    {
        $s = StrategySession::create([
            'tenant_id' => $this->tenant->id, 'trigger_type' => 'manual_ui', 'status' => 'concluida',
            'agenda' => 'Como fechar o ano no azul?',
            'proposed_action' => ['titulo' => 'Revisar orçamento', 'acoes' => [
                ['titulo' => 'Revisar orçamento', 'descricao' => 'Gasto alto.', 'prazo_dias' => 7, 'area' => 'financeiro', 'status' => 'aprovada'],
                ['titulo' => 'Ligar para doadores', 'descricao' => '', 'prazo_dias' => 14, 'area' => 'mobilizacao', 'status' => 'proposta'],
            ]],
        ]);
        $msg = fn ($a, $c, $f = []) => StrategyMessage::create(['tenant_id' => $this->tenant->id, 'strategy_session_id' => $s->id, 'agent' => $a, 'content' => $c, 'facts_used' => $f, 'confidence' => 'media']);
        $msg('financeiro', 'O `saldo_mes` está positivo.', ['saldo_mes']);
        $msg('inteligencia', 'Há 2 editais abertos.');
        $msg('financeiro', 'Concordo com a Maria.', ['inteligencia', 'reacao:concorda']);
        if ($comSintese) {
            $msg('estrategista_chefe', 'Como a Olga mostrou, o caixa está positivo.', ['financeiro']);
        }
        $msg('gestor', 'Olga, e o 13º?', ['para:financeiro']);
        $msg('financeiro', 'Cabe no caixa.');

        return $s;
    }

    /** @test */
    public function destinatarios_seguem_a_ordem_lista_relatorio_administrador(): void
    {
        $m = app(StrategyMinutesService::class);
        $this->assertSame(['admin@teste.org'], $m->recipients($this->tenant));

        $this->tenant->update(['report_email' => 'Relatorio@Teste.org']);
        $this->assertSame(['relatorio@teste.org'], $m->recipients($this->tenant->fresh()));

        $this->tenant->update(['strategy_ata_emails' => ['pres@teste.org', 'tes@teste.org']]);
        $this->assertSame(['pres@teste.org', 'tes@teste.org'], $m->recipients($this->tenant->fresh()));
    }

    /** @test */
    public function limpa_lista_de_emails(): void
    {
        $lista = StrategyMinutesService::cleanEmails("a@x.org, A@X.org; errado\nb@y.org");
        $this->assertSame(['a@x.org', 'b@y.org'], $lista);

        $muitos = array_map(fn ($i) => "p{$i}@x.org", range(1, 15));
        $this->assertCount(StrategyMinutesService::MAX_RECIPIENTS, StrategyMinutesService::cleanEmails($muitos));
    }

    /** @test */
    public function ata_vai_por_email_quando_o_bruce_termina(): void
    {
        Bus::fake([SendStrategyMinutesJob::class]);
        $s = $this->meeting();

        $orq = Mockery::mock(StrategyDebateOrchestrator::class);
        $orq->shouldReceive('finish')->andReturn(['sintese' => ['message_id' => 1], 'erros' => []]);
        (new FinishStrategyDebateJob($this->tenant->id, $s->id, ['financeiro']))->handle($orq);
        Bus::assertDispatched(SendStrategyMinutesJob::class, fn ($j) => $j->sessionId === $s->id);
    }

    /** @test */
    public function sem_sintese_nao_dispara_ata(): void
    {
        Bus::fake([SendStrategyMinutesJob::class]);
        $s = $this->meeting(false);

        $orq = Mockery::mock(StrategyDebateOrchestrator::class);
        $orq->shouldReceive('finish')->andReturn(['sintese' => null, 'erros' => [['agente' => 'estrategista_chefe']]]);
        (new FinishStrategyDebateJob($this->tenant->id, $s->id, ['financeiro']))->handle($orq);
        Bus::assertNotDispatched(SendStrategyMinutesJob::class);
    }

    /** @test */
    public function envia_um_email_por_destinatario_com_o_pdf_anexo(): void
    {
        Mail::fake();
        $this->tenant->update(['strategy_ata_emails' => ['pres@teste.org', 'tes@teste.org']]);
        $s = $this->meeting();

        (new SendStrategyMinutesJob($s->id))->handle(app(StrategyMinutesService::class));

        Mail::assertSent(StrategyMinutesMail::class, 2);
        Mail::assertSent(StrategyMinutesMail::class, function ($mail) use ($s) {
            $mail->build();
            return $mail->hasTo('pres@teste.org')
                && str_starts_with($mail->pdf, '%PDF')
                && $mail->filename === StrategyMinutesService::filename($s)
                && str_contains($mail->subject, 'Como fechar o ano no azul?')
                && $mail->ata['sintese'] === 'Como a Olga mostrou, o caixa está positivo.'
                && count($mail->ata['acoes']) === 2
                && count($mail->ata['debate']) === 1
                && count($mail->ata['conversa']) === 2;
        });
        $this->assertNotNull($s->fresh()->ata_sent_at);
    }

    /** @test */
    public function nao_envia_ata_de_reuniao_sem_sintese(): void
    {
        Mail::fake();
        $s = $this->meeting(false);
        (new SendStrategyMinutesJob($s->id))->handle(app(StrategyMinutesService::class));
        Mail::assertNothingSent();
    }

    /** @test */
    public function texto_da_ata_sem_codigos_e_corpo_do_email_renderiza(): void
    {
        $s   = $this->meeting();
        $ata = app(StrategyMinutesService::class)->data($s);

        $this->assertSame('O saldo do mês está positivo.', $ata['falas'][0]['texto']);
        $this->assertSame('Olga', $ata['falas'][0]['nome']);
        $this->assertSame('Aprovada · tarefa no Kanban', $ata['acoes'][0]['status']);

        $html = (new StrategyMinutesMail($ata, '%PDF', 'ata.pdf'))->render();
        $this->assertStringContainsString('Abrir a reunião e decidir as ações', $html);
        $this->assertStringContainsString('Revisar orçamento', $html);
    }

    /** @test */
    public function baixar_pdf_e_reenviar_pela_tela(): void
    {
        Bus::fake([SendStrategyMinutesJob::class]);
        $s = $this->meeting();

        $r = $this->actingAs($this->user)->get(route('strategy-room.minutes-pdf', $s));
        $r->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $this->actingAs($this->user)->post(route('strategy-room.send-minutes', $s))
            ->assertSessionHas('success', 'Ata enviada para admin@teste.org.');
        Bus::assertDispatched(SendStrategyMinutesJob::class);

        $this->actingAs($this->user)->get(route('strategy-room.show', $s))
            ->assertSee('Ata da reunião')->assertSee('Baixar PDF');
    }

    /** @test */
    public function sem_sintese_a_tela_nao_oferece_ata(): void
    {
        Bus::fake([SendStrategyMinutesJob::class]);
        $s = $this->meeting(false);

        $this->actingAs($this->user)->post(route('strategy-room.send-minutes', $s))->assertSessionHas('error');
        Bus::assertNotDispatched(SendStrategyMinutesJob::class);
        $this->actingAs($this->user)->get(route('strategy-room.show', $s))->assertDontSee('Baixar PDF');
    }

    /** @test */
    public function salva_destinatarios_e_reuniao_mensal(): void
    {
        $this->actingAs($this->user)->post(route('strategy-room.settings'), [
            'ata_emails'      => "pres@teste.org\nerrado\nTES@teste.org",
            'monthly_enabled' => '1',
            'monthly_agenda'  => 'Como estamos nas metas?',
        ])->assertRedirect();

        $t = $this->tenant->fresh();
        $this->assertSame(['pres@teste.org', 'tes@teste.org'], $t->strategy_ata_emails);
        $this->assertTrue($t->strategy_monthly_enabled);
        $this->assertSame('Como estamos nas metas?', $t->strategy_monthly_agenda);

        $this->actingAs($this->user)->get(route('strategy-room.index'))
            ->assertOk()->assertSee('Atas e reunião mensal')->assertSee('pres@teste.org');
    }

    /** @test */
    public function so_a_administracao_muda_as_configuracoes(): void
    {
        $func = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'common']);
        $status = $this->actingAs($func)->post(route('strategy-room.settings'), ['ata_emails' => 'x@x.org'])->getStatusCode();
        $this->assertContains($status, [302, 403]);
        $this->assertNull($this->tenant->fresh()->strategy_ata_emails);
    }

    /** @test */
    public function reuniao_mensal_so_na_primeira_segunda_e_uma_vez_por_mes(): void
    {
        Bus::fake([RunStrategyDebateJob::class]);
        $this->tenant->update(['strategy_monthly_enabled' => true, 'strategy_monthly_agenda' => 'Metas do ano']);
        Tenant::factory()->create(['subscription_status' => 'active', 'strategy_monthly_enabled' => false]);
        Tenant::factory()->create(['subscription_status' => 'suspended', 'strategy_monthly_enabled' => true]);

        $this->travelTo(\Carbon\Carbon::parse('2027-01-12 07:53')); // 2ª terça: não convoca
        $this->artisan('strategy:monthly-meeting')->assertSuccessful();
        Bus::assertNotDispatched(RunStrategyDebateJob::class);

        $this->travelTo(\Carbon\Carbon::parse('2027-01-04 07:53')); // 1ª segunda
        $this->artisan('strategy:monthly-meeting')->assertSuccessful();
        $this->artisan('strategy:monthly-meeting')->assertSuccessful(); // de novo no mesmo mês: nada

        Bus::assertDispatchedTimes(RunStrategyDebateJob::class, 1);
        $s = StrategySession::withoutGlobalScopes()->where('trigger_type', 'mensal')->sole();
        $this->assertSame($this->tenant->id, (int) $s->tenant_id);
        $this->assertSame('Metas do ano', $s->agenda);
    }
}

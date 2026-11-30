<?php

use App\Models\Attendance;
use App\Models\Beneficiary;
use App\Models\Project;
use App\Models\ProjectPerson;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BeneficiaryListView;
use Illuminate\Support\Carbon;

/*
| Nova lista de beneficiários: último atendimento, etiquetas, atalhos,
| ordenações e índice A–Z.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-30 10:00:00');
    $this->tenant = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $this->user = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo', 'email' => 'ngo_' . uniqid() . '@example.com']);
    $this->actingAs($this->user);

    $this->mk = function (string $name, array $a = [], ?string $created = '2026-01-10 09:00:00', array $atts = []) {
        $b = Beneficiary::create($a + ['tenant_id' => $this->tenant->id, 'name' => $name, 'status' => 'active']);
        if ($created) {
            $b->forceFill(['created_at' => $created])->saveQuietly();
        }
        foreach ($atts as $d) {
            Attendance::create(['tenant_id' => $this->tenant->id, 'beneficiary_id' => $b->id, 'user_id' => $this->user->id, 'date' => $d, 'type' => 'visita', 'description' => 'x']);
        }
        return $b;
    };
});

afterEach(fn () => Carbon::setTestNow());

it('calcula letra, iniciais e último atendimento em texto curto', function () {
    expect(BeneficiaryListView::letter('Ágata Souza'))->toBe('A')
        ->and(BeneficiaryListView::letter('  élio'))->toBe('E')
        ->and(BeneficiaryListView::letter('1ª Família'))->toBe('#')
        ->and(BeneficiaryListView::initials('Maria da Silva Santos'))->toBe('MS')
        ->and(BeneficiaryListView::initials('Zé'))->toBe('Z')
        ->and(BeneficiaryListView::tone('Ana'))->toBe(BeneficiaryListView::tone('ana '));

    $t = fn ($d) => BeneficiaryListView::lastAttendance($d);
    expect($t(null))->toMatchArray(['text' => 'Sem atendimento', 'tone' => 'nunca'])
        ->and($t('2026-11-30')['text'])->toBe('hoje')
        ->and($t('2026-11-29')['text'])->toBe('ontem')
        ->and($t('2026-11-27')['text'])->toBe('há 3 dias')
        ->and($t('2026-11-20')['text'])->toBe('há 1 semana')
        ->and($t('2026-10-15')['text'])->toBe('há 1 mês')
        ->and($t('2026-08-20'))->toMatchArray(['text' => 'há 3 meses', 'tone' => 'alerta'])
        ->and($t('2024-09-01')['text'])->toBe('há 2 anos');
});

it('mostra último atendimento, etiquetas, projeto e documento mascarado', function () {
    $ana = ($this->mk)('Ana Beatriz Moura', ['cpf' => '12345678901', 'address_neighborhood' => 'Jardim Paulistano', 'birth_date' => '2017-03-01'], '2026-01-10', ['2026-11-28', '2026-06-01']);
    ($this->mk)('Bruno Alves', ['consent_at' => '2026-02-01'], '2026-11-20');
    $proj = Project::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Escolinha']);
    ProjectPerson::create(['tenant_id' => $this->tenant->id, 'project_id' => $proj->id, 'beneficiary_id' => $ana->id, 'name' => $ana->name]);

    $html = $this->get('/ngo/beneficiaries')->assertOk()->getContent();

    expect($html)->toContain('há 2 dias')
        ->and($html)->toContain('2 atendimentos')
        ->and($html)->toContain('Jardim Paulistano')
        ->and($html)->toContain('Escolinha')
        ->and($html)->toContain('9 anos')
        ->and($html)->toContain('Termo pendente')
        ->and($html)->toContain('>NOVO<')
        ->and($html)->toContain('id="letra-A"')
        ->and($html)->toContain('id="letra-B"')
        ->and($html)->toContain('#novo-atendimento')
        ->and($html)->not->toContain('12345678901');
});

it('atalho "sem atendimento há 90+ dias" pega quem está parado e quem nunca foi atendido', function () {
    ($this->mk)('Parado Há Tempo', [], '2026-01-10', ['2026-08-01']);
    ($this->mk)('Nunca Atendido Antigo', [], '2026-01-10');
    ($this->mk)('Atendido Recente', [], '2026-01-10', ['2026-11-20']);
    ($this->mk)('Cadastro Novo', [], '2026-11-25');

    $this->get('/ngo/beneficiaries?sem_atend=90')->assertOk()
        ->assertSee('Parado Há Tempo')
        ->assertSee('Nunca Atendido Antigo')
        ->assertDontSee('Atendido Recente')
        ->assertDontSee('Cadastro Novo');

    $this->get('/ngo/beneficiaries')->assertSee('Sem atendimento há 90+ dias · 2');
});

it('ordena por último atendimento e por quem está parado há mais tempo', function () {
    ($this->mk)('Carla Recente', [], '2026-01-10', ['2026-11-29']);
    ($this->mk)('Davi Antigo', [], '2026-01-10', ['2026-03-01']);
    ($this->mk)('Eva Nunca', [], '2026-01-10');

    $this->get('/ngo/beneficiaries?ordem=ultimo')->assertOk()->assertSeeInOrder(['Carla Recente', 'Davi Antigo']);
    $this->get('/ngo/beneficiaries?ordem=parados')->assertOk()->assertSeeInOrder(['Eva Nunca', 'Davi Antigo', 'Carla Recente']);
    $this->get('/ngo/beneficiaries?ordem=parados')->assertDontSee('id="letra-', false);
});

it('o índice A–Z aponta para a página onde cada letra começa', function () {
    for ($i = 1; $i <= 30; $i++) {
        ($this->mk)(sprintf('Ana %02d', $i), [], '2026-01-10');
    }
    ($this->mk)('Bia Souza', [], '2026-01-10');

    $html = $this->get('/ngo/beneficiaries?status=active')->assertOk()->getContent();
    expect($html)->toContain('page=2#letra-B')
        ->and($html)->toMatch('/<span aria-hidden="true">C<\/span>/')
        ->and($html)->toContain('30 pessoas');
});

it('os atalhos contam só a própria organização', function () {
    ($this->mk)('Ana Daqui', [], '2026-11-25');
    $outra = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    Beneficiary::create(['tenant_id' => $outra->id, 'name' => 'De Fora', 'status' => 'active']);

    $this->get('/ngo/beneficiaries')->assertOk()
        ->assertSee('Termo LGPD pendente · 1')
        ->assertSee('Novos (30 dias) · 1')
        ->assertDontSee('De Fora');
});

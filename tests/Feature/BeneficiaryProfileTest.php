<?php

use App\Models\Beneficiary;
use App\Models\Project;
use App\Models\ProjectPerson;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Beneficiaries\BeneficiaryProfileService;
use Illuminate\Support\Carbon;

/*
| Gráficos do perfil dos beneficiários (sexo, cor ou raça, idade, escolaridade,
| bairros e novos cadastros) na tela de Beneficiários.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-30 10:00:00');
    $this->tenant = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $this->user = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo', 'email' => 'ngo_' . uniqid() . '@example.com']);
    $this->actingAs($this->user);
});

afterEach(fn () => Carbon::setTestNow());

function benef(array $a): Beneficiary
{
    return Beneficiary::create($a + ['tenant_id' => test()->tenant->id, 'name' => 'Pessoa ' . uniqid(), 'status' => 'active']);
}

function seedPerfil(): void
{
    benef(['gender' => 'feminino',  'race_color' => 'parda',  'birth_date' => '2016-01-10', 'education' => 'fundamental_incompleto', 'address_neighborhood' => 'Jardim Paulistano']);
    benef(['gender' => 'feminino',  'race_color' => 'preta',  'birth_date' => '2010-05-20', 'address_neighborhood' => ' Jardim Paulistano ']);
    benef(['gender' => 'masculino', 'race_color' => 'branca', 'birth_date' => '1990-03-03', 'education' => 'medio_completo', 'address_neighborhood' => 'Centro']);
    benef(['gender' => 'masculino', 'race_color' => 'parda',  'birth_date' => '1950-07-07', 'status' => 'inactive']);
    benef(['gender' => null,        'race_color' => null,     'birth_date' => null]);
}

it('conta sexo, cor ou raça, faixa etária, escolaridade e bairros', function () {
    seedPerfil();
    $p = app(BeneficiaryProfileService::class)->build($this->tenant->id);

    $by = fn ($rows) => collect($rows)->pluck('value', 'label')->all();

    expect($p['total'])->toBe(5)
        ->and($by($p['sexo']))->toMatchArray(['Feminino' => 2, 'Masculino' => 2, 'Não informado' => 1])
        ->and($by($p['cor']))->toMatchArray(['Parda' => 2, 'Preta' => 1, 'Branca' => 1, 'Não informado' => 1])
        ->and($by($p['idade']))->toMatchArray(['0–6' => 0, '7–14' => 1, '15–17' => 1, '18–29' => 0, '30–59' => 1, '60+' => 1])
        ->and($p['destaques'])->toMatchArray(['mulheres' => 40, 'negras' => 60, 'ate17' => 40, 'idade_sem_data' => 1])
        ->and($p['bairros'][0])->toMatchArray(['label' => 'Jardim Paulistano', 'value' => 2])
        ->and(collect($p['escolaridade'])->firstWhere('key', 'medio_completo')['value'])->toBe(1)
        ->and(collect($p['meses'])->last())->toMatchArray(['label' => 'nov', 'value' => 5])
        ->and($p['meses'])->toHaveCount(12);
});

it('respeita a situação e o projeto escolhidos', function () {
    seedPerfil();
    $proj = Project::factory()->create(['tenant_id' => $this->tenant->id]);
    $b = Beneficiary::where('race_color', 'branca')->first();
    ProjectPerson::create(['tenant_id' => $this->tenant->id, 'project_id' => $proj->id, 'name' => $b->name, 'beneficiary_id' => $b->id]);

    $svc = app(BeneficiaryProfileService::class);
    expect($svc->build($this->tenant->id, null, 'active')['total'])->toBe(4)
        ->and($svc->build($this->tenant->id, $proj->id)['total'])->toBe(1);
});

it('nunca conta beneficiários de outra organização', function () {
    seedPerfil();
    $outro = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    Beneficiary::create(['tenant_id' => $outro->id, 'name' => 'De fora', 'status' => 'active', 'gender' => 'feminino']);

    expect(app(BeneficiaryProfileService::class)->build($this->tenant->id)['total'])->toBe(5)
        ->and(app(BeneficiaryProfileService::class)->build($outro->id)['total'])->toBe(1);
});

it('a tela mostra os gráficos com links para a lista filtrada', function () {
    seedPerfil();

    $this->get('/ngo/beneficiaries')
        ->assertOk()
        ->assertSee('Perfil dos beneficiários')
        ->assertSee('Cor ou raça (categorias do IBGE)')
        ->assertSee('Bairros com mais cadastros')
        ->assertSee('race_color=parda#lista', false)
        ->assertSee('age_bracket=crianca#lista', false)
        ->assertSee('neighborhood=Jardim+Paulistano#lista', false);
});

it('organização sem beneficiários não vê a seção', function () {
    $this->get('/ngo/beneficiaries')->assertOk()->assertDontSee('Perfil dos beneficiários');
});

it('o clique em cor/raça e em bairro filtra a lista', function () {
    seedPerfil();

    $this->get('/ngo/beneficiaries?race_color=preta')
        ->assertOk()
        ->assertViewHas('beneficiaries', fn ($page) => $page->total() === 1 && $page->first()->race_color === 'preta');

    $this->get('/ngo/beneficiaries?neighborhood=' . urlencode('Jardim Paulistano'))
        ->assertOk()
        ->assertViewHas('beneficiaries', fn ($page) => $page->total() === 2)
        ->assertSee('Remover filtro de bairro', false);
});

it('o recorte por projeto vale também para os gráficos', function () {
    seedPerfil();
    $proj = Project::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Escolinha']);
    $b = Beneficiary::where('race_color', 'branca')->first();
    ProjectPerson::create(['tenant_id' => $this->tenant->id, 'project_id' => $proj->id, 'name' => $b->name, 'beneficiary_id' => $b->id]);

    $this->get('/ngo/beneficiaries?project_id=' . $proj->id)
        ->assertOk()
        ->assertSee('Projeto Escolinha')
        ->assertViewHas('profile', fn ($p) => $p['total'] === 1);
});

it('gera o PDF do perfil em fila, no escopo escolhido', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    seedPerfil();

    $res = $this->getJson('/ngo/beneficiaries/perfil/pdf?status=active')->assertOk()->json();
    $report = \App\Models\GeneratedReport::findOrFail($res['report_id']);

    expect($report->type)->toBe('beneficiary_profile')
        ->and($report->tenant_id)->toBe($this->tenant->id)
        ->and($report->params['status'])->toBe('active')
        ->and($report->status)->toBe('done')
        ->and($report->filename)->toStartWith('perfil-beneficiarios-');

    $bytes = \Illuminate\Support\Facades\Storage::disk('local')->get($report->file_path);
    expect(substr($bytes, 0, 4))->toBe('%PDF');

    $this->getJson($res['status_url'])->assertOk()->assertJsonPath('status', 'done');
});

it('não aceita projeto de outra organização no PDF do perfil', function () {
    $outra = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $proj = Project::factory()->create(['tenant_id' => $outra->id]);

    $this->getJson('/ngo/beneficiaries/perfil/pdf?project_id=' . $proj->id)->assertNotFound();
    expect(\App\Models\GeneratedReport::count())->toBe(0);
});

it('o PDF do perfil traz os gráficos e nenhum nome de beneficiário', function () {
    seedPerfil();
    benef(['name' => 'Maria Sigilosa da Silva', 'gender' => 'feminino']);
    $profile = app(BeneficiaryProfileService::class)->build($this->tenant->id);

    $html = view('ngo.beneficiaries.perfil_pdf', [
        'profile' => $profile, 'orgName' => 'ONG EXEMPLO', 'emitter' => 'Fulana',
        'projectName' => 'Escolinha', 'status' => 'active', 'generatedAt' => '30/11/2026 10:00',
    ])->render();

    expect($html)->toContain('Projeto Escolinha · só ativos')
        ->and($html)->toContain('mulheres e meninas')
        ->and($html)->toContain('Jardim Paulistano')
        ->and($html)->toContain('Novos cadastros nos últimos 12 meses')
        ->and($html)->not->toContain('Maria Sigilosa')
        ->and($html)->not->toContain('<svg');
});

it('o PDF do perfil avisa quando não há cadastros', function () {
    $html = view('ngo.beneficiaries.perfil_pdf', [
        'profile' => ['total' => 0], 'orgName' => 'ONG', 'emitter' => 'Fulana',
        'projectName' => null, 'status' => null, 'generatedAt' => '30/11/2026 10:00',
    ])->render();

    expect($html)->toContain('Nenhum beneficiário cadastrado neste filtro.');
});

it('a tela de beneficiários mostra o botão de PDF com o filtro atual', function () {
    seedPerfil();
    $proj = Project::factory()->create(['tenant_id' => $this->tenant->id]);
    ProjectPerson::create(['tenant_id' => $this->tenant->id, 'project_id' => $proj->id, 'beneficiary_id' => Beneficiary::first()->id, 'name' => 'x']);

    $this->get('/ngo/beneficiaries?project_id=' . $proj->id)
        ->assertOk()
        ->assertSee('Baixar PDF')
        ->assertSee('/ngo/beneficiaries/perfil/pdf?project_id=' . $proj->id, false);
});

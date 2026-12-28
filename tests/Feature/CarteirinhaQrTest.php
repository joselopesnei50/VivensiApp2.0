<?php

use App\Models\ClassAttendance;
use App\Models\ClassSession;
use App\Models\Project;
use App\Models\ProjectClass;
use App\Models\ProjectClassEnrollment;
use App\Models\ProjectPerson;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CarteirinhaCode;

/**
 * Carteirinha com QR: imprimir as carteirinhas e marcar presença lendo o QR
 * com a câmera do celular da equipe (para quem não tem celular).
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function cartSetup(): array
{
    $t = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo', 'name' => 'OSC Girassol']);
    $u = User::factory()->create(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active']);
    $p = Project::create(['tenant_id' => $t->id, 'name' => 'Música', 'budget' => 1, 'start_date' => '2026-01-01', 'status' => 'active']);
    $turma = ProjectClass::create(['tenant_id' => $t->id, 'project_id' => $p->id, 'name' => 'Violão', 'status' => 'ativo']);
    $al = [];
    foreach (['Ana' => 'ativo', 'Bia' => 'ativo', 'Caio' => 'ativo', 'Davi' => 'inativo'] as $nome => $st) {
        $al[$nome] = ProjectPerson::create(['tenant_id' => $t->id, 'project_id' => $p->id, 'name' => $nome, 'enrollment_status' => $st]);
    }
    // turma Violão: só Ana e Bia
    foreach (['Ana', 'Bia'] as $nome) {
        ProjectClassEnrollment::create(['tenant_id' => $t->id, 'project_class_id' => $turma->id, 'project_person_id' => $al[$nome]->id, 'enrolled_at' => now()->subMonth(), 'status' => 'ativo']);
    }
    $s = ClassSession::create(['tenant_id' => $t->id, 'project_id' => $p->id, 'project_class_id' => $turma->id, 'title' => 'Violão', 'date' => now()->toDateString(), 'mode' => 'fechada']);

    return [$t, $u, $p, $turma, $s, $al];
}

it('o código da carteirinha não tem nome, não se adivinha e só vale na própria organização', function () {
    [$t, $u, $p, $turma, $s, $al] = cartSetup();
    $code = CarteirinhaCode::make($al['Ana']);

    expect($code)->toMatch('/^\d+-[a-f0-9]{12}$/')
        ->and(CarteirinhaCode::url($al['Ana']))->toEndWith('/carteirinha/' . $code)->not->toContain('Ana')
        ->and(CarteirinhaCode::person('https://vivensi.app.br/carteirinha/' . $code, $t->id)->id)->toBe($al['Ana']->id)
        ->and(CarteirinhaCode::person($code, $t->id)->id)->toBe($al['Ana']->id);

    // trocar o número não serve; o mesmo código em outra organização não vale
    [$id, $sig] = explode('-', $code);
    expect(CarteirinhaCode::person(($id + 1) . '-' . $sig, $t->id))->toBeNull()
        ->and(CarteirinhaCode::person($code, $t->id + 999))->toBeNull()
        ->and(CarteirinhaCode::person('https://outro.site/qualquer', $t->id))->toBeNull();
});

it('a folha de impressão traz os participantes ativos, filtra por turma e por pessoa', function () {
    [$t, $u, $p, $turma, $s, $al] = cartSetup();

    $html = $this->actingAs($u)->get("/projects/{$p->id}/carteirinhas")->assertOk()->getContent();
    expect($html)->toContain('Ana')->toContain('Bia')->toContain('Caio')->not->toContain('"Davi"')
        ->toContain('Imprimir 3 carteirinhas')
        ->toContain(str_replace('/', '\/', '/carteirinha/' . CarteirinhaCode::make($al['Ana'])))
        ->toContain('js/vendor/qrcode-1.4.4.min.js');

    $this->actingAs($u)->get("/projects/{$p->id}/carteirinhas?turma={$turma->id}")->assertSee('Imprimir 2 carteirinhas');
    $this->actingAs($u)->get("/projects/{$p->id}/carteirinhas?pessoa={$al['Caio']->id}")->assertSee('Imprimir 1 carteirinha');
});

it('imprimir é só para quem faz a chamada e só da própria organização', function () {
    [$t, $u, $p] = cartSetup();
    $employee = User::factory()->create(['tenant_id' => $t->id, 'role' => 'employee', 'status' => 'active']);
    $this->actingAs($employee)->get("/projects/{$p->id}/carteirinhas")->assertForbidden();

    $t2 = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $outro = User::factory()->create(['tenant_id' => $t2->id, 'role' => 'ngo', 'status' => 'active']);
    $this->actingAs($outro)->get("/projects/{$p->id}/carteirinhas")->assertNotFound();
});

it('ler a carteirinha marca presença uma vez e avisa se já estava', function () {
    [$t, $u, $p, $turma, $s, $al] = cartSetup();
    $url = "/projects/{$p->id}/class-sessions/{$s->id}/carteirinha";

    $r = $this->actingAs($u)->postJson($url, ['codigo' => CarteirinhaCode::url($al['Ana'])])->assertOk();
    expect($r->json())->toMatchArray(['ok' => true, 'nome' => 'Ana', 'ja' => false, 'presentes' => 1]);
    $a = ClassAttendance::where('class_session_id', $s->id)->where('project_person_id', $al['Ana']->id)->first();
    expect($a->status)->toBe('presente')->and($a->checked_in_via)->toBe('professor');

    expect($this->actingAs($u)->postJson($url, ['codigo' => CarteirinhaCode::make($al['Ana'])])->json('ja'))->toBeTrue();
    expect(ClassAttendance::where('class_session_id', $s->id)->count())->toBe(1);

    // quem estava com falta passa a presente
    ClassAttendance::create(['tenant_id' => $t->id, 'class_session_id' => $s->id, 'project_person_id' => $al['Bia']->id, 'status' => 'falta', 'checked_in_via' => 'professor', 'checked_in_at' => now()]);
    $this->actingAs($u)->postJson($url, ['codigo' => CarteirinhaCode::make($al['Bia'])])->assertOk();
    expect(ClassAttendance::where('project_person_id', $al['Bia']->id)->value('status'))->toBe('presente');
});

it('recusa carteirinha falsa, de quem não está na turma e de outro projeto', function () {
    [$t, $u, $p, $turma, $s, $al] = cartSetup();
    $url = "/projects/{$p->id}/class-sessions/{$s->id}/carteirinha";

    $this->actingAs($u)->postJson($url, ['codigo' => '/carteirinha/' . $al['Ana']->id . '-000000000000'])
        ->assertStatus(422)->assertJson(['ok' => false, 'erro' => 'Carteirinha não reconhecida. Confira se é desta organização.']);

    $this->actingAs($u)->postJson($url, ['codigo' => CarteirinhaCode::make($al['Caio'])])
        ->assertStatus(422)->assertJson(['erro' => 'Caio não está na lista desta aula.']);

    $p2 = Project::create(['tenant_id' => $t->id, 'name' => 'Teatro', 'budget' => 1, 'start_date' => '2026-01-01', 'status' => 'active']);
    $eva = ProjectPerson::create(['tenant_id' => $t->id, 'project_id' => $p2->id, 'name' => 'Eva', 'enrollment_status' => 'ativo']);
    $this->actingAs($u)->postJson($url, ['codigo' => CarteirinhaCode::make($eva)])
        ->assertStatus(422)->assertJson(['erro' => 'Eva é de outro projeto.']);

    expect(ClassAttendance::where('class_session_id', $s->id)->count())->toBe(0);
});

it('marcar pela carteirinha é só da equipe que faz a chamada e da própria organização', function () {
    [$t, $u, $p, $turma, $s, $al] = cartSetup();
    $url = "/projects/{$p->id}/class-sessions/{$s->id}/carteirinha";
    $code = CarteirinhaCode::make($al['Ana']);

    $employee = User::factory()->create(['tenant_id' => $t->id, 'role' => 'employee', 'status' => 'active']);
    $this->actingAs($employee)->postJson($url, ['codigo' => $code])->assertForbidden();

    $t2 = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $outro = User::factory()->create(['tenant_id' => $t2->id, 'role' => 'ngo', 'status' => 'active']);
    $this->actingAs($outro)->postJson($url, ['codigo' => $code])->assertNotFound();

    expect(ClassAttendance::count())->toBe(0);
});

it('abrir a carteirinha pela câmera comum: só logado e só na própria organização', function () {
    [$t, $u, $p, $turma, $s, $al] = cartSetup();
    $code = CarteirinhaCode::make($al['Ana']);

    $this->get('/carteirinha/' . $code)->assertRedirect('/login');

    $this->actingAs($u)->get('/carteirinha/' . $code)->assertOk()
        ->assertSee('Ana')->assertSee('Aulas de hoje')->assertSee('Violão')->assertSee('Marcar presença');

    // de outra organização: não mostra nada
    $t2 = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $outro = User::factory()->create(['tenant_id' => $t2->id, 'role' => 'ngo', 'status' => 'active']);
    $this->actingAs($outro)->get('/carteirinha/' . $code)->assertNotFound()->assertSee('Carteirinha não reconhecida')->assertDontSee('Aulas de hoje')->assertDontSee('CARTEIRINHA DE PARTICIPANTE');

    // a equipe vê, mas não marca
    $employee = User::factory()->create(['tenant_id' => $t->id, 'role' => 'employee', 'status' => 'active']);
    $this->actingAs($employee)->get('/carteirinha/' . $code)->assertOk()->assertSee('Ana')->assertDontSee('Marcar presença');
});

it('a aula tem o leitor de carteirinhas e o site libera a câmera só para ele mesmo', function () {
    [$t, $u, $p, $turma, $s] = cartSetup();

    $r = $this->actingAs($u)->get("/projects/{$p->id}/class-sessions/{$s->id}")->assertOk();
    expect($r->getContent())->toContain('Ler carteirinhas')->toContain('Imprimir carteirinhas')
        ->toContain('js\/vendor\/jsqr-1.4.0.js')->toContain("carteirinhas?turma={$turma->id}");
    expect($r->headers->get('Permissions-Policy'))->toContain('camera=(self)')->toContain('geolocation=()');
    expect(file_exists(public_path('js/vendor/jsqr-1.4.0.js')))->toBeTrue();

    $employee = User::factory()->create(['tenant_id' => $t->id, 'role' => 'employee', 'status' => 'active']);
    $this->actingAs($employee)->get("/projects/{$p->id}/class-sessions/{$s->id}")->assertOk()->assertDontSee('Ler carteirinhas');
});

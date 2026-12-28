<?php

use App\Models\ClassAttendance;
use App\Models\ClassSession;
use App\Models\Project;
use App\Models\ProjectPerson;
use App\Models\Tenant;
use App\Models\User;

/**
 * Chamada por QR code: a equipe mostra (ou imprime) o QR do link de chamada
 * da aula e acompanha quantos já marcaram presença.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function qrSetup(): array
{
    $t = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $u = User::factory()->create(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active']);
    $p = Project::create(['tenant_id' => $t->id, 'name' => 'Música', 'budget' => 1, 'start_date' => '2026-01-01', 'status' => 'active']);
    $alunos = [];
    foreach (['Ana', 'Bia', 'Caio'] as $nome) {
        $alunos[$nome] = ProjectPerson::create(['tenant_id' => $t->id, 'project_id' => $p->id, 'name' => $nome, 'enrollment_status' => 'ativo']);
    }
    $s = ClassSession::create(['tenant_id' => $t->id, 'project_id' => $p->id, 'title' => 'Violão', 'date' => now()->toDateString(), 'mode' => 'fechada']);

    return [$t, $u, $p, $s, $alunos];
}

it('com o link ativo, a aula oferece mostrar o QR na tela e baixar para imprimir', function () {
    [$t, $u, $p, $s] = qrSetup();
    $this->actingAs($u)->post("/projects/{$p->id}/class-sessions/{$s->id}/token/generate")->assertRedirect();

    $html = $this->actingAs($u)->get("/projects/{$p->id}/class-sessions/{$s->id}")->assertOk()->getContent();

    expect($html)->toContain('Mostrar QR na tela')
        ->toContain('Baixar QR para imprimir')
        ->toContain('js/vendor/qrcode-1.4.4.min.js')
        ->toContain('/chamada/' . $s->fresh()->public_token)
        ->toContain(str_replace('/', '\\/', "/projects/{$p->id}/class-sessions/{$s->id}/presencas"));
    expect(file_exists(public_path('js/vendor/qrcode-1.4.4.min.js')))->toBeTrue();
});

it('sem link, ou com o link vencido, não mostra o QR', function () {
    [$t, $u, $p, $s] = qrSetup();
    $this->actingAs($u)->get("/projects/{$p->id}/class-sessions/{$s->id}")->assertOk()->assertDontSee('Mostrar QR na tela');

    $s->public_token = 'x' . str_repeat('a', 47);
    $s->public_enabled_until = now()->subMinute();
    $s->save();
    $this->actingAs($u)->get("/projects/{$p->id}/class-sessions/{$s->id}")->assertOk()
        ->assertDontSee('Mostrar QR na tela')->assertSee('Regerar');
});

it('o contador mostra só números: presentes e total da turma', function () {
    [$t, $u, $p, $s, $alunos] = qrSetup();
    foreach (['Ana' => 'presente', 'Bia' => 'presente', 'Caio' => 'falta'] as $nome => $st) {
        ClassAttendance::create(['tenant_id' => $t->id, 'class_session_id' => $s->id, 'project_person_id' => $alunos[$nome]->id, 'status' => $st, 'checked_in_via' => 'link_publico', 'checked_in_at' => now()]);
    }

    $r = $this->actingAs($u)->getJson("/projects/{$p->id}/class-sessions/{$s->id}/presencas")->assertOk();
    expect($r->json())->toBe(['presentes' => 2, 'total' => 3]);
    expect($r->getContent())->not->toContain('Ana');

    $s->update(['mode' => 'aberta']);
    expect($this->actingAs($u)->getJson("/projects/{$p->id}/class-sessions/{$s->id}/presencas")->json('total'))->toBeNull();
});

it('o contador é só da equipe que faz a chamada e só da própria organização', function () {
    [$t, $u, $p, $s] = qrSetup();

    $employee = User::factory()->create(['tenant_id' => $t->id, 'role' => 'employee', 'status' => 'active']);
    $this->actingAs($employee)->getJson("/projects/{$p->id}/class-sessions/{$s->id}/presencas")->assertForbidden();

    $t2 = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);
    $outro = User::factory()->create(['tenant_id' => $t2->id, 'role' => 'ngo', 'status' => 'active']);
    $this->actingAs($outro)->getJson("/projects/{$p->id}/class-sessions/{$s->id}/presencas")->assertNotFound();

    auth()->logout();
    $this->getJson("/projects/{$p->id}/class-sessions/{$s->id}/presencas")->assertUnauthorized();
});

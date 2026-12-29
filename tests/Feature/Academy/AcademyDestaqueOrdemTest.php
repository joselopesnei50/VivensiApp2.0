<?php

use App\Http\Middleware\RequireTwoFactor;
use App\Models\Course;
use App\Models\Tenant;
use App\Models\User;

/*
| Vivensi Academy: o admin escolhe o curso em destaque e a ordem da lista.
*/

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => 'super_admin', 'email' => 'sa_' . uniqid() . '@example.com']);
    $this->aluno = User::factory()->create([
        'tenant_id' => Tenant::factory()->create(['subscription_status' => 'active'])->id, 'role' => 'ngo',
    ]);
    $this->asAdmin = fn () => $this->withoutMiddleware(RequireTwoFactor::class)->actingAs($this->admin);
});

function cursoAcad(string $t, int $pos, array $x = []): Course
{
    return Course::create(array_merge(['title' => $t, 'slug' => \Illuminate\Support\Str::slug($t) . '-' . uniqid(), 'is_active' => true, 'position' => $pos], $x));
}

it('a página mostra o destaque escolhido; sem escolha, o primeiro da lista', function () {
    $a = cursoAcad('Curso A', 1); $b = cursoAcad('Curso B', 2); $c = cursoAcad('Curso C', 3);
    $this->actingAs($this->aluno)->get('/academy')->assertOk()->assertViewHas('featured', fn ($f) => $f->id === $a->id);

    $c->update(['is_featured' => true]);
    $this->actingAs($this->aluno)->get('/academy')->assertOk()
        ->assertViewHas('featured', fn ($f) => $f->id === $c->id)
        ->assertViewHas('courses', fn ($l) => $l->pluck('title')->all() === ['Curso A', 'Curso B', 'Curso C']);
});

it('destaque inativo não aparece: volta para o primeiro da lista', function () {
    $a = cursoAcad('Curso A', 1); cursoAcad('Curso B', 2, ['is_featured' => true, 'is_active' => false]);
    $this->actingAs($this->aluno)->get('/academy')->assertOk()->assertViewHas('featured', fn ($f) => $f->id === $a->id);
});

it('curso criado pelo admin entra no começo da lista', function () {
    cursoAcad('Curso A', 1); cursoAcad('Curso B', 2);
    ($this->asAdmin)()->post('/admin/academy', ['title' => 'Curso Novo', 'is_active' => '1'])->assertRedirect();

    $this->actingAs($this->aluno)->get('/academy')->assertOk()
        ->assertViewHas('courses', fn ($l) => $l->pluck('title')->all() === ['Curso Novo', 'Curso A', 'Curso B']);
});

it('as setas sobem e descem o curso; nas pontas não faz nada', function () {
    $a = cursoAcad('Curso A', 1); $b = cursoAcad('Curso B', 2); $c = cursoAcad('Curso C', 3);
    $ordem = fn () => Course::ordered()->pluck('title')->all();

    ($this->asAdmin)()->post("/admin/academy/{$c->id}/mover", ['dir' => 'up'])->assertRedirect();
    expect($ordem())->toBe(['Curso A', 'Curso C', 'Curso B']);
    ($this->asAdmin)()->post("/admin/academy/{$a->id}/mover", ['dir' => 'down'])->assertRedirect();
    expect($ordem())->toBe(['Curso C', 'Curso A', 'Curso B']);
    ($this->asAdmin)()->post("/admin/academy/{$c->id}/mover", ['dir' => 'up'])->assertRedirect();   // já é o primeiro
    expect($ordem())->toBe(['Curso C', 'Curso A', 'Curso B']);
    ($this->asAdmin)()->post("/admin/academy/{$b->id}/mover", ['dir' => 'sideways'])->assertSessionHasErrors('dir');
});

it('só um curso fica em destaque; tocar de novo tira o destaque', function () {
    $a = cursoAcad('Curso A', 1); $b = cursoAcad('Curso B', 2);
    ($this->asAdmin)()->post("/admin/academy/{$a->id}/destaque")->assertRedirect();
    ($this->asAdmin)()->post("/admin/academy/{$b->id}/destaque")->assertRedirect();
    expect($a->fresh()->is_featured)->toBeFalse()->and($b->fresh()->is_featured)->toBeTrue();

    ($this->asAdmin)()->post("/admin/academy/{$b->id}/destaque")->assertRedirect();
    expect(Course::where('is_featured', true)->count())->toBe(0);
});

it('a lista do admin mostra a mesma ordem, as setas e a estrela', function () {
    cursoAcad('Curso B', 2); cursoAcad('Curso A', 1, ['is_featured' => true]);
    $r = ($this->asAdmin)()->get('/admin/academy')->assertOk()->assertSee('Em destaque')->assertSee('Subir Curso A', false);
    expect(strpos($r->getContent(), 'Curso A'))->toBeLessThan(strpos($r->getContent(), 'Curso B'));
});

it('quem não é admin não muda ordem nem destaque', function () {
    $a = cursoAcad('Curso A', 1); cursoAcad('Curso B', 2);
    $this->actingAs($this->aluno)->post("/admin/academy/{$a->id}/destaque");
    $this->actingAs($this->aluno)->post("/admin/academy/{$a->id}/mover", ['dir' => 'down']);
    expect($a->fresh()->is_featured)->toBeFalse()->and($a->fresh()->position)->toBe(1);
});

it('destaque sem capa mostra o ícone, não uma imagem quebrada', function () {
    cursoAcad('Curso A', 1, ['is_featured' => true, 'thumbnail_url' => null]);
    $this->actingAs($this->aluno)->get('/academy')->assertOk()
        ->assertSee('EM DESTAQUE')->assertDontSee('src="" alt="Curso A"', false);
});

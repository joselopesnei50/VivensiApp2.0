<?php

use App\Models\RequisitoLegal;
use App\Models\Tenant;
use App\Models\User;

/**
 * Compartilhar para a Vivensi (app no Android): o celular manda a foto ou o PDF
 * para /compartilhar, o app guarda no aparelho e a pessoa escolhe onde entra.
 */

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['type' => 'ngo', 'name' => 'OSC Girassol', 'subscription_status' => 'active']);
    $this->ngo = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'ngo', 'status' => 'active']);
});

it('o app se oferece no menu Compartilhar para fotos e PDF', function () {
    $m = json_decode(file_get_contents(public_path('manifest.json')), true);

    expect($m['share_target']['action'])->toBe('/compartilhar')
        ->and($m['share_target']['method'])->toBe('POST')
        ->and($m['share_target']['enctype'])->toBe('multipart/form-data')
        ->and($m['share_target']['params']['files'][0]['name'])->toBe('arquivos')
        ->and($m['share_target']['params']['files'][0]['accept'])->toContain('application/pdf', 'image/jpeg');
});

it('o service worker recebe o arquivo, guarda só no aparelho e não apaga essa caixa ao atualizar', function () {
    $sw = file_get_contents(public_path('sw.js'));

    expect($sw)->toContain("const SHARE_CACHE = 'share-inbox';")
        ->toContain("u.pathname === '/compartilhar'")
        ->toContain("Response.redirect('/compartilhar?recebido=' + files.length, 303)")
        // a limpeza ao ativar só apaga caixas "vivensi-…"; a dos arquivos fica
        ->toContain("k.startsWith('vivensi-') && k !== STATIC_CACHE")
        ->not->toContain("SHARE_CACHE = 'vivensi-");
});

it('sem o app ativo, o envio cai no servidor e só redireciona, sem guardar nada', function () {
    \Illuminate\Support\Facades\Storage::fake('local');

    $this->post('/compartilhar', ['arquivos' => [\Illuminate\Http\UploadedFile::fake()->image('nota.jpg')]])
        ->assertStatus(303)->assertRedirect('/compartilhar?erro=1');

    expect(\Illuminate\Support\Facades\Storage::disk('local')->allFiles())->toBe([]);
});

it('quem não entrou na conta é levado ao login', function () {
    $this->get('/compartilhar')->assertRedirect('/login');
});

it('gestora vê despesa e documento da organização, com os documentos da Conformidade', function () {
    $base = ['eixo' => 'mrosc', 'enunciado' => 'Teste', 'periodicidade' => 'anual', 'risco' => 'medio', 'vigente_de' => '2024-01-01', 'ativo' => true];
    RequisitoLegal::forceCreate($base + ['codigo' => 'T-001', 'tipo' => 'B', 'titulo' => 'Estatuto social registrado']);
    RequisitoLegal::forceCreate($base + ['codigo' => 'T-002', 'tipo' => 'A', 'titulo' => 'Declaração simples']);

    $html = $this->actingAs($this->ngo)->get('/compartilhar')->assertOk()->getContent();

    expect($html)->toContain('Anexar a uma nova despesa')
        ->toContain('Guardar como documento da organização')
        ->toContain('Estatuto social registrado')
        ->not->toContain('Declaração simples')          // só os que pedem documento
        ->toContain("caches.open(CACHE)")
        ->toContain('Funciona no Android');
})->skip(fn () => !\Illuminate\Support\Facades\Schema::hasTable('requisitos_legais'), 'sem a tabela de requisitos');

it('coordenação vê só a despesa; equipe não vê destino nenhum', function () {
    $manager = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'manager', 'status' => 'active']);
    $employee = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'employee', 'status' => 'active']);

    $this->actingAs($manager)->get('/compartilhar')->assertOk()
        ->assertSee('Anexar a uma nova despesa')->assertDontSee('Guardar como documento da organização');

    $this->actingAs($employee)->get('/compartilhar')->assertOk()
        ->assertDontSee('Anexar a uma nova despesa')->assertDontSee('Guardar como documento da organização')
        ->assertSee('O seu perfil não tem um lugar para receber arquivos');
});

it('os formulários recebem o arquivo compartilhado e sair da conta apaga o que ficou no aparelho', function () {
    $html = $this->actingAs($this->ngo)->get('/transactions/create')->assertOk()->getContent();

    expect($html)->toContain("q.get('compartilhado') !== '1'")
        ->toContain("new CustomEvent('vivensi:file'")
        ->toContain("input.addEventListener('vivensi:file'")
        ->toContain('global-logout-form"], form[action$="/logout"] button\')) caches.delete(CACHE)')
        ->toContain('Arquivo compartilhado esperando');

    $this->get('/login')->assertDontSee("caches.delete(CACHE)", false);
});

<?php

use App\Models\Tenant;
use App\Models\User;
use App\Models\WebauthnCredential;
use App\Services\Auth\PasskeyService;

/**
 * Entrar com digital ou rosto (WebAuthn / passkey).
 * O "aparelho" aqui é um autenticador de software: chave EC P-256 de verdade,
 * assinaturas de verdade — o servidor confere tudo como faria com um celular.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

final class FakeAparelho
{
    public $key;
    public string $credId;
    public int $count = 0;

    public function __construct(public string $origin = 'http://localhost', public string $rpId = 'localhost')
    {
        $this->key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $this->credId = random_bytes(32);
    }

    private static function head(int $major, int $n): string
    {
        if ($n < 24) return chr(($major << 5) | $n);
        if ($n < 256) return chr(($major << 5) | 24) . chr($n);

        return chr(($major << 5) | 25) . pack('n', $n);
    }

    /** CBOR mínimo: int, texto, bytes (['b' => ...]) e mapas */
    public static function cbor($v): string
    {
        if (is_int($v)) return $v >= 0 ? self::head(0, $v) : self::head(1, -1 - $v);
        if (is_string($v)) return self::head(3, strlen($v)) . $v;
        if (is_array($v) && array_key_exists('b', $v) && count($v) === 1) return self::head(2, strlen($v['b'])) . $v['b'];
        $out = self::head(5, count($v));
        foreach ($v as $k => $x) {
            $out .= self::cbor(is_string($k) && ltrim($k, '-') !== '' && is_numeric($k) ? (int) $k : $k) . self::cbor($x);
        }

        return $out;
    }

    private function cose(): string
    {
        $d = openssl_pkey_get_details($this->key)['ec'];
        // mapa COSE EC2: chaves inteiras em ordem
        return self::head(5, 5)
            . self::cbor(1) . self::cbor(2)
            . self::cbor(3) . self::cbor(-7)
            . self::cbor(-1) . self::cbor(1)
            . self::cbor(-2) . self::cbor(['b' => str_pad($d['x'], 32, "\0", STR_PAD_LEFT)])
            . self::cbor(-3) . self::cbor(['b' => str_pad($d['y'], 32, "\0", STR_PAD_LEFT)]);
    }

    private function client(string $type, string $challengeB64u): string
    {
        return json_encode(['type' => $type, 'challenge' => $challengeB64u, 'origin' => $this->origin, 'crossOrigin' => false]);
    }

    public function create(array $opts, int $flags = 0x45): array
    {
        $cd = $this->client('webauthn.create', $opts['publicKey']['challenge']);
        $auth = hash('sha256', $this->rpId, true) . chr($flags) . pack('N', 0)
            . str_repeat("\0", 16) . pack('n', strlen($this->credId)) . $this->credId . $this->cose();
        $att = self::cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => ['b' => $auth]]);

        return ['clientDataJSON' => PasskeyService::b64u($cd), 'attestationObject' => PasskeyService::b64u($att), 'name' => 'Android · Chrome'];
    }

    public function get(array $opts, ?string $userHandle, int $flags = 0x05): array
    {
        $this->count++;
        $cd = $this->client('webauthn.get', $opts['publicKey']['challenge']);
        $auth = hash('sha256', $this->rpId, true) . chr($flags) . pack('N', $this->count);
        openssl_sign($auth . hash('sha256', $cd, true), $sig, $this->key, OPENSSL_ALGO_SHA256);

        return [
            'id' => PasskeyService::b64u($this->credId),
            'clientDataJSON' => PasskeyService::b64u($cd),
            'authenticatorData' => PasskeyService::b64u($auth),
            'signature' => PasskeyService::b64u($sig),
            'userHandle' => $userHandle === null ? null : PasskeyService::b64u($userHandle),
        ];
    }
}

function bioUser(array $extra = []): User
{
    config(['app.url' => 'http://localhost']);
    $t = Tenant::factory()->create(['subscription_status' => 'active', 'type' => 'ngo']);

    return User::factory()->create(array_merge(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active'], $extra));
}

/** cadastra o aparelho como a pessoa logada faria no perfil */
function bioCadastra(User $u, FakeAparelho $ap): void
{
    $opts = test()->actingAs($u)->postJson('/profile/biometria/opcoes')->assertOk()->json();
    test()->postJson('/profile/biometria', $ap->create($opts))->assertOk()->assertJson(['ok' => true]);
}

it('só quem está logado cadastra aparelho; as opções pedem digital/rosto do próprio aparelho', function () {
    $this->postJson('/profile/biometria/opcoes')->assertStatus(401);

    $u = bioUser();
    $o = $this->actingAs($u)->postJson('/profile/biometria/opcoes')->assertOk()->json('publicKey');

    expect($o['rp']['id'])->toBe('localhost')
        ->and($o['user']['id'])->toBe(PasskeyService::b64u((string) $u->id))
        ->and($o['authenticatorSelection']['userVerification'])->toBe('required')
        ->and($o['authenticatorSelection']['authenticatorAttachment'])->toBe('platform')
        ->and($o['authenticatorSelection']['residentKey'])->toBe('required')
        ->and(session(PasskeyService::SESSION_CHALLENGE))->toBe($o['challenge'])
        // pedido no padrão simples que o Android aceita
        ->and($o)->not->toHaveKey('extensions')
        ->and($o['attestation'])->toBe('none')
        ->and(array_column($o['pubKeyCredParams'], 'alg'))->toBe([-7, -257])
        ->and($o['timeout'])->toBe(90000);
});

it('cadastra o aparelho guardando só a chave pública, e entra com a digital sem pedir o código de 2 etapas', function () {
    $u = bioUser(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()]);
    $ap = new FakeAparelho();

    // com 2 etapas ligada, só cadastra depois de digitar o código
    $this->actingAs($u)->postJson('/profile/biometria/opcoes')->assertStatus(423);
    $this->withSession(['2fa_verified' => true]);
    bioCadastra($u, $ap);

    $c = WebauthnCredential::where('user_id', $u->id)->sole();
    expect($c->credential_id)->toBe(PasskeyService::b64u($ap->credId))
        ->and($c->public_key)->toContain('BEGIN PUBLIC KEY')
        ->and($c->name)->toBe('Android · Chrome');

    // sai e volta pela tela de entrada
    auth()->logout();
    $this->flushSession();
    $opts = $this->postJson('/login/biometria/opcoes')->assertOk()->json();
    expect($opts['publicKey']['userVerification'])->toBe('required');

    $r = $this->postJson('/login/biometria', $ap->get($opts, (string) $u->id))->assertOk();
    expect($r->json('redirect'))->toBe('/dashboard');
    $this->assertAuthenticatedAs($u);
    expect(session('2fa_verified'))->toBeTrue();

    $c->refresh();
    expect($c->sign_count)->toBe(1)->and($c->last_used_at)->not->toBeNull();
    expect($u->fresh()->last_login_at)->not->toBeNull();
});

it('recusa assinatura falsa, desafio reaproveitado, aparelho de outro site e quem está suspenso', function () {
    $u = bioUser();
    $ap = new FakeAparelho();
    bioCadastra($u, $ap);
    auth()->logout();
    $this->flushSession();

    // assinatura de outro aparelho (chave diferente, mesmo id)
    $falso = new FakeAparelho();
    $falso->credId = $ap->credId;
    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $this->postJson('/login/biometria', $falso->get($opts, (string) $u->id))->assertStatus(422);
    $this->assertGuest();

    // o mesmo desafio não vale duas vezes
    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $ok = $ap->get($opts, (string) $u->id);
    $this->postJson('/login/biometria', $falso->get($opts, (string) $u->id))->assertStatus(422);
    $this->postJson('/login/biometria', $ok)->assertStatus(422)->assertJsonPath('erro', fn ($e) => str_contains($e, 'tempo acabou'));
    $this->assertGuest();

    // site falso imitando a Vivensi
    $phish = new FakeAparelho('https://vivensi-login.example.com');
    $phish->key = $ap->key;
    $phish->credId = $ap->credId;
    $phish->count = 50;
    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $this->postJson('/login/biometria', $phish->get($opts, (string) $u->id))->assertStatus(422);
    $this->assertGuest();

    // sem confirmar a digital (só tocou na tela)
    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $this->postJson('/login/biometria', $ap->get($opts, (string) $u->id, 0x01))->assertStatus(422);
    $this->assertGuest();

    // dono do aparelho trocado na resposta
    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $this->postJson('/login/biometria', $ap->get($opts, '999999'))->assertStatus(422);
    $this->assertGuest();

    // suspenso
    $u->update(['status' => 'suspended']);
    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $this->postJson('/login/biometria', $ap->get($opts, (string) $u->id))->assertStatus(403);
    $this->assertGuest();
});

it('aparelho removido não entra mais; aparelho desconhecido recebe 404', function () {
    $u = bioUser();
    $ap = new FakeAparelho();
    bioCadastra($u, $ap);
    auth()->logout();
    $this->flushSession();

    $outro = new FakeAparelho();
    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $this->postJson('/login/biometria', $outro->get($opts, (string) $u->id))->assertStatus(404);

    WebauthnCredential::where('user_id', $u->id)->delete();
    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $this->postJson('/login/biometria', $ap->get($opts, (string) $u->id))->assertStatus(404);
    $this->assertGuest();
});

it('só o dono remove o próprio aparelho', function () {
    $u = bioUser();
    $ap = new FakeAparelho();
    bioCadastra($u, $ap);
    $c = WebauthnCredential::where('user_id', $u->id)->sole();

    $intruso = bioUser();
    $this->actingAs($intruso)->delete('/profile/biometria/' . $c->id)->assertNotFound();
    expect(WebauthnCredential::count())->toBe(1);

    $this->actingAs($u)->delete('/profile/biometria/' . $c->id)->assertRedirect();
    expect(WebauthnCredential::count())->toBe(0);
});

it('quem já está logado não usa a entrada por digital; cadastro sem desafio é recusado', function () {
    $u = bioUser();
    $this->actingAs($u)->postJson('/login/biometria/opcoes')->assertOk()->assertExactJson(['ok' => true, 'redirect' => '/dashboard']);

    $ap = new FakeAparelho();
    $this->actingAs($u)->postJson('/profile/biometria', $ap->create(['publicKey' => ['challenge' => 'abc']]))
        ->assertStatus(422)->assertJsonPath('erro', fn ($e) => str_contains($e, 'tempo acabou'));
    expect(WebauthnCredential::count())->toBe(0);
});

it('cadastro com desafio trocado ou sem confirmar a digital é recusado', function () {
    $u = bioUser();
    $ap = new FakeAparelho();
    $this->actingAs($u)->postJson('/profile/biometria/opcoes')->assertOk();
    $this->postJson('/profile/biometria', $ap->create(['publicKey' => ['challenge' => PasskeyService::b64u(random_bytes(32))]]))->assertStatus(422);

    $opts = $this->postJson('/profile/biometria/opcoes')->json();
    $this->postJson('/profile/biometria', $ap->create($opts, 0x41))->assertStatus(422);   // sem UV
    expect(WebauthnCredential::count())->toBe(0);
});

it('tela de entrada tem o botão (escondido até o aparelho ter digital ativada) e o perfil tem o cartão', function () {
    $this->get('/login')->assertOk()->assertSee('id="bioBtn"', false)->assertSee('js/biometria.js', false);

    $u = bioUser();
    $ap = new FakeAparelho();
    bioCadastra($u, $ap);
    $this->actingAs($u)->get('/profile')->assertOk()
        ->assertSee('Entrar com digital ou rosto')
        ->assertSee('Android · Chrome')
        ->assertSee('Ativar neste aparelho');
});

it('a entrada com senha continua mandando cada um para o seu painel', function () {
    $u = bioUser();
    expect(\App\Http\Controllers\LoginController::homeFor($u))->toBe('/dashboard');
    $u->role = 'super_admin';
    expect(\App\Http\Controllers\LoginController::homeFor($u))->toBe('/admin');
});

it('"Manter-me conectado" funciona: marcado, fica conectado por 90 dias; desmarcado, não', function () {
    $u = bioUser(['password' => bcrypt('Senha@12345'), 'email' => 'ana@exemplo.org']);
    $nome = auth()->guard('web')->getRecallerName();

    $r = $this->post('/login', ['email' => 'ana@exemplo.org', 'password' => 'Senha@12345', 'remember' => 'on']);
    $r->assertRedirect('/dashboard');
    $c = collect($r->headers->getCookies())->first(fn ($c) => $c->getName() === $nome);
    expect($c)->not->toBeNull();
    $dias = ($c->getExpiresTime() - time()) / 86400;
    expect($dias)->toBeGreaterThan(89)->toBeLessThan(91);

    auth()->logout();
    $this->flushSession();
    $r = $this->post('/login', ['email' => 'ana@exemplo.org', 'password' => 'Senha@12345']);
    $r->assertRedirect('/dashboard');
    expect(collect($r->headers->getCookies())->first(fn ($c) => $c->getName() === $nome))->toBeNull();
});

it('quem entra com a digital também fica conectado', function () {
    $u = bioUser();
    $ap = new FakeAparelho();
    bioCadastra($u, $ap);
    auth()->logout();
    $this->flushSession();

    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $r = $this->postJson('/login/biometria', $ap->get($opts, (string) $u->id))->assertOk();
    $nome = auth()->guard('web')->getRecallerName();
    expect(collect($r->headers->getCookies())->first(fn ($c) => $c->getName() === $nome))->not->toBeNull();
});

it('depois de entrar com a senha aparece o convite da digital uma vez só', function () {
    $u = bioUser(['password' => bcrypt('Senha@12345'), 'email' => 'bia@exemplo.org', 'welcome_dismissed_at' => now()]);
    $this->post('/login', ['email' => 'bia@exemplo.org', 'password' => 'Senha@12345'])->assertRedirect('/dashboard');

    $this->get('/dashboard')->assertOk()->assertSee('id="digital-convite"', false)
        ->assertSee('Entrar com a digital da próxima vez?');
    $this->get('/dashboard')->assertOk()->assertDontSee('id="digital-convite"', false);
});

it('com 2 etapas ligada, o convite espera o código e aparece depois dele', function () {
    $u = bioUser(['password' => bcrypt('Senha@12345'), 'email' => 'caio@exemplo.org', 'welcome_dismissed_at' => now(),
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()]);
    $this->post('/login', ['email' => 'caio@exemplo.org', 'password' => 'Senha@12345']);
    $this->get('/dashboard')->assertRedirect();          // vai para o código
    expect(session('convite_digital'))->toBeTrue();       // o convite continua guardado

    $this->withSession(['2fa_verified' => true])->get('/dashboard')->assertOk()->assertSee('id="digital-convite"', false);
});

it('ao ativar, o servidor guarda o aviso no aparelho e a tela de entrada mostra o botão mesmo sem a marca do celular', function () {
    $u = bioUser();
    $ap = new FakeAparelho();
    $opts = $this->actingAs($u)->postJson('/profile/biometria/opcoes')->json();
    $r = $this->postJson('/profile/biometria', $ap->create($opts))->assertOk();
    $c = collect($r->headers->getCookies())->first(fn ($c) => $c->getName() === 'vv_passkey');
    expect($c)->not->toBeNull()->and($c->isHttpOnly())->toBeTrue()
        ->and(($c->getExpiresTime() - time()) / 86400)->toBeGreaterThan(300);

    auth()->logout();
    $this->flushSession();
    $this->withCookie('vv_passkey', '1')->get('/login')->assertOk()->assertSee('window.VV_PASSKEY_SERVIDOR = true', false);
    $this->withCookie('vv_passkey', 'x')->get('/login')->assertOk()->assertSee('window.VV_PASSKEY_SERVIDOR = false', false);
});

it('aparelho que não está mais cadastrado apaga o aviso guardado', function () {
    bioUser();
    $outro = new FakeAparelho();
    $opts = $this->postJson('/login/biometria/opcoes')->json();
    $r = $this->postJson('/login/biometria', $outro->get($opts, '1'))->assertStatus(404);
    $c = collect($r->headers->getCookies())->first(fn ($c) => $c->getName() === 'vv_passkey');
    expect($c)->not->toBeNull()->and($c->getExpiresTime())->toBeLessThan(time());
});

it('quando o celular recusa, o motivo técnico vai para o registro (sem dado pessoal) — só para quem está logado', function () {
    \Illuminate\Support\Facades\Log::spy();
    $this->postJson('/profile/biometria/falha', ['name' => 'NotReadableError'])->assertStatus(401);

    $u = bioUser();
    $this->actingAs($u)->postJson('/profile/biometria/falha', [
        'name' => 'NotReadableError', 'message' => 'An unknown error occurred while talking to the credential manager.', 'etapa' => 'ativar',
    ])->assertOk();
    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => $msg === 'Digital recusada pelo aparelho'
        && $ctx['erro'] === 'NotReadableError' && $ctx['etapa'] === 'ativar' && !array_key_exists('email', $ctx));

    $this->postJson('/profile/biometria/falha', ['name' => str_repeat('x', 61)])->assertStatus(422);
    $this->postJson('/profile/biometria/falha', ['etapa' => 'outra'])->assertStatus(422);
});

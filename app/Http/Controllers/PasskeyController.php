<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WebauthnCredential;
use App\Services\Auth\PasskeyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Entrar com digital ou rosto (WebAuthn / passkey).
 *
 * Cadastrar: quem está logado (e já passou pelo código de 2 etapas, se usa)
 * cadastra o aparelho; o servidor guarda só a chave pública.
 * Entrar: o aparelho assina o desafio com a digital/o rosto; a chave pública
 * confere. Conta como verificação em duas etapas (aparelho + biometria).
 */
class PasskeyController extends Controller
{
    public function __construct(private PasskeyService $pk)
    {
    }

    /** Aviso guardado no aparelho pelo servidor: "este aparelho tem digital ativada" (400 dias). */
    public const COOKIE = 'vv_passkey';

    private function lembraAparelho($response)
    {
        return $response->withCookie(cookie(self::COOKIE, '1', 60 * 24 * 400, null, null, null, true, false, 'lax'));
    }

    private function fail(string $msg, int $status = 422)
    {
        return response()->json(['ok' => false, 'erro' => $msg], $status);
    }

    // ── Cadastrar este aparelho (logado) ──────────────────────────────────────

    public function registerOptions(Request $request)
    {
        $u = $request->user();
        $w = $this->pk->lib();
        $exclude = WebauthnCredential::where('user_id', $u->id)->pluck('credential_id')
            ->map(fn ($c) => PasskeyService::unb64u($c))->all();

        // aparelho com digital/rosto embutido; a chave fica guardada nele
        $args = PasskeyService::plainCreateArgs(
            $w->getCreateArgs((string) $u->id, (string) $u->email, (string) $u->name, 90, true, true, false, $exclude)
        );
        $this->pk->keepChallenge($w);

        return response()->json($args);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'clientDataJSON'    => 'required|string|max:8192',
            'attestationObject' => 'required|string|max:32768',
            'name'              => 'nullable|string|max:120',
        ]);
        $challenge = $this->pk->pullChallenge();
        if (!$challenge) {
            return $this->fail('O tempo acabou. Toque em "Ativar neste aparelho" de novo.');
        }

        try {
            $res = $this->pk->lib()->processCreate(
                PasskeyService::unb64u($data['clientDataJSON']),
                PasskeyService::unb64u($data['attestationObject']),
                $challenge,
                true,   // exige a digital/o rosto (não só tocar)
                true,
                false,  // não exige certificado de fabricante
                false
            );
        } catch (\Throwable $e) {
            report($e);
            return $this->fail('Não deu para ativar neste aparelho. Tente de novo.');
        }

        $cred = WebauthnCredential::updateOrCreate(
            ['credential_id' => PasskeyService::b64u($res->credentialId)],
            [
                'user_id'    => $request->user()->id,
                'public_key' => $res->credentialPublicKey,
                'sign_count' => (int) ($res->signatureCounter ?? 0),
                'name'       => $data['name'] ?: 'Aparelho',
            ]
        );

        return $this->lembraAparelho(response()->json(['ok' => true, 'id' => $cred->id]));
    }

    public function destroy(Request $request, int $id)
    {
        WebauthnCredential::where('user_id', $request->user()->id)->findOrFail($id)->delete();

        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : back()->with('success', 'Aparelho removido. Ele não entra mais com digital ou rosto.');
    }

    // ── Entrar com digital ou rosto (visitante) ───────────────────────────────

    public function loginOptions()
    {
        if (Auth::check()) {   // já entrou (outra aba): só leva ao painel
            return response()->json(['ok' => true, 'redirect' => LoginController::homeFor(Auth::user())]);
        }
        $w = $this->pk->lib();
        // sem lista de chaves: o aparelho oferece a que tiver para este site
        $args = $w->getGetArgs([], 90, true, true, true, true, true, true);
        $this->pk->keepChallenge($w);

        return response()->json($args);
    }

    public function login(Request $request)
    {
        if (Auth::check()) {
            return response()->json(['ok' => true, 'redirect' => LoginController::homeFor(Auth::user())]);
        }
        $data = $request->validate([
            'id'                => 'required|string|max:1024',
            'clientDataJSON'    => 'required|string|max:8192',
            'authenticatorData' => 'required|string|max:8192',
            'signature'         => 'required|string|max:2048',
            'userHandle'        => 'nullable|string|max:512',
        ]);
        $challenge = $this->pk->pullChallenge();
        if (!$challenge) {
            return $this->fail('O tempo acabou. Toque em "Entrar com digital ou rosto" de novo.');
        }

        $cred = WebauthnCredential::where('credential_id', $data['id'])->first();
        if (!$cred) {
            return $this->fail('Este aparelho não está mais cadastrado. Entre com e-mail e senha e ative a digital de novo.', 404)
                ->withCookie(cookie()->forget(self::COOKIE));
        }
        if (!empty($data['userHandle']) && PasskeyService::unb64u($data['userHandle']) !== (string) $cred->user_id) {
            return $this->fail('Não deu para confirmar. Entre com e-mail e senha.');
        }

        $w = $this->pk->lib();
        try {
            $w->processGet(
                PasskeyService::unb64u($data['clientDataJSON']),
                PasskeyService::unb64u($data['authenticatorData']),
                PasskeyService::unb64u($data['signature']),
                $cred->public_key,
                $challenge,
                $cred->sign_count > 0 ? $cred->sign_count : null,   // contador parado (0) é normal em chave sincronizada
                true,
                true
            );
        } catch (\Throwable $e) {
            return $this->fail('Não deu para confirmar a digital. Tente de novo ou entre com e-mail e senha.');
        }

        /** @var User|null $user */
        $user = $cred->user;
        if (!$user || $user->status === 'suspended') {
            return $this->fail('Seu acesso foi suspenso pelo administrador da organização.', 403);
        }

        $cred->update(['sign_count' => (int) ($w->getSignatureCounter() ?? $cred->sign_count), 'last_used_at' => now()]);

        Auth::login($user, true);   // quem entra com a digital fica conectado
        $request->session()->regenerate();
        $request->session()->put('2fa_verified', true);   // aparelho + biometria = duas provas
        $user->update(['last_login_at' => now()]);

        return $this->lembraAparelho(response()->json(['ok' => true, 'redirect' => LoginController::homeFor($user)]));
    }

    /**
     * O celular recusou criar a chave (erro do próprio aparelho, antes de falar
     * com o servidor). Manda o motivo técnico ao Sentry para a equipe ver,
     * sem dado pessoal: só o nome/mensagem do erro e o modelo do navegador.
     */
    public function falha(Request $request)
    {
        $d = $request->validate([
            'name'    => 'nullable|string|max:60',
            'message' => 'nullable|string|max:300',
            'etapa'   => 'nullable|string|in:ativar,entrar',
        ]);
        $ua = substr((string) $request->userAgent(), 0, 300);
        $nome = preg_replace('/[^A-Za-z]/', '', (string) ($d['name'] ?? 'Erro')) ?: 'Erro';

        \Illuminate\Support\Facades\Log::warning('Digital recusada pelo aparelho', ['erro' => $nome, 'mensagem' => $d['message'] ?? null, 'etapa' => $d['etapa'] ?? null, 'ua' => $ua]);
        if (app()->bound('sentry')) {
            \Sentry\withScope(function (\Sentry\State\Scope $scope) use ($d, $nome, $ua) {
                $scope->setTag('area', 'digital');
                $scope->setTag('erro_aparelho', $nome);
                $scope->setContext('digital', ['mensagem' => $d['message'] ?? null, 'etapa' => $d['etapa'] ?? null, 'navegador' => $ua]);
                \Sentry\captureMessage('Digital recusada pelo aparelho: ' . $nome, \Sentry\Severity::warning());
            });
        }

        return response()->json(['ok' => true]);
    }
}

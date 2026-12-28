<?php

namespace App\Services\Auth;

use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;

/**
 * Entrar com digital ou rosto (WebAuthn / passkey), com a biblioteca
 * lbuchs/webauthn. O desafio fica na sessão e vale para uma tentativa só.
 * O site (rpId) é o domínio de APP_URL — o navegador só usa a chave nele.
 */
class PasskeyService
{
    public const SESSION_CHALLENGE = 'webauthn.challenge';

    public function rpId(): string
    {
        return (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
    }

    public function lib(): WebAuthn
    {
        // último parâmetro: o navegador recebe os binários em base64url
        return new WebAuthn('Vivensi', $this->rpId(), ['none', 'packed', 'android-key', 'android-safetynet', 'apple', 'fido-u2f', 'tpm'], true);
    }

    /**
     * Deixa o pedido de cadastro no padrão mais simples, que todo gerenciador
     * de chaves aceita (Android/Google, Samsung, iPhone, Windows):
     * sem a extensão inventada "exts" da biblioteca, sem pedir atestado do
     * fabricante e só com ES256 (todos têm) e RS256 (Windows).
     */
    public static function plainCreateArgs(object $args): object
    {
        $pk = $args->publicKey;
        unset($pk->extensions);
        $pk->attestation = 'none';
        $pk->pubKeyCredParams = array_values(array_filter($pk->pubKeyCredParams, fn ($p) => in_array($p->alg, [-7, -257], true)));
        foreach ($pk->excludeCredentials ?? [] as $c) {
            $c->transports = ['internal', 'hybrid'];
        }

        return $args;
    }

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64u(string $s): string
    {
        $s = strtr($s, '-_', '+/');

        return (string) base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    }

    public function keepChallenge(WebAuthn $w): void
    {
        session()->put(self::SESSION_CHALLENGE, self::b64u($w->getChallenge()->getBinaryString()));
    }

    /** O desafio guardado (e já apagado: vale uma vez só). */
    public function pullChallenge(): ?ByteBuffer
    {
        $c = session()->pull(self::SESSION_CHALLENGE);

        return $c ? new ByteBuffer(self::unb64u($c)) : null;
    }
}

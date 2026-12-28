<?php

namespace App\Support;

use App\Models\ProjectPerson;

/**
 * Código da carteirinha do participante (QR).
 *
 * O QR leva só "/carteirinha/{id}-{assinatura}": nenhum nome ou documento. A assinatura
 * (HMAC com a APP_KEY) inclui a organização, então o código não se adivinha
 * trocando o número e não vale em outra organização. Quem lê o QR sem estar
 * logado na organização não vê nada.
 */
class CarteirinhaCode
{
    public static function sig(int $tenantId, int $personId): string
    {
        return substr(hash_hmac('sha256', "carteirinha|{$tenantId}|{$personId}", (string) config('app.key')), 0, 12);
    }

    public static function make(ProjectPerson $person): string
    {
        return $person->id . '-' . self::sig((int) $person->tenant_id, (int) $person->id);
    }

    public static function url(ProjectPerson $person): string
    {
        return url('/carteirinha/' . self::make($person));
    }

    /** Extrai o código de um texto lido pela câmera (link completo ou só o código). */
    public static function parse(?string $raw): ?string
    {
        if (preg_match('#(?:^|/carteirinha/)(\d{1,10})-([a-f0-9]{12})(?:[/?\#]|$)#', trim((string) $raw), $m)) {
            return $m[1] . '-' . $m[2];
        }

        return null;
    }

    /** A pessoa da carteirinha, se o código é válido para esta organização. */
    public static function person(?string $code, int $tenantId): ?ProjectPerson
    {
        $code = self::parse($code);
        if (!$code || $tenantId <= 0) {
            return null;
        }
        [$id, $sig] = explode('-', $code, 2);
        if (!hash_equals(self::sig($tenantId, (int) $id), $sig)) {
            return null;
        }

        return ProjectPerson::withoutGlobalScopes()->where('tenant_id', $tenantId)->find((int) $id);
    }
}

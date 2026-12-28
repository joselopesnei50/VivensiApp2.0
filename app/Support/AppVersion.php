<?php

namespace App\Support;

/**
 * Versão do sistema que está no ar: o commit do Git que o deploy aplicou
 * (deploy.sh faz "git merge --ff-only origin/main"). O app compara com a
 * versão da página aberta para avisar "Nova versão disponível".
 * Sem Git (ex.: testes), usa a data do sw.js.
 */
class AppVersion
{
    private static ?string $cached = null;

    public static function current(): string
    {
        if (self::$cached !== null) {
            return self::$cached;
        }

        return self::$cached = self::fromGit() ?? ('t' . (@filemtime(public_path('sw.js')) ?: '0'));
    }

    /** Só para os testes. */
    public static function forget(): void
    {
        self::$cached = null;
    }

    private static function fromGit(): ?string
    {
        $git = base_path('.git');
        $head = @file_get_contents($git . '/HEAD');
        if ($head === false) {
            return null;
        }
        $head = trim($head);
        if (preg_match('/^[0-9a-f]{40}$/', $head)) {
            return substr($head, 0, 12);
        }
        if (!preg_match('#^ref: (refs/[\w./-]+)$#', $head, $m)) {
            return null;
        }
        $ref = @file_get_contents($git . '/' . $m[1]);
        if ($ref !== false && preg_match('/^[0-9a-f]{40}/', trim($ref))) {
            return substr(trim($ref), 0, 12);
        }
        // ref empacotada (git gc)
        $packed = @file_get_contents($git . '/packed-refs');
        if ($packed !== false && preg_match('#^([0-9a-f]{40}) ' . preg_quote($m[1], '#') . '$#m', $packed, $p)) {
            return substr($p[1], 0, 12);
        }

        return null;
    }
}

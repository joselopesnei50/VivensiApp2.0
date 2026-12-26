<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Cache;

/**
 * Evita repetir todo dia o mesmo resumo no sininho/celular: só avisa de novo
 * quando a situação muda ou depois de alguns dias sem mudança.
 */
class DigestGate
{
    public static function shouldSend(string $key, string $signature, int $days = 7): bool
    {
        $cacheKey = 'push_digest:'.$key;
        $last = Cache::get($cacheKey);
        if (is_array($last) && ($last['sig'] ?? null) === $signature && now()->timestamp - (int) ($last['at'] ?? 0) < $days * 86400) {
            return false;
        }
        Cache::put($cacheKey, ['sig' => $signature, 'at' => now()->timestamp], now()->addDays($days + 30));

        return true;
    }
}

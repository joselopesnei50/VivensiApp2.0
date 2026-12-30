<?php

namespace App\Services\AiCosts;

/**
 * De qual organização é a chamada de IA em andamento. Jobs não têm usuário
 * logado, então informam aqui. Zerado no início de cada job.
 */
class AiUsageContext
{
    private static ?int $tenantId = null;

    public static function setTenant(int|string|null $tenantId): void
    {
        self::$tenantId = $tenantId ? (int) $tenantId : null;
    }

    public static function tenantId(): ?int
    {
        return self::$tenantId;
    }
}

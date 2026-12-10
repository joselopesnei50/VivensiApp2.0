<?php

namespace App\Support;

use App\Models\EmailCampaign;

/**
 * Campanhas de e-mail são dados da organização que as criou. No painel do
 * super admin a Vivensi só vê e mexe nas próprias campanhas (do tenant do
 * super admin, ou sem tenant). Das campanhas de clientes, só dados
 * operacionais (organização, data, quantidade, status) na aba de logs.
 */
class AdminCampaignScope
{
    public static function ownTenantId(): ?int
    {
        $id = auth()->user()?->tenant_id;

        return $id ? (int) $id : null;
    }

    public static function isOwn(EmailCampaign $c): bool
    {
        return $c->tenant_id === null || (int) $c->tenant_id === self::ownTenantId();
    }

    /** Restringe a consulta às campanhas da Vivensi. */
    public static function own($query)
    {
        $own = self::ownTenantId();

        return $query->where(function ($w) use ($own) {
            $w->whereNull('tenant_id');
            if ($own) {
                $w->orWhere('tenant_id', $own);
            }
        });
    }
}

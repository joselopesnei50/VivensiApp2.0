<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Beneficiaries\CaseAlertService;
use App\Services\Push\DigestGate;
use Illuminate\Console\Command;

/**
 * Resumo diário dos alertas do acompanhamento de beneficiários, no sininho e no celular.
 * O texto NUNCA leva nome nem dado do beneficiário (aparece na tela bloqueada):
 * só a contagem e o link para o acompanhamento. Repete só se mudar ou a cada 7 dias.
 */
class BeneficiaryCaseAlertsDigest extends Command
{
    protected $signature = 'beneficiaries:alerts-digest';

    protected $description = 'Avisa gestores (sininho e celular) quando há casos de beneficiários precisando de atenção.';

    public function handle(CaseAlertService $alerts): int
    {
        $sent = 0;
        $tenantIds = Tenant::withoutGlobalScopes()->where('subscription_status', 'active')->pluck('id');

        foreach ($tenantIds as $tenantId) {
            try {
                $all = $alerts->all((int) $tenantId);
            } catch (\Throwable $e) {
                $this->warn("tenant {$tenantId}: {$e->getMessage()}");

                continue;
            }
            $violacao = count($all[CaseAlertService::VIOLACAO]);
            $total = $violacao + count($all[CaseAlertService::SEM_RETORNO]) + count($all[CaseAlertService::SEM_ATENDIMENTO]);
            if ($total === 0) {
                continue;
            }

            $sig = collect($all)->map(fn ($rows) => collect($rows)->pluck('beneficiary_id')->sort()->implode(','))->implode('|');
            if (! DigestGate::shouldSend("beneficiaries:{$tenantId}", $sig)) {
                continue;
            }

            $userIds = User::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('status', 'active')
                ->whereIn('role', ['ngo', 'manager'])->pluck('id');

            $title = $total === 1 ? '1 caso precisa de atenção' : "{$total} casos precisam de atenção";
            $msg = $violacao
                ? ($violacao === 1 ? 'Inclui 1 possível violação de direitos sem Conselho Tutelar. ' : "Inclui {$violacao} possíveis violações de direitos sem Conselho Tutelar. ").'Veja no acompanhamento.'
                : 'Atendimentos e encaminhamentos parados. Veja no acompanhamento de beneficiários.';

            $sent += Notification::toUsers($userIds, $title, $msg, route('ngo.beneficiaries.cases', [], false), $violacao ? 'danger' : 'warning', (int) $tenantId, 'beneficiarios');
        }

        $this->info("Avisos criados: {$sent}");

        return self::SUCCESS;
    }
}

<?php

namespace App\Services\Sdr;

use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrPlan;
use App\Models\SystemSetting;

/** O dia e a semana do agente SDR. */
class SdrAgent
{
    public function __construct(
        private SdrPlanner $planner,
        private SdrResearcher $researcher,
        private SdrLeadReview $leads,
        private SdrNotifier $notifier,
    ) {}

    public static function enabled(): bool
    {
        return (bool) SystemSetting::getValue('sdr_enabled', false);
    }

    public function daily(): array
    {
        $plan = SdrPlan::approved();
        $stats = ['leads' => 0];
        try {
            $stats['leads'] = $this->leads->run($plan);
        } catch (\Throwable $e) {
            SdrAction::log('erro', 'Revisão dos contatos novos falhou: ' . $e->getMessage());
        }
        if ($plan) {
            try {
                $stats += $this->researcher->run($plan);
            } catch (\Throwable $e) {
                SdrAction::log('erro', 'Pesquisa do dia falhou: ' . $e->getMessage());
                $stats += ['buscas' => 0, 'encontradas' => 0, 'qualificadas' => 0, 'preparadas' => 0];
            }
        } else {
            $stats['sem_plano'] = true;
        }
        $this->notifier->daily($stats);
        return $stats;
    }

    public function weekly(): ?SdrPlan
    {
        try {
            $plan = $this->planner->propose();
        } catch (\Throwable $e) {
            SdrAction::log('erro', 'Plano da semana falhou: ' . $e->getMessage());
            $plan = null;
        }
        $this->notifier->weekly($plan);
        return $plan;
    }
}

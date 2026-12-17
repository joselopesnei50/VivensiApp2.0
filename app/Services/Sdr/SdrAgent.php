<?php

namespace App\Services\Sdr;

use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrPlan;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

/**
 * O dia e a semana do agente SDR. Ele anda sozinho: sem plano da semana,
 * monta um; pesquisa nos dias úteis; cuida dos contatos novos e dos
 * retornos. O dono só aprova o que sai.
 */
class SdrAgent
{
    private const BUSY_KEY = 'sdr:busy';

    public function __construct(
        private SdrPlanner $planner,
        private SdrResearcher $researcher,
        private SdrLeadReview $leads,
        private SdrFollowUps $followUps,
        private SdrNotifier $notifier,
    ) {}

    public static function enabled(): bool
    {
        return (bool) SystemSetting::getValue('sdr_enabled', false);
    }

    /** O que o agente está fazendo agora (para a tela mostrar e se atualizar). */
    public static function busy(): ?array
    {
        $b = Cache::get(self::BUSY_KEY);
        return is_array($b) ? $b : null;
    }

    public static function markBusy(string $what): void
    {
        Cache::put(self::BUSY_KEY, ['what' => $what, 'at' => now()->timestamp], now()->addMinutes(20));
    }

    public static function clearBusy(): void
    {
        Cache::forget(self::BUSY_KEY);
    }

    /** Plano desta semana (monta e já põe em uso se ainda não houver). */
    public function ensurePlan(?string $feedback = null): ?SdrPlan
    {
        $plan = SdrPlan::approved();
        if (!$feedback && $plan && $plan->week_start->isSameDay(now()->startOfWeek())) {
            return $plan;
        }
        try {
            $new = $this->planner->propose($feedback);
            return $new->status === 'aprovado' ? $new : $plan;
        } catch (\Throwable $e) {
            SdrAction::log('erro', ($feedback ? 'Não deu para refazer o plano: ' : 'Plano da semana falhou: ') . $e->getMessage());
            return $plan;
        }
    }

    /** Rodada completa: plano (se faltar), contatos novos, retornos, pesquisa e resumo. */
    public function daily(): array
    {
        $plan = $this->ensurePlan();
        $stats = ['leads' => 0, 'retornos' => 0];
        try {
            $stats['leads'] = $this->leads->run($plan);
        } catch (\Throwable $e) {
            SdrAction::log('erro', 'Revisão dos contatos novos falhou: ' . $e->getMessage());
        }
        try {
            $stats['retornos'] = $this->followUps->run();
        } catch (\Throwable $e) {
            SdrAction::log('erro', 'Retornos falharam: ' . $e->getMessage());
        }
        if ($plan) {
            try {
                $stats += $this->researcher->run($plan);
            } catch (\Throwable $e) {
                SdrAction::log('erro', 'Pesquisa do dia falhou: ' . $e->getMessage());
            }
        } else {
            $stats['sem_plano'] = true;
        }
        $stats += ['buscas' => 0, 'encontradas' => 0, 'qualificadas' => 0, 'preparadas' => 0];
        $this->notifier->daily($stats);
        return $stats;
    }

    /** Ao longo do dia: só contatos novos (avisa no WhatsApp se houver). */
    public function leadsOnly(): int
    {
        try {
            $n = $this->leads->run(SdrPlan::approved());
        } catch (\Throwable $e) {
            SdrAction::log('erro', 'Revisão dos contatos novos falhou: ' . $e->getMessage());
            return 0;
        }
        if ($n > 0) {
            $this->notifier->whatsapp("*Agente SDR*\n{$n} contato(s) novo(s) com o próximo passo pronto para você aprovar.\n" . route('admin.sdr.index'));
        }
        return $n;
    }

    /** Segunda de manhã: plano novo da semana e relatório da anterior. */
    public function weekly(): ?SdrPlan
    {
        $plan = $this->ensurePlan();
        $this->notifier->weekly($plan);
        return $plan;
    }
}

<?php

namespace App\Console\Commands;

use App\Jobs\RunStrategyDebateJob;
use App\Models\StrategySession;
use App\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Sala de Estratégia — reunião mensal automática.
 *
 * Roda todo dia pelo agendador, mas só convoca na 1ª segunda-feira do mês
 * (ou com --force). Convoca para as organizações que ligaram a opção na
 * Sala, com assinatura ativa ou em teste, uma vez por mês. A ata chega por
 * e-mail quando o Bruce termina (FinishStrategyDebateJob).
 */
class StrategyMonthlyMeeting extends Command
{
    public const TRIGGER_TYPE = 'mensal';

    protected $signature = 'strategy:monthly-meeting
        {--force : Convoca mesmo que hoje não seja a 1ª segunda-feira do mês}
        {--dry-run : Lista quem seria convocado, sem convocar}';

    protected $description = 'Convoca a reunião mensal da Sala de Estratégia (1ª segunda-feira do mês)';

    public function handle(): int
    {
        if (!config('strategy_room.enabled')) {
            $this->line('Sala de Estratégia desativada.');
            return self::SUCCESS;
        }

        $hoje = now();
        $primeiraSegunda = $hoje->isMonday() && $hoje->day <= 7;
        if (!$primeiraSegunda && !$this->option('force')) {
            $this->line('Hoje não é a 1ª segunda-feira do mês.');
            return self::SUCCESS;
        }

        $tenants = Tenant::where('strategy_monthly_enabled', true)
            ->where(function ($q) {
                $q->where('subscription_status', 'active')
                  ->orWhere(fn ($t) => $t->where('subscription_status', 'trialing')->whereDate('trial_ends_at', '>=', today()));
            })
            ->get();

        $convocadas = 0;
        foreach ($tenants as $tenant) {
            $jaTeve = StrategySession::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('trigger_type', self::TRIGGER_TYPE)
                ->where('created_at', '>=', $hoje->copy()->startOfMonth())
                ->exists();
            if ($jaTeve) {
                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("Seria convocada: tenant #{$tenant->id} ({$tenant->name})");
                continue;
            }

            $session = StrategySession::create([
                'tenant_id'    => $tenant->id,
                'trigger_type' => self::TRIGGER_TYPE,
                'agenda'       => $tenant->strategy_monthly_agenda ?: null,
                'status'       => 'em_andamento',
            ]);
            RunStrategyDebateJob::dispatch($tenant->id, $session->id);
            $convocadas++;
        }

        $this->info("Reuniões mensais convocadas: {$convocadas}.");
        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\AiBalanceSnapshot;
use App\Models\AiUsageLog;
use App\Services\AiCosts\AiBalanceService;
use Illuminate\Console\Command;

class CheckAiBalance extends Command
{
    protected $signature = 'ia:saldo';

    protected $description = 'Consulta o saldo da DeepSeek, avisa se estiver baixo e apaga registros antigos de consumo';

    public function handle(AiBalanceService $service): int
    {
        $snapshot = $service->refresh();
        $this->info($snapshot ? "Saldo: {$snapshot->currency} {$snapshot->balance}" : 'Saldo não consultado (sem chave ou DeepSeek fora do ar).');

        $limit = now()->subDays((int) config('ai_costs.keep_days'));
        AiUsageLog::where('created_at', '<', $limit)->delete();
        AiBalanceSnapshot::where('created_at', '<', $limit)->delete();

        return self::SUCCESS;
    }
}

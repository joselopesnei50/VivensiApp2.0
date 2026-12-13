<?php

namespace App\Jobs;

use App\Models\StrategySession;
use App\Services\StrategyRoom\StrategyDebateOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sala de Estratégia — fase 2 da reunião: rodada de debate e síntese do
 * Bruce. Roda depois do RunStrategyDebateJob, com tempo próprio.
 *
 * Também é usado pelo botão "Pedir a síntese de novo" ($withDebate = false),
 * quando a síntese falhou e as falas já estão gravadas.
 *
 * Sempre deixa a sessão "concluida" no fim, mesmo com erro.
 */
class FinishStrategyDebateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 420; // até 6 reações do debate + síntese do Bruce (pro, até 150 s)
    public int $tries   = 1;

    /** @param string[] $falaram */
    public function __construct(
        public int $tenantId,
        public int $sessionId,
        public array $falaram = [],
        public bool $withDebate = true,
    ) {}

    public function handle(StrategyDebateOrchestrator $orchestrator): void
    {
        try {
            $out = $orchestrator->finish($this->sessionId, $this->falaram, $this->withDebate);

            // Ata por e-mail assim que o Bruce fecha a síntese.
            if (!empty($out['sintese']) && config('strategy_room.ata_email', true)) {
                SendStrategyMinutesJob::dispatch($this->sessionId);
            }
        } catch (\Throwable $e) {
            Log::error('StrategyRoom/Finish: falhou', [
                'session_id' => $this->sessionId, 'err' => $e->getMessage(),
            ]);
            $this->close();
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('StrategyRoom/Finish: failed()', [
            'session_id' => $this->sessionId, 'err' => $e->getMessage(),
        ]);
        $this->close();
    }

    private function close(): void
    {
        StrategySession::withoutGlobalScopes()
            ->where('id', $this->sessionId)
            ->update(['status' => 'concluida', 'updated_at' => now()]);
    }
}

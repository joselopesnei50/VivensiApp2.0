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
 * Sala de Estrategia — Fase 2. Roda o debate em queue.
 *
 * Controller cria uma StrategySession vazia em_andamento e dispatcha esse job.
 * A view do detalhe faz polling (auto-refresh) ate o status virar concluida.
 *
 * So as quatro falas (tipico 60-120 s); o debate e a sintese do Bruce
 * seguem no FinishStrategyDebateJob. Se explodir, marca a session como
 * concluida.
 */
class RunStrategyDebateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 240;
    public int $tries   = 1;

    public function __construct(
        public int $tenantId,
        public int $sessionId,
    ) {}

    public function handle(StrategyDebateOrchestrator $orchestrator): void
    {
        try {
            // Fase 1: as quatro falas. A fase 2 (debate + Bruce) roda em outro
            // job, com o próprio tempo limite — tudo junto passava de 4 min e
            // o job era interrompido justo na vez do Bruce.
            $out = $orchestrator->runAgents($this->tenantId, $this->sessionId);

            $falaram = array_values(array_filter(
                ['financeiro', 'inteligencia', 'mobilizacao', 'programas'],
                fn ($a) => !empty($out[$a]),
            ));

            if ($falaram) {
                FinishStrategyDebateJob::dispatch($this->tenantId, $this->sessionId, $falaram);
            } else {
                StrategySession::withoutGlobalScopes()
                    ->where('id', $this->sessionId)
                    ->update(['status' => 'concluida']);
            }
        } catch (\Throwable $e) {
            Log::error('StrategyRoom/Job: debate falhou', [
                'session_id' => $this->sessionId,
                'tenant_id'  => $this->tenantId,
                'err'        => $e->getMessage(),
            ]);
            // Garante que a session nao fica em_andamento pra sempre
            StrategySession::withoutGlobalScopes()
                ->where('id', $this->sessionId)
                ->update(['status' => 'concluida']);
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('StrategyRoom/Job: failed()', [
            'session_id' => $this->sessionId, 'err' => $e->getMessage(),
        ]);
        StrategySession::withoutGlobalScopes()
            ->where('id', $this->sessionId)
            ->update(['status' => 'concluida']);
    }
}

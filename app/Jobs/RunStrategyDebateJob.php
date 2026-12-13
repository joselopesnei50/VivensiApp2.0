<?php

namespace App\Jobs;

use App\Enums\StrategyRoomMode;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Services\StrategyRoom\StrategyDebateOrchestrator;
use App\Services\StrategyRoom\StrategyLabels;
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
 * So as falas da equipe, em etapas de ate 3 (cada etapa e um job com o
 * proprio tempo limite; a etapa seguinte e despachada ao fim desta). O
 * debate e a sintese do Bruce seguem no FinishStrategyDebateJob. Se
 * explodir, segue para o Bruce com quem ja falou ou fecha a session.
 */
class RunStrategyDebateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 240;
    public int $tries   = 1;

    /** @param string[] $falaramAntes agentes que falaram nas etapas anteriores */
    public function __construct(
        public int $tenantId,
        public int $sessionId,
        public int $etapa = 0,
        public array $falaramAntes = [],
    ) {}

    public function handle(StrategyDebateOrchestrator $orchestrator): void
    {
        $falaram = $this->falaramAntes;

        try {
            $mode   = Tenant::find($this->tenantId)?->strategyRoomMode() ?? StrategyRoomMode::Institucional;
            $etapas = StrategyLabels::stages($mode);
            $grupo  = $etapas[$this->etapa] ?? [];

            if ($grupo) {
                $out = $orchestrator->runAgents($this->tenantId, $this->sessionId, false, $grupo);
                foreach (StrategyLabels::TEAM as $a) {
                    if (!empty($out[$a]) && !in_array($a, $falaram, true)) {
                        $falaram[] = $a;
                    }
                }
            }

            if (isset($etapas[$this->etapa + 1])) {
                $this->heartbeat();
                self::dispatch($this->tenantId, $this->sessionId, $this->etapa + 1, $falaram);
                return;
            }

            $this->next($falaram);
        } catch (\Throwable $e) {
            Log::error('StrategyRoom/Job: debate falhou', [
                'session_id' => $this->sessionId,
                'tenant_id'  => $this->tenantId,
                'etapa'      => $this->etapa,
                'err'        => $e->getMessage(),
            ]);
            // Quem já falou não se perde: o Bruce fecha com essas falas.
            $this->next($falaram);
        }
    }

    /** Fim das falas: debate + síntese, ou fecha a reunião se ninguém falou. */
    private function next(array $falaram): void
    {
        if ($falaram) {
            $this->heartbeat();
            FinishStrategyDebateJob::dispatch($this->tenantId, $this->sessionId, $falaram);
        } else {
            StrategySession::withoutGlobalScopes()
                ->where('id', $this->sessionId)
                ->update(['status' => 'concluida']);
        }
    }

    /** Mantém a reunião "viva" para a cura de sessões órfãs (10 min sem sinal). */
    private function heartbeat(): void
    {
        StrategySession::withoutGlobalScopes()
            ->where('id', $this->sessionId)
            ->update(['updated_at' => now()]);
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

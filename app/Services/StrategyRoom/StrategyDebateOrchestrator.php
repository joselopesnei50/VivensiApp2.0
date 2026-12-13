<?php

namespace App\Services\StrategyRoom;

use App\Enums\StrategyRoomMode;
use App\Models\StrategySession;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

/**
 * Sala de Estrategia — Fase 1. Orquestrador do debate.
 *
 * Cria UMA sessao, chama a equipe em sequencia (Olga, Maria, Time Vibra,
 * Sofia, Cristiane, Noêmia) e depois o Bruce; cada agente registra 1
 * StrategyMessage. Se algum agente falhar, o
 * debate segue com o que sobrou (o chefe sintetiza o que tiver), mas
 * marca a sessao apropriadamente.
 *
 * Sem paralelismo por agora — cada agente pode ter comportamento
 * observavel afetado pelo anterior (nao neste momento, mas
 * arquiteturalmente ta preparado). Fase 2+ pode paralelizar Financeiro
 * e Inteligencia se a latencia incomodar.
 */
class StrategyDebateOrchestrator
{
    public function __construct(
        private FinancialAgentService $financeiro,
        private IntelligenceAgentService $inteligencia,
        private MobilizationAgentService $mobilizacao,
        private ProgramsAgentService $programas,
        private ChiefStrategistAgentService $chefe,
        private DebateReactionService $debate,
        private ?MarketingAgentService $marketing = null,
        private ?AttendanceAgentService $atendimentos = null,
    ) {}

    /** Agente => serviço que fala por ele (null = não disponível). */
    private function speakers(): array
    {
        return [
            'financeiro'   => $this->financeiro,
            'inteligencia' => $this->inteligencia,
            'mobilizacao'  => $this->mobilizacao,
            'programas'    => $this->programas,
            'marketing'    => $this->marketing,
            'atendimentos' => $this->atendimentos,
        ];
    }

    /**
     * $sessionId opcional. Se null, cria nova sessao (CLI). Se dado, usa a
     * existente (job dispatchado pelo controller ja criou a session vazia).
     *
     * Retorna ['session_id', <agente> => array|null para cada agente da
     * equipe, 'sintese' => array|null, 'erros' => [], 'pulados' => []].
     */
    public function run(int $tenantId, ?int $sessionId = null): array
    {
        return $this->runAgents($tenantId, $sessionId, true);
    }

    /**
     * Fase 1: as falas. $only limita a uma etapa da reunião (o job da tela
     * roda as etapas em jobs separados e depois o FinishStrategyDebateJob).
     * Com $finish = true (CLI) roda tudo e já faz debate + síntese.
     */
    public function runAgents(int $tenantId, ?int $sessionId = null, bool $finish = false, ?array $only = null): array
    {
        $session = $sessionId
            ? StrategySession::withoutGlobalScopes()->findOrFail($sessionId)
            : StrategySession::create([
                'tenant_id'    => $tenantId,
                'trigger_type' => 'manual_debate',
                'status'       => 'em_andamento',
            ]);

        $agenda = $session->agenda;
        $mode   = Tenant::find($tenantId)?->strategyRoomMode() ?? StrategyRoomMode::Institucional;
        $agents = $only ?? StrategyLabels::team($mode);

        $out = ['session_id' => $session->id];
        foreach (StrategyLabels::TEAM as $a) {
            $out[$a] = null;
        }
        $out += ['sintese' => null, 'erros' => [], 'pulados' => []];

        $speakers = $this->speakers();
        foreach ($agents as $agent) {
            $service = $speakers[$agent] ?? null;
            if (!$service) {
                continue;
            }

            $r = $service->speak($tenantId, $session->id, $agenda);
            if (isset($r['skipped'])) {
                $out['pulados'][] = ['agente' => $agent, 'motivo' => $r['skipped']];
            } elseif (isset($r['error'])) {
                $out['erros'][] = ['agente' => $agent, 'msg' => $r['error']];
                Log::warning("StrategyRoom/Orquestrador: {$agent} falhou", [
                    'session' => $session->id, 'err' => $r['error'],
                ]);
            } else {
                $out[$agent] = $r;
            }
        }

        if (!$finish) {
            return $out;
        }

        // Debate e síntese — no fluxo da tela rodam num job separado
        // (FinishStrategyDebateJob) para não estourar o tempo do job.
        $falaram = array_values(array_filter(StrategyLabels::TEAM, fn ($a) => $out[$a] !== null));
        $fim = $this->finish($session->id, $falaram);
        $out['sintese'] = $fim['sintese'];
        $out['erros']   = array_merge($out['erros'], $fim['erros']);

        return $out;
    }

    /**
     * Fase 2: rodada de debate (opcional) + síntese do Bruce. Sem nenhuma
     * fala dos agentes, só encerra a sessão.
     *
     * @param  string[]  $falaram  agentes que falaram (vazio = descobre no banco)
     * @return array{sintese: ?array, erros: array}
     */
    public function finish(int $sessionId, array $falaram = [], bool $withDebate = true): array
    {
        $session = StrategySession::withoutGlobalScopes()->findOrFail($sessionId);
        $out = ['sintese' => null, 'erros' => []];

        if (!$falaram) {
            $falaram = \App\Models\StrategyMessage::withoutGlobalScopes()
                ->where('strategy_session_id', $sessionId)
                ->whereIn('agent', StrategyLabels::TEAM)
                ->pluck('agent')->unique()->values()->all();
        }

        if (!$falaram) {
            $session->update(['status' => 'concluida']);
            return $out;
        }

        // Rodada de debate: cada agente que falou reage a uma colega.
        // Falha aqui não derruba a reunião — só fica sem aquela reação.
        if ($withDebate && config('strategy_room.debate_round', true) && count($falaram) >= 2) {
            foreach ($falaram as $agent) {
                $r = $this->debate->react($session->id, $agent);
                if (isset($r['error'])) {
                    Log::warning('StrategyRoom/Orquestrador: reacao falhou', [
                        'session' => $session->id, 'agent' => $agent, 'err' => $r['error'],
                    ]);
                }
            }
        }

        $chief = $this->chefe->synthesize($session->id);
        if (isset($chief['error'])) {
            $out['erros'][] = ['agente' => 'estrategista_chefe', 'msg' => $chief['error']];
            Log::warning('StrategyRoom/Orquestrador: chefe falhou', [
                'session' => $session->id, 'err' => $chief['error'],
            ]);
            $session->update(['status' => 'concluida']);
        } else {
            $out['sintese'] = $chief;
        }

        return $out;
    }
}

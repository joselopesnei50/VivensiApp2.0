<?php

namespace App\Services\StrategyRoom;

use App\Models\StrategySession;
use Illuminate\Support\Facades\Log;

/**
 * Sala de Estrategia — Fase 1. Orquestrador do debate.
 *
 * Cria UMA sessao, chama Financeiro → Inteligencia → Chefe em sequencia,
 * cada agente registra 1 StrategyMessage. Se algum agente falhar, o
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
    ) {}

    /**
     * Retorna:
     *   [
     *     'session_id'   => int,
     *     'financeiro'   => array|null,
     *     'inteligencia' => array|null,
     *     'mobilizacao'  => array|null,
     *     'programas'    => array|null,
     *     'sintese'      => array|null,
     *     'erros'        => array,
     *   ]
     */
    /**
     * $sessionId opcional. Se null, cria nova sessao (CLI). Se dado, usa a
     * existente (job dispatchado pelo controller ja criou a session vazia).
     */
    public function run(int $tenantId, ?int $sessionId = null): array
    {
        return $this->runAgents($tenantId, $sessionId, true);
    }

    /**
     * Fase 1: as quatro falas. Com $finish = false para aí (o job da tela
     * despacha o FinishStrategyDebateJob em seguida).
     */
    public function runAgents(int $tenantId, ?int $sessionId = null, bool $finish = false): array
    {
        $session = $sessionId
            ? StrategySession::withoutGlobalScopes()->findOrFail($sessionId)
            : StrategySession::create([
                'tenant_id'    => $tenantId,
                'trigger_type' => 'manual_debate',
                'status'       => 'em_andamento',
            ]);

        $agenda = $session->agenda;

        $out = [
            'session_id'   => $session->id,
            'financeiro'   => null,
            'inteligencia' => null,
            'mobilizacao'  => null,
            'programas'    => null,
            'sintese'      => null,
            'erros'        => [],
        ];

        // 1) Financeiro
        $fin = $this->financeiro->speak($tenantId, $session->id, $agenda);
        if (isset($fin['error'])) {
            $out['erros'][] = ['agente' => 'financeiro', 'msg' => $fin['error']];
            Log::warning('StrategyRoom/Orquestrador: financeiro falhou', [
                'session' => $session->id, 'err' => $fin['error'],
            ]);
        } else {
            $out['financeiro'] = $fin;
        }

        // 2) Inteligencia
        $int = $this->inteligencia->speak($tenantId, $session->id, $agenda);
        if (isset($int['error'])) {
            $out['erros'][] = ['agente' => 'inteligencia', 'msg' => $int['error']];
            Log::warning('StrategyRoom/Orquestrador: inteligencia falhou', [
                'session' => $session->id, 'err' => $int['error'],
            ]);
        } else {
            $out['inteligencia'] = $int;
        }

        // 3) Mobilizacao
        $mob = $this->mobilizacao->speak($tenantId, $session->id, $agenda);
        if (isset($mob['error'])) {
            $out['erros'][] = ['agente' => 'mobilizacao', 'msg' => $mob['error']];
            Log::warning('StrategyRoom/Orquestrador: mobilizacao falhou', [
                'session' => $session->id, 'err' => $mob['error'],
            ]);
        } else {
            $out['mobilizacao'] = $mob;
        }

        // 4) Programas (Sofia)
        $prog = $this->programas->speak($tenantId, $session->id, $agenda);
        if (isset($prog['error'])) {
            $out['erros'][] = ['agente' => 'programas', 'msg' => $prog['error']];
            Log::warning('StrategyRoom/Orquestrador: programas falhou', [
                'session' => $session->id, 'err' => $prog['error'],
            ]);
        } else {
            $out['programas'] = $prog;
        }

        if (!$finish) {
            return $out;
        }

        // 4b + 5) Debate e síntese — no fluxo da tela rodam num job separado
        //         (FinishStrategyDebateJob) para não estourar o tempo do job.
        $falaram = array_values(array_filter(
            ['financeiro', 'inteligencia', 'mobilizacao', 'programas'],
            fn ($a) => $out[$a] !== null,
        ));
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
                ->whereIn('agent', ['financeiro', 'inteligencia', 'mobilizacao', 'programas'])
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

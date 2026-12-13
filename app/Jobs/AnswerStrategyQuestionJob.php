<?php

namespace App\Jobs;

use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Services\StrategyRoom\AttendanceAgentService;
use App\Services\StrategyRoom\ChiefStrategistAgentService;
use App\Services\StrategyRoom\FinancialAgentService;
use App\Services\StrategyRoom\IntelligenceAgentService;
use App\Services\StrategyRoom\MarketingAgentService;
use App\Services\StrategyRoom\MobilizationAgentService;
use App\Services\StrategyRoom\ProgramsAgentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sala de Estratégia: resposta de um membro da diretoria a uma pergunta do
 * gestor, depois da reunião. O agente responde com os próprios dados e
 * ferramentas, sabendo o que já foi dito na reunião.
 *
 * Sempre devolve a sessão para "concluida" no fim, mesmo com erro — e, se
 * falhar, deixa uma fala curta avisando, para a pergunta não ficar sem
 * resposta na tela.
 */
class AnswerStrategyQuestionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;
    public int $tries   = 1;

    public function __construct(
        public int $tenantId,
        public int $sessionId,
        public string $agent,
        public string $question,
    ) {}

    public function handle(): void
    {
        try {
            $result = match ($this->agent) {
                'financeiro'         => app(FinancialAgentService::class)->speak($this->tenantId, $this->sessionId, null, $this->question),
                'inteligencia'       => app(IntelligenceAgentService::class)->speak($this->tenantId, $this->sessionId, null, $this->question),
                'mobilizacao'        => app(MobilizationAgentService::class)->speak($this->tenantId, $this->sessionId, null, $this->question),
                'programas'          => app(ProgramsAgentService::class)->speak($this->tenantId, $this->sessionId, null, $this->question),
                'marketing'          => app(MarketingAgentService::class)->speak($this->tenantId, $this->sessionId, null, $this->question),
                'atendimentos'       => app(AttendanceAgentService::class)->speak($this->tenantId, $this->sessionId, null, $this->question),
                'estrategista_chefe' => app(ChiefStrategistAgentService::class)->answer($this->sessionId, $this->question),
                default              => ['error' => 'Agente desconhecido.'],
            };

            if (isset($result['error'])) {
                Log::warning('StrategyRoom/Pergunta: agente nao respondeu', [
                    'session' => $this->sessionId, 'agent' => $this->agent, 'err' => $result['error'],
                ]);
                $this->apology();
            }
        } catch (\Throwable $e) {
            Log::error('StrategyRoom/Pergunta: falhou', [
                'session' => $this->sessionId, 'agent' => $this->agent, 'err' => $e->getMessage(),
            ]);
            $this->apology();
        } finally {
            $this->close();
        }
    }

    public function failed(\Throwable $e): void
    {
        $this->close();
    }

    private function apology(): void
    {
        StrategyMessage::create([
            'tenant_id'           => $this->tenantId,
            'strategy_session_id' => $this->sessionId,
            'agent'               => $this->agent,
            'content'             => 'Não consegui consultar os dados para responder agora. Tente perguntar de novo em alguns minutos.',
            'facts_used'          => ['sistema:falha'],
            'confidence'          => 'baixa',
        ]);
    }

    private function close(): void
    {
        StrategySession::withoutGlobalScopes()
            ->where('id', $this->sessionId)
            ->update(['status' => 'concluida', 'updated_at' => now()]);
    }
}

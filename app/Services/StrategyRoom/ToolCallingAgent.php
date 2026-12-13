<?php

namespace App\Services\StrategyRoom;

use App\Enums\StrategyRoomMode;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Services\DeepSeekService;
use Illuminate\Support\Facades\Log;

/**
 * Base das falas com consulta ao painel (tools) da Sala de Estratégia.
 *
 * Mesmo ciclo dos quatro primeiros agentes: o modelo chama as ferramentas
 * (até MAX_TOOL_ITERATIONS rodadas), devolve {fala, fatos_usados, confianca}
 * e a fala vira uma StrategyMessage. As ferramentas só devolvem números
 * agregados e códigos — nunca nome, documento, contato ou texto livre.
 */
abstract class ToolCallingAgent
{
    protected const MAX_TOOL_ITERATIONS = 3;

    public function __construct(protected DeepSeekService $deepSeek) {}

    /** Chave do agente (strategy_messages.agent). */
    abstract public function key(): string;

    /** Definições das ferramentas no formato function-calling. */
    abstract protected function tools(): array;

    abstract protected function executeTool(string $name, array $args, int $tenantId): array;

    abstract protected function systemPrompt(string $mode): string;

    /** Instrução do turno do usuário (antes da pauta/pergunta). */
    abstract protected function instruction(): string;

    /** Frases que, na fala, mostram base fraca (rebaixa "alta" para "media"). */
    protected function weakSignals(): array
    {
        return ['sem dados', 'nenhum registro', 'nao ha registro', 'não há registro'];
    }

    /**
     * Motivo para não falar nesta reunião (ex.: módulo sem uso). Null = fala.
     * Só vale para a reunião — pergunta direta do gestor sempre é respondida.
     */
    protected function skipReason(int $tenantId): ?string
    {
        return null;
    }

    private function model(): string
    {
        return (string) config('strategy_room.models.' . $this->key(), 'deepseek-v4-flash');
    }

    public function speak(int $tenantId, ?int $sessionId = null, ?string $agenda = null, ?string $question = null): array
    {
        $session = $sessionId
            ? StrategySession::withoutGlobalScopes()->findOrFail($sessionId)
            : StrategySession::create([
                'tenant_id'    => $tenantId,
                'trigger_type' => 'manual_test',
                'status'       => 'em_andamento',
            ]);

        if ($question === null && ($motivo = $this->skipReason($tenantId)) !== null) {
            return ['skipped' => $motivo, 'session_id' => $session->id];
        }

        $mode = Tenant::find($tenantId)?->strategyRoomMode() ?? StrategyRoomMode::Institucional;

        $messages = [
            ['role' => 'system', 'content' => PromptRules::withLanguage($this->systemPrompt($mode))],
            ['role' => 'user',   'content' => PromptRules::userTurn(
                $this->instruction() . ' Devolva SOMENTE o JSON no formato instruido.',
                $agenda,
                $question,
                ($question && $sessionId) ? StrategyLabels::transcript($sessionId) : null,
            )],
        ];
        $tools = $this->tools();

        $rawContent  = '';
        $toolsCalled = [];

        for ($iter = 0; $iter < static::MAX_TOOL_ITERATIONS + 1; $iter++) {
            // Na última volta, sem ferramentas: obriga o modelo a responder.
            $offer    = $iter < static::MAX_TOOL_ITERATIONS ? $tools : null;
            $response = $this->deepSeek->chat($messages, $this->model(), $offer, $tenantId);

            if (isset($response['error'])) {
                Log::warning('StrategyRoom/' . $this->key() . ': DeepSeek erro', [
                    'tenant_id' => $tenantId, 'session' => $session->id, 'err' => $response['error'],
                ]);
                return ['error' => $response['error'], 'session_id' => $session->id];
            }

            $assistantMsg = data_get($response, 'choices.0.message', []);
            $toolCalls    = $assistantMsg['tool_calls'] ?? null;

            if (empty($toolCalls)) {
                $rawContent = (string) ($assistantMsg['content'] ?? '');
                break;
            }

            $messages[] = $assistantMsg;
            foreach ($toolCalls as $tc) {
                $name = (string) data_get($tc, 'function.name', '');
                $args = json_decode((string) data_get($tc, 'function.arguments', '{}'), true) ?: [];
                try {
                    $result = $this->executeTool($name, is_array($args) ? $args : [], $tenantId);
                } catch (\Throwable $e) {
                    Log::warning('StrategyRoom/' . $this->key() . ': ferramenta falhou', [
                        'tenant_id' => $tenantId, 'tool' => $name, 'err' => $e->getMessage(),
                    ]);
                    $result = ['error' => 'A consulta falhou. Diga que este dado nao esta disponivel agora.'];
                }
                if (!isset($result['error'])) {
                    $toolsCalled[] = $name;
                }

                $messages[] = [
                    'role'         => 'tool',
                    'tool_call_id' => $tc['id'] ?? '',
                    'name'         => $name,
                    'content'      => json_encode($result, JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        $parsed = self::parseJson($rawContent);
        $fala   = trim((string) ($parsed['fala'] ?? ''));
        if ($parsed === null || $fala === '') {
            Log::warning('StrategyRoom/' . $this->key() . ': resposta fora do formato', [
                'tenant_id' => $tenantId, 'session' => $session->id, 'raw_len' => strlen($rawContent),
            ]);
            if (!$sessionId) $session->update(['status' => 'concluida']);
            return ['error' => 'O modelo devolveu resposta fora do formato JSON esperado.', 'session_id' => $session->id];
        }

        $factsRaw  = is_array($parsed['fatos_usados'] ?? null) ? $parsed['fatos_usados'] : [];
        $factsUsed = array_values(array_unique(array_merge(
            array_map(fn ($t) => "tool:{$t}", array_unique($toolsCalled)),
            self::cleanHandles($factsRaw),
        )));

        $confianca = $this->reconcileConfidence(self::sanitizeConfidence($parsed['confianca'] ?? 'media'), $fala, !empty($toolsCalled));

        $message = StrategyMessage::create([
            'tenant_id'           => $tenantId,
            'strategy_session_id' => $session->id,
            'agent'               => $this->key(),
            'content'             => $this->finalizeFala($fala),
            'facts_used'          => $factsUsed,
            'confidence'          => $confianca,
        ]);

        if (!$sessionId) $session->update(['status' => 'concluida']);

        return [
            'session_id'   => $session->id,
            'message_id'   => $message->id,
            'fala'         => $message->content,
            'fatos_usados' => $factsUsed,
            'confianca'    => $confianca,
        ];
    }

    /** Último filtro antes de gravar a fala (cada agente pode reforçar). */
    protected function finalizeFala(string $fala): string
    {
        return $fala;
    }

    public static function parseJson(string $raw): ?array
    {
        $raw = trim($raw);
        if ($raw === '') return null;
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) return $decoded;
        $start = strpos($raw, '{');
        $end   = strrpos($raw, '}');
        if ($start === false || $end === false || $end <= $start) return null;
        $decoded = json_decode(substr($raw, $start, $end - $start + 1), true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function sanitizeConfidence(mixed $c): string
    {
        $c = is_string($c) ? mb_strtolower(trim($c)) : 'media';
        return in_array($c, ['alta', 'media', 'baixa'], true) ? $c : 'media';
    }

    /** Handles do modelo: descarta vazios e colagens ("a · b"). */
    private static function cleanHandles(array $raw): array
    {
        return array_values(array_filter(
            array_map(fn ($f) => is_string($f) ? trim($f) : null, $raw),
            fn ($h) => is_string($h) && $h !== '' && !str_contains($h, ' '),
        ));
    }

    private function reconcileConfidence(string $confianca, string $fala, bool $toolWasCalled): string
    {
        if (!$toolWasCalled) return 'baixa';
        if ($confianca !== 'alta') return $confianca;

        $t = mb_strtolower($fala);
        foreach ($this->weakSignals() as $flag) {
            if (str_contains($t, $flag)) return 'media';
        }
        return 'alta';
    }
}

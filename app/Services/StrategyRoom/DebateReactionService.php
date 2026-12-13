<?php

namespace App\Services\StrategyRoom;

use App\Enums\StrategyRoomMode;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Services\DeepSeekService;

/**
 * Rodada de debate da Sala de Estratégia.
 *
 * Depois que a equipe fala (Olga, Maria, Time Vibra, Sofia, Cristiane e
 * Noêmia), cada uma lê o que as
 * outras disseram e reage em 1-2 frases a UMA colega: concorda, discorda ou
 * complementa. É uma chamada curta, sem ferramentas — a reação só pode usar
 * o que já foi dito na reunião. O Bruce recebe as reações junto com as falas
 * e passa a ver onde a equipe converge e onde diverge.
 *
 * A reação é gravada como fala do próprio agente com facts_used =
 * [colega, "reacao:<posicao>"]; a tela desenha esse tipo de fala menor.
 */
class DebateReactionService
{
    public const POSITIONS = ['concorda', 'discorda', 'complementa'];

    private const AGENTS = StrategyLabels::TEAM;

    public function __construct(private DeepSeekService $deepSeek) {}

    /** Reage às falas da reunião. Devolve ['message_id'=>…] ou ['error'=>…]. */
    public function react(int $sessionId, string $agent): array
    {
        $session = StrategySession::withoutGlobalScopes()->find($sessionId);
        if (!$session || !in_array($agent, self::AGENTS, true)) {
            return ['error' => 'Sessao ou agente invalido.'];
        }

        $colegas = StrategyMessage::withoutGlobalScopes()
            ->where('strategy_session_id', $sessionId)
            ->whereIn('agent', self::AGENTS)
            ->where('agent', '!=', $agent)
            ->pluck('agent')->unique()->values()->all();
        if (!$colegas) {
            return ['error' => 'Sem colegas para reagir.'];
        }

        $mode = Tenant::find((int) $session->tenant_id)?->strategyRoomMode() ?? StrategyRoomMode::Institucional;
        $nome = StrategyLabels::persona($agent);
        $area = StrategyLabels::ROLES[$agent];
        $lista = implode(', ', array_map(fn ($c) => StrategyLabels::persona($c) . " ({$c})", $colegas));
        $perfil = $mode === StrategyRoomMode::Negocio
            ? 'O tenant e um pequeno negocio (MEI/autonomo/PJ): nada de doadores ou editais.'
            : 'O tenant e uma organizacao de impacto social.';

        $system = <<<PROMPT
Voce e {$nome}, responsavel pela area de {$area} na Sala de Estrategia do Vivensi. A equipe acabou de falar e agora e a rodada de debate. {$perfil}

## O QUE VOCE FAZ
Leia a conversa e reaja a UMA colega — a fala que mais mexe com a sua area. Diga se concorda, discorda ou complementa, e por que, do ponto de vista de {$area}. Cite a colega pelo nome. Se discordar, discorde com argumento, sem agressividade.

## REGRAS
- So use o que ja foi dito na conversa. NAO traga numero, edital ou fato novo.
- No maximo 2 frases e 45 palavras.
- Colegas possiveis: {$lista}.

## FORMATO DE SAIDA (obrigatorio — devolva SOMENTE o JSON)
{"fala": "1-2 frases", "sobre": "codigo da colega, ex.: inteligencia", "posicao": "concorda", "confianca": "media"}
- posicao: "concorda" | "discorda" | "complementa"
- confianca: "alta" | "media" | "baixa"
PROMPT;

        $messages = [
            ['role' => 'system', 'content' => PromptRules::withLanguage($system)],
            ['role' => 'user',   'content' => PromptRules::userTurn(
                "CONVERSA DA REUNIAO:\n<conversa>\n" . StrategyLabels::transcript($sessionId) . "\n</conversa>\n\nFaca a sua reacao. Devolva SOMENTE o JSON.",
                $session->agenda,
            )],
        ];

        $response = $this->deepSeek->chat($messages, config("strategy_room.models.{$agent}", 'deepseek-v4-flash'), null, (int) $session->tenant_id);
        if (isset($response['error'])) {
            return ['error' => $response['error']];
        }

        $parsed = $this->parseJson((string) data_get($response, 'choices.0.message.content', ''));
        $fala   = trim((string) ($parsed['fala'] ?? ''));
        $sobre  = mb_strtolower(trim((string) ($parsed['sobre'] ?? '')));
        $pos    = mb_strtolower(trim((string) ($parsed['posicao'] ?? '')));

        if ($fala === '') {
            return ['error' => 'Reacao fora do formato.'];
        }
        if (!in_array($sobre, $colegas, true)) {
            // O modelo às vezes devolve o nome ("Maria") em vez do código.
            $sobre = collect($colegas)->first(fn ($c) => StrategyLabels::fold(StrategyLabels::persona($c)) === StrategyLabels::fold($sobre))
                ?? collect($colegas)->first(fn ($c) => str_contains(StrategyLabels::fold($fala), StrategyLabels::fold(StrategyLabels::persona($c))))
                ?? $colegas[0];
        }
        if (!in_array($pos, self::POSITIONS, true)) {
            $pos = 'complementa';
        }
        $conf = in_array($parsed['confianca'] ?? '', ['alta', 'media', 'baixa'], true) ? $parsed['confianca'] : 'media';

        $message = StrategyMessage::create([
            'tenant_id'           => (int) $session->tenant_id,
            'strategy_session_id' => $sessionId,
            'agent'               => $agent,
            'content'             => mb_substr($fala, 0, 600),
            'facts_used'          => [$sobre, 'reacao:' . $pos],
            'confidence'          => $conf,
        ]);

        return ['message_id' => $message->id, 'sobre' => $sobre, 'posicao' => $pos];
    }

    /** Uma fala é reação de debate? */
    public static function isReaction(StrategyMessage $m): bool
    {
        foreach ((array) $m->facts_used as $f) {
            if (is_string($f) && str_starts_with($f, 'reacao:')) {
                return true;
            }
        }
        return false;
    }

    private function parseJson(string $raw): ?array
    {
        $raw = trim($raw);
        $raw = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $raw) ?? $raw;
        $start = strpos($raw, '{');
        $end   = strrpos($raw, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $decoded = json_decode(substr($raw, $start, $end - $start + 1), true);
        return is_array($decoded) ? $decoded : null;
    }
}

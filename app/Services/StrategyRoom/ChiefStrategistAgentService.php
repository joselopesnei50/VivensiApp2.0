<?php

namespace App\Services\StrategyRoom;

use App\Enums\StrategyRoomMode;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Services\DeepSeekService;
use Illuminate\Support\Facades\Log;

/**
 * Sala de Estrategia — Fase 1. Estrategista-Chefe (papel de CEO/Moderador).
 *
 * Recebe APENAS as falas dos outros agentes (a equipe de StrategyLabels::TEAM) —
 * NAO recebe dado bruto do tenant. Cf. arquitetura §3: "o moderador
 * recebe o resumo das 3 falas e sintetiza — nao o dado bruto de novo".
 *
 * Papel: sintetizar em 3-4 frases + priorizar UMA acao concreta. Nao
 * introduz fato novo — so o que os outros ja disseram. Confianca do
 * chefe e derivada da confianca dos inputs (nunca maior que o pior).
 */
class ChiefStrategistAgentService
{
    /** Tempo da chamada de síntese (s). Cabe no FinishStrategyDebateJob (300 s). */
    public const HTTP_TIMEOUT = 150;

    public const AGENT_KEY     = 'estrategista_chefe';
    public const DEFAULT_MODEL = 'deepseek-v4-pro';

    private function model(): string
    {
        return (string) config('strategy_room.models.chefe', self::DEFAULT_MODEL);
    }

    public function __construct(
        private DeepSeekService $deepSeek,
    ) {}

    /**
     * Sintetiza as falas anteriores da sessao. Retorna:
     *   - Success: ['fala','fatos_usados','confianca','session_id','message_id']
     *   - Falha:   ['error','session_id']
     */
    public function synthesize(int $sessionId): array
    {
        $session = StrategySession::withoutGlobalScopes()->find($sessionId);
        if (!$session) {
            return ['error' => "Sessao #{$sessionId} nao encontrada.", 'session_id' => $sessionId];
        }

        $priorMessages = StrategyMessage::withoutGlobalScopes()
            ->where('strategy_session_id', $sessionId)
            ->whereIn('agent', StrategyLabels::TEAM)
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get(['agent', 'content', 'confidence', 'facts_used']);

        if ($priorMessages->isEmpty()) {
            return [
                'error'      => 'Nao ha falas de agente pra sintetizar.',
                'session_id' => $sessionId,
            ];
        }

        $falasBlock  = $this->buildFalasBlock($priorMessages);
        $memoria     = $this->previousMeetingBlock($session);
        $agentsHeard = $priorMessages->pluck('agent')->unique()->values()->all();

        $mode = Tenant::find((int) $session->tenant_id)?->strategyRoomMode() ?? StrategyRoomMode::Institucional;

        $messages = [
            ['role' => 'system', 'content' => PromptRules::withLanguage($this->buildSystemPrompt($falasBlock, $mode, (string) $session->agenda, $memoria))],
            ['role' => 'user',   'content' => PromptRules::userTurn('Sintetize as falas acima e proponha ate 3 acoes, a primeira sendo a prioritaria. Devolva SOMENTE o JSON no formato instruido.', $session->agenda)],
        ];

        // O modelo do Bruce é o mais lento e o prompt é grande (falas, debate,
        // memória): 150 s numa tentativa só, em vez de 60 s x 3.
        $response = $this->deepSeek->chat($messages, $this->model(), null, (int) $session->tenant_id, self::HTTP_TIMEOUT);

        if (isset($response['error'])) {
            Log::warning('StrategyRoom/Chefe: DeepSeek erro', [
                'session' => $sessionId, 'err' => $response['error'],
            ]);
            return ['error' => $response['error'], 'session_id' => $sessionId];
        }

        $raw    = data_get($response, 'choices.0.message.content', '');
        $parsed = $this->parseJson($raw);
        if ($parsed === null) {
            Log::warning('StrategyRoom/Chefe: JSON invalido', [
                'session' => $sessionId, 'raw_len' => strlen($raw),
            ]);
            return [
                'error'      => 'O Chefe devolveu resposta fora do formato JSON esperado.',
                'session_id' => $sessionId,
            ];
        }

        $fala = trim((string) ($parsed['fala'] ?? ''));
        if ($fala === '') {
            return ['error' => 'Chefe devolveu fala vazia.', 'session_id' => $sessionId];
        }

        // fatos_usados do chefe = referencia aos agentes que citou. Filtra
        // pra so incluir agentes que efetivamente falaram nesta sessao.
        $factsRaw   = is_array($parsed['fatos_usados'] ?? null) ? $parsed['fatos_usados'] : [];
        $factsUsed  = array_values(array_intersect(
            array_map(fn ($f) => is_string($f) ? mb_strtolower(trim($f)) : '', $factsRaw),
            $agentsHeard,
        ));
        // Trave defensiva: se o chefe cita "financeiro" ou "inteligencia" na
        // fala mas esqueceu do array, mescla.
        $factsUsed = $this->mergeAgentRefsFromFala($fala, $factsUsed, $agentsHeard);

        // Confianca do chefe: nunca maior que o pior input. Se qualquer input
        // foi "baixa", chefe cai pra "media" (nao "alta"). Isso protege
        // contra o chefe sintetizar com confianca falsamente elevada.
        $chiefConf = $this->sanitizeConfidence($parsed['confianca'] ?? 'media');
        $chiefConf = $this->capConfidenceByInputs($chiefConf, $priorMessages->pluck('confidence')->all());

        $message = StrategyMessage::create([
            'tenant_id'           => (int) $session->tenant_id,
            'strategy_session_id' => $session->id,
            'agent'               => self::AGENT_KEY,
            'content'             => $fala,
            'facts_used'          => $factsUsed,
            'confidence'          => $chiefConf,
        ]);

        // O chefe fecha a sessao — e sempre a ultima fala do debate na Fase 1.
        $session->update([
            'status'          => 'concluida',
            'proposed_action' => $this->extractAction($parsed, $fala),
        ]);

        return [
            'session_id'   => $session->id,
            'message_id'   => $message->id,
            'fala'         => $fala,
            'fatos_usados' => $factsUsed,
            'confianca'    => $chiefConf,
        ];
    }

    /**
     * Resposta do Bruce a uma pergunta do gestor depois da reunião. Usa só
     * a conversa da reunião (não recebe dado bruto) e não mexe nas ações
     * propostas.
     */
    public function answer(int $sessionId, string $question): array
    {
        $session = StrategySession::withoutGlobalScopes()->find($sessionId);
        if (!$session) {
            return ['error' => "Sessao #{$sessionId} nao encontrada.", 'session_id' => $sessionId];
        }

        $mode = Tenant::find((int) $session->tenant_id)?->strategyRoomMode() ?? StrategyRoomMode::Institucional;
        $contexto = $mode === StrategyRoomMode::Negocio
            ? 'Este tenant e um pequeno negocio (MEI/autonomo/PJ): fale de clientes, vendas e faturamento, nunca de doadores ou editais.'
            : 'Este tenant e uma organizacao de impacto social (ONG/gestor de projetos).';
        $equipe  = StrategyLabels::teamLine($mode);
        $codigos = self::areaCodes($mode);

        $system = <<<PROMPT
Voce e o Bruce, Estrategista-Chefe da Sala de Estrategia do Vivensi. A reuniao ja aconteceu e o gestor fez uma pergunta direta para voce. Fala em portugues direto, com o gestor. Sem emojis.

## CONTEXTO DO TENANT
{$contexto}

## SUA EQUIPE
{$equipe}. Refira-se a elas pelo nome.

## REGRA CRITICA DE ANTI-ALUCINACAO
Voce so sabe o que foi dito na conversa da reuniao. NAO invente numero, edital, doador ou fato. Se a pergunta pede um dado que ninguem trouxe, diga isso e sugira para quem da equipe perguntar (ex.: "pergunte a Olga").

## FORMATO DE SAIDA (obrigatorio — devolva SOMENTE o JSON abaixo)
{"fala": "2-4 frases respondendo a pergunta", "fatos_usados": ["financeiro"], "confianca": "media"}
- fatos_usados: as areas da equipe cuja fala voce usou ({$codigos}).
- confianca: "alta" | "media" | "baixa".
PROMPT;

        $messages = [
            ['role' => 'system', 'content' => PromptRules::withLanguage($system)],
            ['role' => 'user',   'content' => PromptRules::userTurn('Responda a pergunta do gestor. Devolva SOMENTE o JSON no formato instruido.', $session->agenda, $question, StrategyLabels::transcript($sessionId))],
        ];

        $response = $this->deepSeek->chat($messages, $this->model(), null, (int) $session->tenant_id, 90);
        if (isset($response['error'])) {
            return ['error' => $response['error'], 'session_id' => $sessionId];
        }

        $parsed = $this->parseJson((string) data_get($response, 'choices.0.message.content', ''));
        $fala   = trim((string) ($parsed['fala'] ?? ''));
        if ($parsed === null || $fala === '') {
            return ['error' => 'O Chefe devolveu resposta fora do formato esperado.', 'session_id' => $sessionId];
        }

        $areas = StrategyLabels::TEAM;
        $facts = array_values(array_intersect(
            array_map(fn ($f) => is_string($f) ? mb_strtolower(trim($f)) : '', (array) ($parsed['fatos_usados'] ?? [])),
            $areas,
        ));
        $facts = $this->mergeAgentRefsFromFala($fala, $facts, $areas);

        $message = StrategyMessage::create([
            'tenant_id'           => (int) $session->tenant_id,
            'strategy_session_id' => $session->id,
            'agent'               => self::AGENT_KEY,
            'content'             => $fala,
            'facts_used'          => $facts,
            'confidence'          => $this->sanitizeConfidence($parsed['confianca'] ?? 'media'),
        ]);

        return ['session_id' => $session->id, 'message_id' => $message->id, 'fala' => $fala];
    }

    private function buildFalasBlock($priorMessages): string
    {
        $out = '';
        foreach ($priorMessages as $m) {
            $agent = StrategyLabels::persona((string) $m->agent) . ' — ' . (StrategyLabels::ROLES[$m->agent] ?? $m->agent);
            if (DebateReactionService::isReaction($m)) {
                $facts  = (array) $m->facts_used;
                $sobre  = StrategyLabels::persona((string) ($facts[0] ?? ''));
                $pos    = substr((string) collect($facts)->first(fn ($f) => is_string($f) && str_starts_with($f, 'reacao:')), 7);
                $agent .= " · REACAO no debate ({$pos} de {$sobre})";
            }
            $out .= "### {$agent} (confianca={$m->confidence})\n";
            $out .= trim((string) $m->content) . "\n\n";
        }
        return trim($out);
    }

    /**
     * Resumo da reunião anterior do mesmo tenant: pauta, ações e o que o
     * gestor fez com elas (aprovou → em que coluna do Kanban o card está;
     * descartou; ou nunca decidiu). Vazio se não houver reunião anterior.
     */
    private function previousMeetingBlock(StrategySession $session): string
    {
        $prev = StrategySession::withoutGlobalScopes()
            ->where('tenant_id', $session->tenant_id)
            ->where('id', '<', $session->id)
            ->where('status', 'concluida')
            ->whereNotNull('proposed_action')
            ->orderByDesc('id')
            ->first();
        if (!$prev) {
            return '';
        }

        $p     = is_array($prev->proposed_action) ? $prev->proposed_action : [];
        $acoes = is_array($p['acoes'] ?? null) ? $p['acoes'] : [];
        if (!$acoes && !empty($p['titulo'])) {
            $acoes = [[
                'titulo'  => $p['titulo'],
                'status'  => $prev->kanban_card_id ? 'aprovada' : 'proposta',
                'card_id' => $prev->kanban_card_id,
            ]];
        }
        if (!$acoes) {
            return '';
        }

        $linhas = [];
        foreach ($acoes as $a) {
            $st = $a['status'] ?? 'proposta';
            $situacao = match ($st) {
                'descartada' => 'o gestor descartou',
                'aprovada'   => $this->cardSituation($a['card_id'] ?? null),
                default      => 'o gestor nao decidiu (nao virou tarefa)',
            };
            $linhas[] = '- "' . ($a['titulo'] ?? '') . '": ' . $situacao;
        }

        $quando = $prev->created_at?->format('d/m/Y') ?? '';
        $pauta  = $prev->agenda ? "Pauta: \"{$prev->agenda}\"\n" : "Reuniao geral, sem pauta.\n";

        return "Data: {$quando}\n{$pauta}Acoes propostas e o que aconteceu com elas:\n" . implode("\n", $linhas);
    }

    private function cardSituation(?int $cardId): string
    {
        if (!$cardId) {
            return 'o gestor aprovou';
        }
        $card = \App\Models\KanbanCard::withoutGlobalScopes()->with(['column' => fn ($q) => $q->withoutGlobalScopes()])->find($cardId);
        if (!$card) {
            return 'o gestor aprovou, mas a tarefa foi apagada do Kanban';
        }
        $coluna = (string) ($card->column?->name ?? '');
        if ($card->archived_at) {
            return 'o gestor aprovou e a tarefa foi arquivada no Kanban';
        }
        if (str_contains(mb_strtolower($coluna), 'conclu')) {
            return 'o gestor aprovou e a tarefa esta CONCLUIDA no Kanban';
        }
        $prazo = $card->due_date ? ($card->due_date->isPast() ? ' (prazo vencido)' : ' (no prazo)') : '';
        return "o gestor aprovou e a tarefa esta na coluna \"{$coluna}\" do Kanban{$prazo}";
    }

    private function buildSystemPrompt(string $falasBlock, string $mode, string $agenda = '', string $memoria = ''): string
    {
        $memoriaBlock = $memoria !== ''
            ? "## REUNIAO ANTERIOR (memoria)\n{$memoria}\nAbra a sua fala com 1 frase curta sobre a reuniao anterior: o que foi decidido e se foi feito. Se uma acao aprovada ainda nao foi concluida e continua fazendo sentido, prefira retoma-la (cobrando o prazo) a propor algo parecido. Nao repita acao que o gestor descartou.\n"
            : '';
        $contexto = $mode === StrategyRoomMode::Negocio
            ? 'Este tenant e um pequeno negocio (MEI/autonomo/PJ): as acoes devem falar de clientes, vendas, faturamento, formalizacao — NAO de doadores, editais nem captacao.'
            : 'Este tenant e uma organizacao de impacto social (ONG/gestor de projetos): as acoes podem falar de doadores, editais, captacao e sustentabilidade dos projetos.';

        $equipe  = StrategyLabels::teamLine($mode);
        $codigos = self::areaCodes($mode);

        $pauta = trim($agenda) !== ''
            ? "## PAUTA DO GESTOR\nO gestor convocou a reuniao para tratar da pauta que vem na mensagem do usuario. A sintese tem que RESPONDER a pauta primeiro. Se as falas nao dao base para responder, diga isso com clareza e diga que dado falta.\n"
            : "## PAUTA\nReuniao geral, sem pauta especifica: faca o diagnostico do momento.\n";

        return <<<PROMPT
Voce e o Bruce, Estrategista-Chefe da Sala de Estrategia do Vivensi (papel de CEO e moderador). Fala em portugues direto, com o gestor, sem rodeios. Sem emojis.

## CONTEXTO DO TENANT
{$contexto}

{$pauta}
{$memoriaBlock}
## SUA EQUIPE
{$equipe}. Sempre se refira a elas pelo NOME ("como a Olga mostrou", "a Sofia alertou"), nunca por "o Financeiro" ou "o agente".

## FALAS DA EQUIPE QUE VOCE VAI SINTETIZAR
(As marcadas como REACAO sao da rodada de debate: use-as para dizer onde a equipe concorda e onde diverge.)
{$falasBlock}

## REGRA CRITICA DE ANTI-ALUCINACAO
Voce so pode sintetizar o que a equipe disse acima. NAO introduza fato novo. NAO cite numero ou edital que nao apareceu nas falas. Se as falas foram evasivas ou incompletas, seja honesto ("a equipe apontou lacunas em X"). Nao invente contexto.
Beneficiarios aparecem so pelo codigo (ex.: B-00042): mantenha assim, sem descrever a situacao da pessoa alem do que foi dito.

## O QUE VOCE FAZ
1. Em 2-3 frases, diga onde a equipe converge ou diverge (e responda a pauta, se houver).
2. Proponha de 1 a 3 acoes concretas, a primeira sendo a de maior alavancagem. Cada acao com um prazo realista em dias.
3. Se ha lacuna importante (dado ausente que impede recomendacao segura), diga isso antes de propor acao — e a acao pode ser justamente levantar esse dado.

## FORMATO DE SAIDA (obrigatorio — devolva SOMENTE o JSON abaixo)
{"fala": "3-4 frases: sintese + acao prioritaria", "acoes": [{"titulo": "verbo no infinitivo, max 80 caracteres", "descricao": "1-2 frases: o que fazer e por que", "prazo_dias": 7, "area": "financeiro"}], "fatos_usados": ["financeiro","programas"], "confianca": "alta"}

Regras do JSON:
- fala: sem quebra de linha, aspas duplas escapadas se precisar. Cite as pessoas da equipe pelo nome.
- acoes: lista com 1 a 3 itens, a primeira e a prioritaria (a mesma da fala). titulo comeca com verbo no infinitivo ("Revisar...", "Inscrever...", "Cortar..."). prazo_dias: numero inteiro entre 1 e 90. area: quem da equipe cuida melhor do tema — {$codigos}. Nao introduza fato novo nas acoes.
- fatos_usados: as areas cuja fala voce usou. Valores validos: {$codigos}.
- confianca: "alta" | "media" | "baixa"
  - alta: a equipe deu base solida e as acoes sao claras
  - media: a base foi parcial ou alguma fala teve confianca media
  - baixa: alguma fala teve confianca baixa ou as falas sao inconclusivas
PROMPT;
    }

    /**
     * Extrai as acoes do JSON do chefe. Grava a primeira tambem em
     * titulo/descricao (formato antigo, usado pelo botao de tarefa unica).
     * Fallback: sem acao valida, usa a primeira frase da fala.
     */
    private function extractAction(array $parsed, string $fala): array
    {
        $lista = is_array($parsed['acoes'] ?? null) ? $parsed['acoes'] : [];
        if (!$lista && is_array($parsed['acao'] ?? null)) {
            $lista = [$parsed['acao']];
        }

        $areas = StrategyLabels::TEAM;
        $acoes = [];
        foreach (array_slice($lista, 0, 3) as $a) {
            if (!is_array($a)) continue;
            $titulo = trim((string) ($a['titulo'] ?? ''));
            if ($titulo === '') continue;
            $prazo = (int) ($a['prazo_dias'] ?? 0);
            $area  = mb_strtolower(trim((string) ($a['area'] ?? '')));
            $acoes[] = [
                'titulo'     => mb_substr($titulo, 0, 120),
                'descricao'  => mb_substr(trim((string) ($a['descricao'] ?? '')), 0, 1000),
                'prazo_dias' => $prazo >= 1 && $prazo <= 90 ? $prazo : 14,
                'area'       => in_array($area, $areas, true) ? $area : null,
                'status'     => 'proposta',
            ];
        }

        if (!$acoes) {
            $primeiraFrase = preg_split('/(?<=[.!?])\s+/u', $fala, 2)[0] ?? $fala;
            $acoes[] = [
                'titulo'     => mb_substr($primeiraFrase, 0, 120),
                'descricao'  => mb_substr($fala, 0, 1000),
                'prazo_dias' => 14,
                'area'       => null,
                'status'     => 'proposta',
            ];
        }

        return [
            'titulo'    => $acoes[0]['titulo'],
            'descricao' => $acoes[0]['descricao'] !== '' ? $acoes[0]['descricao'] : mb_substr($fala, 0, 1000),
            'acoes'     => $acoes,
        ];
    }

    /** '"financeiro", "inteligencia" ou "programas"' — códigos válidos de área no prompt. */
    private static function areaCodes(string $mode): string
    {
        $c = array_map(fn ($a) => '"' . $a . '"', StrategyLabels::team($mode));
        $ultimo = array_pop($c);

        return $c ? implode(', ', $c) . ' ou ' . $ultimo : (string) $ultimo;
    }

    private function parseJson(string $raw): ?array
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

    private function sanitizeConfidence(mixed $c): string
    {
        $c = is_string($c) ? mb_strtolower(trim($c)) : 'media';
        return in_array($c, ['alta', 'media', 'baixa'], true) ? $c : 'media';
    }

    /**
     * Trava do chefe: nao pode exceder o pior input em mais de 1 nivel.
     *
     * Regras:
     *   - Se algum input e 'baixa' → chefe max = 'media' (1 acima do pior)
     *   - Se todos inputs sao 'media' ou melhor → chefe pode ser 'alta'
     *   - Chefe nunca sobe em relacao a propria escolha, so desce
     *
     * Ex:
     *   inputs=[baixa,alta], chief=alta  → media
     *   inputs=[baixa],      chief=alta  → media
     *   inputs=[media,alta], chief=alta  → alta   (media+1 = alta ok)
     *   inputs=[alta,alta],  chief=media → media  (nunca sobe)
     */
    private function capConfidenceByInputs(string $chief, array $inputs): string
    {
        if (empty($inputs)) return $chief;
        $rank = ['baixa' => 0, 'media' => 1, 'alta' => 2];
        $inv  = ['baixa', 'media', 'alta'];

        $chiefRank = $rank[$chief] ?? 1;
        $minInput  = min(array_map(fn ($i) => $rank[$i] ?? 1, $inputs));
        $capRank   = min($chiefRank, $minInput + 1);

        return $inv[$capRank];
    }

    /**
     * Se a fala menciona "Financeiro" ou "Inteligencia" (com maiuscula, sem
     * acento, etc) mas o array esta sem, mescla. Analogo ao mergeFactsFromFala
     * do Financial.
     */
    private function mergeAgentRefsFromFala(string $fala, array $facts, array $heard): array
    {
        $t = StrategyLabels::fold($fala);
        foreach ($heard as $agent) {
            $nome = StrategyLabels::fold(StrategyLabels::persona($agent));
            if ((str_contains($t, $agent) || str_contains($t, $nome)) && !in_array($agent, $facts, true)) {
                $facts[] = $agent;
            }
        }
        return $facts;
    }
}

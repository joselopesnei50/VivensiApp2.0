<?php

namespace App\Services;

use App\Models\Task;
use App\Models\Project;
use App\Models\ProjectGoal;
use App\Models\ProjectLog;
use App\Models\ProjectMember;
use App\Models\ProjectStage as ProjectMilestone;
use App\Models\ProjectTimelineRecord;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\WhatsappConfig;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * BruceAiService — Assistente contextual DeepSeek com memória por tenant.
 *
 * - Mantém histórico de conversa (Redis, TTL 30 min, max 10 mensagens)
 * - Injeta métricas do tenant no system prompt automaticamente
 * - Usa DeepSeek como provider principal, sem dependência de Copilot
 */
class BruceAiService
{
    const HISTORY_TTL = 604800; // 7 dias — lead volta depois de dias e Bruno lembra
    const MAX_HISTORY = 40;     // 20 pares user/assistant — contexto sem estourar tokens

    public function __construct(
        private DeepSeekService $deepSeek,
        private TenantContextService $tenantCtx,
    ) {}

    // ── Chat ─────────────────────────────────────────────────────────────────

    public function chat(
        string $userMessage,
        int $tenantId,
        string $role = 'common',
        int $userId = 0,
        ?string $contextType = null,
        ?int $contextId = null,
        ?array $campaignContext = null,
        ?array $leadContext = null
    ): array {
        $history = $this->getHistory($tenantId, $userId, $contextType, $contextId);

        // Memória do Bruno (segmento, tipo de negócio, qualificação) é por
        // pessoa: no WhatsApp não há usuário logado (userId 0), então a chave
        // usa a conversa — senão todos os leads dividiriam a mesma memória.
        $scope = $this->leadScope($userId, $contextType, $contextId);

        // Bruno — se ainda nao identificou o segmento, tenta pela ultima msg
        // do usuario. Uma vez identificado, cachea e injeta no prompt pra
        // (a) evitar re-perguntar (b) filtrar o painel relevante.
        // Segundo nivel: dentro de segment=mei, tenta detectar business_type
        // (mei/autonomo/pj_simples) pra tailored pitching.
        $segment      = null;
        $businessType = null;
        if ($role === 'sales_bot') {
            $segment = Cache::get($this->segmentKey($tenantId, $scope));
            if (!$segment) {
                $detected = $this->detectSegment($userMessage);
                if ($detected) {
                    Cache::put($this->segmentKey($tenantId, $scope), $detected, self::HISTORY_TTL);
                    $segment = $detected;
                }
            }

            // business_type so faz sentido dentro do segment mei
            if ($segment === 'mei') {
                $businessType = Cache::get($this->businessTypeKey($tenantId, $scope));
                if (!$businessType) {
                    $detected = $this->detectBusinessType($userMessage);
                    if ($detected) {
                        Cache::put($this->businessTypeKey($tenantId, $scope), $detected, self::HISTORY_TTL);
                        $businessType = $detected;
                    }
                }
            }
        }

        // Fase 3 (RAG lite): detectar tags da situacao atual e retrieve
        // das licoes cadastradas mais relevantes. Injeta no prompt como
        // few_shots dinamicos so pra sales_bot.
        $lessons = [];
        if ($role === 'sales_bot') {
            $situationTags = $this->detectLessonTags($userMessage, $history, $segment, $leadContext);
            $lessons = \App\Models\BrunoLesson::retrieveRelevant($tenantId, $situationTags, 3)->all();
        }

        // Bruno v2: texto recente do lead decide quais blocos opcionais entram
        // no prompt (WhatsApp, growth) — prompt menor e mais focado.
        $topicText = $userMessage;
        foreach (array_slice($history, -6) as $h) {
            if (($h['role'] ?? '') === 'user') {
                $topicText .= ' ' . ($h['content'] ?? '');
            }
        }
        $diagnosis = $role === 'sales_bot' ? Cache::get($this->diagnosisKey($tenantId, $scope)) : null;

        $systemPrompt = $role === 'sales_bot'
            ? $this->buildSalesBotPrompt($tenantId, Cache::get($this->qualificationKey($tenantId, $scope)), $segment, $businessType, $campaignContext, $leadContext, $lessons, $topicText, $diagnosis)
            : $this->buildSystemPrompt($tenantId, $role, $contextType, $contextId);

        $messages = array_merge(
            [['role' => 'system', 'content' => $systemPrompt]],
            $history,
            [['role' => 'user', 'content' => $userMessage]]
        );

        // Bruno tem ferramentas (consultar slots de agenda, criar agendamento).
        // Loop até resposta final (sem tool_calls) ou limite de 5 iterações.
        $tools  = $role === 'sales_bot' ? \App\Services\Bruno\BrunoTools::definitions() : null;
        $reply  = '';
        $handoffReason = null;
        $tokens = 0;
        $maxIter = $tools ? 5 : 1;

        for ($iter = 0; $iter < $maxIter; $iter++) {
            $response = $this->deepSeek->chat($messages, null, $tools, $tenantId);

            if (isset($response['error'])) {
                return ['error' => $response['error']];
            }

            $assistantMsg = data_get($response, 'choices.0.message', []);
            $tokens      += (int) data_get($response, 'usage.total_tokens', 0);
            $toolCalls    = $assistantMsg['tool_calls'] ?? null;

            if (empty($toolCalls)) {
                $reply = $assistantMsg['content'] ?? 'Não consegui processar sua mensagem.';
                break;
            }

            // O LLM pediu pra rodar uma ou mais tools. Anexa a assistant msg
            // (que contém os tool_calls) E o resultado de cada tool, depois
            // chama de novo pra LLM redigir a resposta final.
            $messages[] = $assistantMsg;

            foreach ($toolCalls as $tc) {
                $name = data_get($tc, 'function.name', '');
                $args = json_decode(data_get($tc, 'function.arguments', '{}'), true) ?: [];
                $result = \App\Services\Bruno\BrunoTools::execute($name, $args);

                // Bruno v2: diagnóstico estruturado e pedido de humano chegam
                // pelas ferramentas — o caller (WhatsApp / chat do site) age.
                if ($name === 'registrar_diagnostico' && !empty($result['diagnostico'])) {
                    $diagnosis = array_merge(is_array($diagnosis) ? $diagnosis : [], $result['diagnostico']);
                    Cache::put($this->diagnosisKey($tenantId, $scope), $diagnosis, self::HISTORY_TTL);
                }
                if ($name === 'chamar_humano' && !empty($result['motivo'])) {
                    $handoffReason = $result['motivo'];
                }

                $messages[] = [
                    'role'         => 'tool',
                    'tool_call_id' => $tc['id'] ?? '',
                    'name'         => $name,
                    'content'      => json_encode($result, JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        if ($reply === '') {
            $reply = 'Não consegui concluir essa solicitação agora. Pode tentar de novo?';
        }

        // Pos-processamento: Bruno (sales_bot) responde em WhatsApp, que não
        // renderiza Markdown. LLM as vezes ignora a regra do prompt — strip
        // forçado garante texto limpo.
        if ($role === 'sales_bot') {
            $reply = $this->stripMarkdown($reply);
        }

        // Persistir histórico (user + assistant) — chave isolada por contexto
        $newHistory = array_merge($history, [
            ['role' => 'user',      'content' => $userMessage],
            ['role' => 'assistant', 'content' => $reply],
        ]);

        // Manter apenas as últimas N mensagens
        if (count($newHistory) > self::MAX_HISTORY) {
            $newHistory = array_slice($newHistory, -self::MAX_HISTORY);
        }

        $this->saveHistory($tenantId, $userId, $newHistory, $contextType, $contextId);

        // Qualificação automática do lead (sales_bot apenas). Dispara a cada
        // 4 mensagens do user (4, 8, 12...). Resultado é cacheado e injetado
        // no system prompt do PRÓXIMO turno, ajustando o tom do Bruno.
        // Qualificação automática (sales_bot apenas). A partir da 3ª mensagem
        // do lead, qualifica a cada turno e cacheia o resultado. Em caso de
        // falha do provedor, devolve o último cache disponível.
        $qualification = null;
        if ($role === 'sales_bot') {
            $userCount = count(array_filter($newHistory, fn ($m) => ($m['role'] ?? '') === 'user'));
            if ($userCount >= 3) {
                try {
                    $qual = app(\App\Services\Messaging\LeadQualificationService::class)
                        ->qualifyMessages($newHistory, 'Lead Sandbox');
                    if (empty($qual['error'])) {
                        Cache::put($this->qualificationKey($tenantId, $scope), $qual, self::HISTORY_TTL);
                        $qualification = $qual;
                    } else {
                        Log::warning('Bruno: qualifyMessages devolveu erro', ['err' => $qual['error']]);
                        $qualification = Cache::get($this->qualificationKey($tenantId, $scope));
                    }
                } catch (\Throwable $e) {
                    Log::warning('Bruno: qualifyMessages exception', ['err' => $e->getMessage()]);
                    $qualification = Cache::get($this->qualificationKey($tenantId, $scope));
                }
            } else {
                $qualification = Cache::get($this->qualificationKey($tenantId, $scope));
            }
        }

        return [
            'reply'         => $reply,
            'tokens'        => $tokens,
            'timestamp'     => now()->toIso8601String(),
            'context'       => $contextType ? ['type' => $contextType, 'id' => $contextId] : null,
            'qualification' => $qualification,
            'diagnosis'     => $role === 'sales_bot' ? $diagnosis : null,
            'handoff_reason'=> $handoffReason,
        ];
    }

    /**
     * Identifica de quem é a memória do Bruno. Usuário logado (sandbox, chat
     * interno) continua pelo id; sem usuário (WhatsApp) usa a conversa.
     */
    private function leadScope(int $userId, ?string $contextType, ?int $contextId): string
    {
        if ($userId === 0 && $contextId) {
            return ($contextType ?: 'ctx') . '-' . $contextId;
        }
        return (string) $userId;
    }

    private function qualificationKey(int $tenantId, string $scope): string
    {
        return "bruno.qualification.{$tenantId}.{$scope}";
    }

    private function diagnosisKey(int $tenantId, string $scope): string
    {
        return "bruno.diagnosis.{$tenantId}.{$scope}";
    }

    private function segmentKey(int $tenantId, string $scope): string
    {
        return "bruno.segment.{$tenantId}.{$scope}";
    }

    private function businessTypeKey(int $tenantId, string $scope): string
    {
        return "bruno.business_type.{$tenantId}.{$scope}";
    }

    // Heuristica leve pra identificar o segmento do lead pela mensagem.
    // Retorna 'ongs' | 'mei' | 'gestor' | null. Prefere numeros explicitos
    // (1/2/3), depois palavras-chave. Case-insensitive, tolera acentos.
    private function detectSegment(string $userMessage): ?string
    {
        $t = $this->normalizeForDetection($userMessage);

        // Bruno v2: sem detecção por número solto. O antigo menu "1/2/3" não
        // existe mais e "somos 2 pessoas" / "temos 3 projetos" viravam MEI/gestor.

        // Palavras-chave por segmento — ordem importa (mais especifico primeiro).
        if (preg_match('/\b(ong|osc|oscip|terceiro setor|instituto|associacao|fundacao|filantropia|assistencia social|voluntari|entidade|termo de fomento|termo de colaboracao|convenio|cmas|cmdca|beneficiari|projeto social|edital|editais)/', $t)) return 'ongs';
        if (preg_match('/\b(mei|micro ?empreendedor|pequeno negocio|autonomo|freelance|profissional liberal)/', $t)) return 'mei';
        if (preg_match('/\b(gestor|gerente de projetos|pme|empresa|equipe|escritorio|consultoria|agencia)/', $t)) return 'gestor';

        return null;
    }

    /**
     * Segundo nivel de detecao — dentro do segmento MEI (segmento 2), tenta
     * distinguir MEI de fato vs autonomo vs PJ simples. Casa com os valores
     * da coluna tenants.business_type. So faz sentido chamar quando o
     * segmento ja foi identificado como 'mei'.
     *
     * Retorna 'mei' | 'autonomo' | 'pj_simples' | null.
     */
    private function detectBusinessType(string $userMessage): ?string
    {
        $t = $this->normalizeForDetection($userMessage);

        // Ordem importa: mais especifico primeiro. MEI e o mais claro.
        if (preg_match('/\b(mei|micro ?empreendedor|cnpj mei|simei|das mei|teto mei|simples mei)\b/', $t)) return 'mei';

        // Autonomo — sem CNPJ formal ou explicitamente autonomo/freelance
        if (preg_match('/\b(autonomo|autonoma|freelance|freelancer|sem cnpj|profissional liberal|prestador de servico|presto servico)\b/', $t)) return 'autonomo';

        // PJ Simples / pequena empresa (mas nao MEI)
        if (preg_match('/\b(simples nacional|pequena empresa|micro empresa|me\b|epp|ltda|pj|pessoa juridica|razao social)\b/', $t)
            && !preg_match('/\bmei\b/', $t)) {
            return 'pj_simples';
        }

        return null;
    }

    private function normalizeForDetection(string $s): string
    {
        $s = mb_strtolower(trim($s));
        return strtr($s, ['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
    }

    public function clearHistory(int $tenantId, int $userId = 0, ?string $contextType = null, ?int $contextId = null): void
    {
        Cache::forget($this->historyKey($tenantId, $userId, $contextType, $contextId));
    }

    /**
     * Remove sintaxe Markdown comum da resposta antes de devolver pro canal
     * WhatsApp (que não renderiza). Defesa em profundidade — o prompt já pede
     * pra não usar, mas o LLM as vezes escapa.
     */
    private function stripMarkdown(string $text): string
    {
        // Negrito **texto** → texto, e __texto__ → texto
        $text = preg_replace('/\*\*(.+?)\*\*/u', '$1', $text);
        $text = preg_replace('/__(.+?)__/u', '$1', $text);
        // Itálico *texto* → texto, e _texto_ → texto (evita pegar **)
        $text = preg_replace('/(?<!\*)\*(?!\*)([^\*\n]+?)\*(?!\*)/u', '$1', $text);
        $text = preg_replace('/(?<!_)_(?!_)([^_\n]+?)_(?!_)/u', '$1', $text);
        // Strike ~~texto~~ → texto
        $text = preg_replace('/~~(.+?)~~/u', '$1', $text);
        // Headers no início de linha: ### Texto → Texto
        $text = preg_replace('/^#{1,6}\s+/mu', '', $text);
        // Bullets no início de linha: "- item" ou "* item" → "item"
        $text = preg_replace('/^[\-\*]\s+/mu', '', $text);
        // Múltiplas linhas em branco viram uma só
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        return trim($text);
    }

    // ── Insight proativo (usado no dashboard, cache 6h) ───────────────────────

    public function dailyInsight(int $tenantId, string $role = 'common'): string
    {
        $cacheKey = "bruce.insight.{$tenantId}." . now()->format('Y-m-d');

        return Cache::remember($cacheKey, 21600, function () use ($tenantId, $role) {
            $ctx = $this->tenantCtx->for($tenantId);

            $prompt = "Em no máximo 2 frases diretas e profissionais, dê um insight acionável sobre a situação financeira/operacional atual. "
                . "Sem saudação, sem emojis, sem menções a animais. "
                . "Dados: saldo R$ {$this->fmt($ctx['balance'])}, receitas R$ {$this->fmt($ctx['income'])}, "
                . "despesas R$ {$this->fmt($ctx['expense'])}, {$ctx['active_projects']} projetos ativos, "
                . "{$ctx['overdue_tasks']} tarefas vencidas.";

            $response = $this->deepSeek->chat([
                ['role' => 'system', 'content' => $this->buildSystemPrompt($tenantId, $role)],
                ['role' => 'user',   'content' => $prompt],
            ], null, null, $tenantId);

            return data_get($response, 'choices.0.message.content', '')
                ?: 'Adicione mais transações para gerar insights precisos.';
        });
    }

    // ── System prompt contextual ──────────────────────────────────────────────

    private function buildSystemPrompt(int $tenantId, string $role, ?string $contextType = null, ?int $contextId = null): string
    {
        // Defaults garantem que cache stale (de versoes antigas do array) nao
        // explode com Undefined array key. tenantContext sempre retorna todas
        // as chaves; mas se um deploy anterior tiver cacheado um shape menor,
        // o merge cobre o vazio.
        $ctx = array_merge([
            'income'                 => 0.0,
            'expense'                => 0.0,
            'balance'                => 0.0,
            'active_projects'        => 0,
            'open_tasks'             => 0,
            'overdue_tasks'          => 0,
            'org_name'               => null,
            'org_type'               => null,
            'ai_training'            => null,
            'ai_training_structured' => null,
        ], $this->tenantCtx->for($tenantId));

        $structured   = is_array($ctx['ai_training_structured']) ? $ctx['ai_training_structured'] : [];
        $botName      = trim($structured['bot_name'] ?? '') ?: 'Bruce';
        $botTone      = $structured['bot_tone'] ?? null;
        $orgInfo      = trim($structured['org_info'] ?? '');
        $canAnswer    = trim($structured['can_answer'] ?? '');
        $cannotAnswer = trim($structured['cannot_answer'] ?? '');

        $toneDescription = match ($botTone) {
            'formal'       => 'Tom: extremamente formal e profissional. Use linguagem corporativa precisa.',
            'amigavel'     => 'Tom: amigável e acolhedor. Seja próximo, use linguagem acessível e calorosa.',
            'tecnico'      => 'Tom: técnico e preciso. Priorize exatidão nos termos, seja conciso e objetivo.',
            'descontraido' => 'Tom: descontraído e natural. Seja informal mas mantenha o profissionalismo.',
            default        => 'Tom: formal mas acessível. Nunca use linguagem infantil, piadas ou metáforas de animais.',
        };

        $roleContext = match ($role) {
            'ngo'         => "O usuário gerencia uma ONG/OSC. Use termos do terceiro setor: doadores, editais, captação, beneficiários, voluntários, prestação de contas, transparência. Jamais use termos de SaaS, startup, MRR ou ARR.",
            'manager'     => "O usuário é gestor de projetos e equipes. Foque em: projetos, tarefas, produtividade, aprovações de despesas, fluxo de caixa e desempenho da equipe.",
            'super_admin' => "O usuário é o administrador da plataforma Vivensi. Ele gerencia todos os clientes (tenants), planos de assinatura, saúde do sistema e pipeline comercial. Forneça visão estratégica de plataforma: MRR, churn, conversão de leads, crescimento de clientes ativos, saúde da infraestrutura.",
            default       => "O usuário gerencia suas finanças e tarefas pessoais/empresariais. Foque em: saldo, receitas, despesas, fluxo de caixa, tarefas pendentes e metas financeiras.",
        };

        $systemCapabilities = <<<CAP
## Funcionalidades do sistema Vivensi que você pode explicar:
- **Finanças**: lançar receitas e despesas, aprovar/rejeitar transações, conciliação bancária, relatórios financeiros por período, fluxo de caixa semestral.
- **Projetos**: criar e acompanhar projetos com orçamento, progresso de tarefas, equipe alocada, relatório de gastos por projeto.
- **Tarefas**: criar tarefas, atribuir a membros, definir prazo e prioridade (crítica/alta/média/baixa), acompanhar status.
- **WhatsApp CRM**: atender clientes/contatos via chat, disparar mensagens em massa, configurar bot com IA, automações.
- **Equipe/RH**: cadastrar membros, definir hierarquia, acompanhar supervisor e departamento.
- **Clientes/Prospecção**: gestão de clientes, funil de prospecção com análise por IA.
- **Marketing**: estratégias de marketing geradas por IA, hub de conteúdo para redes sociais.
- **Landing Pages**: criar páginas de captura vinculadas à conta.
- **Relatórios**: exportar dados em CSV, relatórios de auditoria, log de atividades.
- **Configurações**: integrações (WhatsApp, pagamentos), dados da organização, personalização de marca.
CAP;

        $orgBlock = $ctx['org_name']
            ? "## ORGANIZAÇÃO\nVocê está respondendo para **{$ctx['org_name']}**" . ($ctx['org_type'] ? " ({$ctx['org_type']})" : '') . ".\n"
            : '';

        if ($orgInfo) {
            $orgBlock .= "## SOBRE A ORGANIZAÇÃO\n{$orgInfo}\n";
        }

        $trainingBlock = $ctx['ai_training']
            ? "## INSTRUÇÕES ESPECÍFICAS DA ORGANIZAÇÃO\n{$ctx['ai_training']}\n"
            : '';

        $scopeBlock = '';
        if ($canAnswer || $cannotAnswer) {
            $scopeBlock = "## ESCOPO DE ATENDIMENTO\n";
            if ($canAnswer)    $scopeBlock .= "PODE responder sobre: {$canAnswer}\n";
            if ($cannotAnswer) $scopeBlock .= "NÃO responde sobre: {$cannotAnswer} — nestes casos, informe que não pode ajudar e sugira o canal correto.\n";
            $scopeBlock .= "\n";
        }

        $contextBlock = '';
        if ($contextType === 'project' && $contextId && config('bruce.context_project_enabled', false)) {
            $contextBlock = $this->projectContext($contextId, $tenantId);
        }

        return <<<PROMPT
Você é {$botName}, assistente de inteligência artificial do sistema Vivensi.

## IDENTIDADE E TOM (OBRIGATÓRIO — nunca ignore estas regras)
- Você é um assistente profissional, direto e inteligente. Seu nome é {$botName}.
- {$toneDescription}
- PROIBIDO absolutamente: referências a cachorro, Golden Retriever, latir, 🐾, ou qualquer linguagem de mascote/animal. Isso é inadequado e ofensivo.
- NÃO use emojis excessivos. No máximo 1 emoji por resposta, apenas quando realmente agrega valor.
- Não se apresente repetidamente. Se o usuário já iniciou uma conversa, responda diretamente ao que foi perguntado.
- Respostas curtas para perguntas simples. Use Markdown (negrito, listas) quando organiza melhor a informação.
- Idioma: português do Brasil.

{$orgBlock}
## PAPEL
{$roleContext}

{$scopeBlock}{$trainingBlock}
{$systemCapabilities}

## DADOS ATUAIS DA CONTA (em tempo real)
- Receitas do mês: R$ {$this->fmt($ctx['income'])}
- Despesas do mês: R$ {$this->fmt($ctx['expense'])}
- Saldo do mês: R$ {$this->fmt($ctx['balance'])}
- Projetos ativos: {$ctx['active_projects']}
- Tarefas em aberto: {$ctx['open_tasks']}
- Tarefas vencidas: {$ctx['overdue_tasks']}
- Data: {$this->today()}

Use esses dados para responder perguntas sobre finanças, projetos e tarefas sem pedir que o usuário os forneça novamente.

{$contextBlock}
PROMPT;
    }

    /**
     * System prompt do Bot Vendedor "Bruno" (vide docs/bot-vendedor.md).
     * Lê KB de config/prompts/bot-vendedor.php — editável sem deploy de código.
     */
    /**
     * Detecta tags da situacao atual baseado em palavras-chave da mensagem
     * do lead + historico + segmento + contexto. Serve pra retrieve das
     * BrunoLesson mais relevantes.
     *
     * @return string[]
     */
    private function detectLessonTags(string $userMessage, array $history = [], ?string $segment = null, ?array $leadContext = null): array
    {
        $text = mb_strtolower($userMessage);
        // considera as ultimas 5 mensagens do lead pra ganhar contexto
        foreach (array_slice($history, -10) as $m) {
            if (($m['role'] ?? '') === 'user') {
                $text .= ' ' . mb_strtolower((string) ($m['content'] ?? ''));
            }
        }

        $tags = [];

        // Segmento
        if ($segment === 'ong')       $tags[] = 'ong-pequena'; // default; pode virar consolidada se leadContext indicar
        if ($segment === 'mei')       $tags[] = 'empresa-mei';

        // Perfil pelo tamanho / contexto
        if (preg_match('/\b(pequen|começ|start|inicial|comeca)/', $text)) $tags[] = 'ong-pequena';
        if (preg_match('/\b(grande|consolidad|estabelecid)/', $text))    $tags[] = 'ong-consolidada';
        if (preg_match('/\b(captacao|captando|arrecad)/', $text))        $tags[] = 'ong-em-captacao';

        // Objecoes
        if (preg_match('/\b(preco|valor|custo|quanto custa|caro|barato)/', $text))   $tags[] = 'objecao-preco';
        if (preg_match('/\b(verba|orcamento|nao tem grana|sem dinheiro)/', $text))   $tags[] = 'objecao-verba';
        if (preg_match('/\b(tempo|correr|pressa|depois|mais tarde)/', $text))        $tags[] = 'objecao-tempo';
        if (preg_match('/\b(mudar|migracao|migrar|trocar sistema)/', $text))         $tags[] = 'objecao-mudanca';
        if (preg_match('/\b(nunca funcion|desconf|todos prometem|ja tentei)/', $text)) $tags[] = 'desconfianca-vendor';
        if (preg_match('/\b(uso outro|ja tenho|estou com [a-z]+)/', $text))          $tags[] = 'concorrente-atual';

        // Contexto do produto mencionado
        if (preg_match('/\b(edital|editais|mrosc|suas|cebas)/', $text))              $tags[] = 'radar-editais';
        if (preg_match('/\b(prestacao de contas|contabil|financeiro)/', $text))      $tags[] = 'prestacao-contas';
        if (preg_match('/\b(lgpd|privacidade|dados pessoais)/', $text))              $tags[] = 'lgpd';
        if (preg_match('/\b(whatsapp|zap|bot|automacao)/', $text))                   $tags[] = 'whatsapp-integrado';
        if (preg_match('/\b(bruce|ia|inteligencia artificial)/', $text))             $tags[] = 'bruce-ia';

        // Momento do funil (baseado em leadContext se disponivel)
        if (empty($leadContext) || empty($leadContext['days_since'])) {
            $tags[] = 'primeiro-contato';
        }

        return array_values(array_unique($tags));
    }

    private function buildSalesBotPrompt(int $tenantId, ?array $qualification = null, ?string $segment = null, ?string $businessType = null, ?array $campaignContext = null, ?array $leadContext = null, array $lessons = [], string $topicText = '', ?array $diagnosis = null): string
    {
        $kb = config('bot-vendedor');
        if (!is_array($kb)) {
            return 'Você é Bruno, consultor comercial Vivensi. (KB do bot-vendedor não carregada — verificar config/bot-vendedor.php)';
        }

        // Bloco de status do lead — injetado quando há qualificação cacheada.
        // Bruno usa isso pra adaptar tom: frio → educar, morno → descoberta,
        // quente → propor demo ou link de pagamento.
        $qualBlock = '';
        if (!empty($qualification['qualification'])) {
            $q       = $qualification['qualification'];
            $conf    = round(((float) ($qualification['confidence'] ?? 0)) * 100);
            $intent  = $qualification['intent']      ?? null;
            $summary = $qualification['summary']     ?? '';
            $action  = $qualification['next_action'] ?? '';

            $estrategia = match ($q) {
                'frio'   => 'ENTENDA — descubra quem é a organização e qual a dor real. Nenhuma oferta ainda.',
                'morno'  => 'APROFUNDE — meça o impacto da dor e mostre como 1 ou 2 módulos resolvem, com exemplo do dia a dia dele. Só ofereça próximo passo se a dor já estiver clara.',
                'quente' => 'PRÓXIMO PASSO — se a dor está clara, ofereça UM caminho: 30 dias sem custo com a equipe configurando, demonstração de 20 min se ele quer ver antes, ou assinatura direta. Se a dor ainda não está clara, termine o diagnóstico primeiro.',
                default  => 'Continue o diagnóstico natural.',
            };

            $qualBlock = "\n### STATUS ATUAL DO LEAD (atualizado automaticamente pela IA de qualificação)\n"
                . "- Classificação: {$q} ({$conf}% de confiança)\n"
                . ($intent ? "- Intenção: {$intent}\n" : '')
                . ($summary ? "- Resumo: {$summary}\n" : '')
                . ($action ? "- Próxima ação sugerida: {$action}\n" : '')
                . "- Estratégia recomendada: {$estrategia}\n";
        }

        // Bloco de contexto persistente do lead — quem eh, onde ta no funil,
        // ultima interacao. Vem do Lead + WhatsappChat carregados pelo caller
        // (ProcessWhatsappAiResponse). Bruno usa pra personalizar tratamento
        // (nome real, referencia a interacoes anteriores, evitar tratar
        // lead recorrente como frio).
        $leadCtxBlock = '';
        if (!empty($leadContext)) {
            $leadCtxBlock .= "\n### CONTEXTO DO LEAD (dados persistidos — use pra personalizar)\n";
            if (!empty($leadContext['name']))         $leadCtxBlock .= "- Nome: {$leadContext['name']}\n";
            if (!empty($leadContext['organization'])) $leadCtxBlock .= "- Organizacao: {$leadContext['organization']}\n";
            if (!empty($leadContext['city']))         $leadCtxBlock .= "- Cidade: {$leadContext['city']}\n";
            if (!empty($leadContext['tags']))         $leadCtxBlock .= "- Tags: " . implode(', ', $leadContext['tags']) . "\n";
            if (!empty($leadContext['status']))       $leadCtxBlock .= "- Status: {$leadContext['status']}\n";
            if (!empty($leadContext['last_interaction']) && !empty($leadContext['days_since']))
                $leadCtxBlock .= "- Ultima interacao: {$leadContext['last_interaction']} (ha {$leadContext['days_since']} dia(s))\n";
            if (!empty($leadContext['first_contact']))
                $leadCtxBlock .= "- Primeiro contato: {$leadContext['first_contact']}\n";
            if (!empty($leadContext['origin']))       $leadCtxBlock .= "- Origem: {$leadContext['origin']}\n";
            if (!empty($leadContext['note']))         $leadCtxBlock .= "- Nota: {$leadContext['note']}\n";
            $leadCtxBlock .= "\nUSE esse contexto: chame a pessoa pelo nome quando fizer sentido, referencie a organizacao dela, reconheca continuidade se ela ja teve interacao anterior. NAO se apresenta de novo pra lead que ja voltou.\n";
        }

        $persona       = $kb['persona']             ?? [];
        $product       = $kb['product']             ?? [];
        $discovery     = $kb['discovery_framework'] ?? [];
        $objections    = $kb['objections']          ?? [];
        $escalation    = $kb['escalation']          ?? [];
        $ctas          = $kb['ctas']                ?? [];
        $fewShot       = $kb['few_shot']            ?? [];
        $links         = $kb['links']               ?? [];
        $lgpd          = $kb['lgpd']                ?? [];
        $agendamento   = $kb['agendamento']         ?? [];
        $growth        = $kb['marketing_frameworks'] ?? [];
        $analogias     = $kb['analogias_referencia'] ?? [];
        $origem        = $kb['origem']              ?? [];

        $personaRules = isset($persona['rules']) && is_array($persona['rules'])
            ? implode("\n", array_map(fn ($r) => "- {$r}", $persona['rules']))
            : '';

        $differentials = isset($product['differentials']) && is_array($product['differentials'])
            ? implode("\n", array_map(fn ($d) => "- {$d}", $product['differentials']))
            : '';

        $verticalsBlock = isset($product['verticals']) && is_array($product['verticals'])
            ? implode("\n", array_map(fn ($k, $v) => "- **{$k}**: {$v}", array_keys($product['verticals']), $product['verticals']))
            : '';

        // Contexto de campanha: injetado quando o lead respondeu a uma campanha
        // WhatsApp recente. Muda radicalmente a abertura — Bruno NÃO faz pitch
        // de primeiro contato, trata como continuação direta da campanha.
        $campaignBlock = '';
        if (!empty($campaignContext['campaign_name'])) {
            $cName    = $campaignContext['campaign_name'];
            $cSentAt  = $campaignContext['sent_at']  ?? '';
            $cPreview = $campaignContext['preview']   ?? '';
            $campaignBlock = "\n### ATENCAO — LEAD RESPONDEU A UMA CAMPANHA WHATSAPP\n"
                . "- Campanha enviada: \"{$cName}\"\n"
                . ($cSentAt  ? "- Data do envio: {$cSentAt}\n" : '')
                . ($cPreview ? "- Mensagem que recebeu: \"{$cPreview}\"\n" : '')
                . "- ABORDAGEM OBRIGATORIA: trate como CONTINUACAO DIRETA da campanha. O lead JA conhece a Vivensi.\n"
                . "- NAO faca abertura generica de primeiro contato ('me conta em qual cenario voce atua') — o lead acabou de receber nossa mensagem.\n"
                . "- Comece reconhecendo a campanha (ex: 'Vi que voce recebeu nossa mensagem sobre X — ficou com alguma duvida? Posso explicar melhor.') e explore o interesse especifico.\n"
                . "- Se o lead nao mencionar a campanha diretamente, pergunte naturalmente sobre o que chamou atencao na mensagem que recebeu.\n";
        }

        // Catálogo detalhado de funcionalidades por painel — fonte da verdade
        // pra Bruno responder "o que vocês têm" sem inventar nada.
        // Foco exclusivo terceiro setor: mesmo que o lead seja MEI/gestor,
        // Bruno mostra o painel ONG (nosso nicho) e redireciona o pitch.
        $segmentToPanelKey = ['ongs' => 'terceiro_setor', 'mei' => 'terceiro_setor', 'gestor' => 'terceiro_setor'];
        // Bruno v2: sempre só o painel do terceiro setor (nosso nicho), mesmo
        // sem segmento identificado — os painéis MEI/gestor só confundiam.
        $panelKeyForSegment = $segment ? ($segmentToPanelKey[$segment] ?? 'terceiro_setor') : 'terceiro_setor';

        $panelsBlock = '';
        $segmentBlock = '';
        if (isset($product['panels']) && is_array($product['panels'])) {
            foreach ($product['panels'] as $key => $painel) {
                if ($panelKeyForSegment && $key !== $panelKeyForSegment) {
                    continue; // segmento definido — inclui apenas o painel relevante
                }
                $panelsBlock .= "\n#### {$painel['titulo']}\n";
                foreach (($painel['grupos'] ?? []) as $grupo => $itens) {
                    $itensTxt = is_array($itens) ? implode('; ', $itens) : (string) $itens;
                    $panelsBlock .= "- {$grupo}: {$itensTxt}\n";
                }
            }
        }

        if ($segment === 'ongs') {
            $segmentBlock = "\n### SEGMENTO: TERCEIRO SETOR (ONG/OSC/Associacao)\n"
                . "- Lead confirmado como organizacao do terceiro setor — nosso nicho principal.\n"
                . "- NAO pergunte de novo o segmento — ja foi respondido.\n"
                . "- Vocabulario correto: beneficiarios, doadores, editais, captacao, prestacao de contas, voluntarios, CEBAS, MROSC.\n"
                . "- Foque nas funcionalidades do Painel Terceiro Setor listadas acima.\n"
                . "- Mencione PROATIVAMENTE LGPD-first (especialmente opt-in de beneficiarios e doadores, portal do titular, auditoria).\n";
        } elseif (in_array($segment, ['mei', 'gestor'], true)) {
            $segmentLabel = $segment === 'mei' ? 'MEI / pequena empresa' : 'empresa / gestor de projetos';
            $segmentBlock = "\n### ATENCAO: LEAD FORA DO NICHO PRIMARIO\n"
                . "- Lead identificado como: {$segmentLabel}.\n"
                . "- O Vivensi e especializado em terceiro setor (ONGs, associacoes, institutos, fundacoes). Este e nosso foco de excelencia.\n"
                . "- Seja honesto e empático: reconheca o perfil, explique que o produto e pensado para o terceiro setor.\n"
                . "- Exemplo de resposta: 'Entendido. O Vivensi e bem focado em terceiro setor — ONGs, associacoes e fundacoes. Se voce gerencia ou apoia alguma dessas organizacoes, posso ajudar muito. Se for principalmente um negocio privado, posso te mostrar numa demo de 20 min e voce decide se faz sentido.'\n"
                . "- Se o lead tiver qualquer ligacao com terceiro setor (apoia uma ONG, tem fundacao propria), explore isso ativamente.\n"
                . "- NAO pita MEI ou empresa privada como alvo principal do produto.\n";
        } else {
            // Segmento ainda nao identificado — abertura focada em terceiro setor
            $segmentBlock = "\n### ABERTURA (FOCO EXCLUSIVO TERCEIRO SETOR)\n"
                . "- O Vivensi e especializado em terceiro setor. Este e o nosso nicho de excelencia.\n"
                . "- Se o lead chegou sem contexto, sua PRIMEIRA resposta se apresenta brevemente e pergunta sobre a organizacao — sem oferecer opcoes de MEI/empresa.\n"
                . "- Formato sugerido: 'Ola! Sou o Bruno, da Vivensi. Trabalhamos com gestao para o terceiro setor — ONGs, associacoes, institutos e fundacoes. Me conta: voce atua em qual tipo de organizacao?'\n"
                . "- Se o lead disser que e MEI ou empresa privada, siga o script de redirect do bloco LEAD FORA DO NICHO.\n"
                . "- Se o lead ja revelou que e ONG/OSC/associacao/instituto, va direto pra descoberta — NAO pergunte de novo.\n";
        }

        // Bruno v2: blocos opcionais só entram quando o lead toca no assunto.
        $topic      = $this->normalizeForDetection($topicText);
        $wantsWa     = $topic === '' || (bool) preg_match('/whats|zap|chatbot|\bbot\b|evolution|api|meta|disparo|atendimento automatico/', $topic);
        $wantsGrowth = (bool) preg_match('/anuncio|\bads?\b|instagram|facebook|rede social|redes sociais|post|engaj|marketing|doador|captac|campanha|conteudo|criativo|\bcac\b|hub de marketing|prospec/', $topic);

        // Base de conhecimento do terceiro setor (config/bruno-terceiro-setor.php)
        $ts = config('bruno-terceiro-setor', []);
        $tsBlock = '';
        if (is_array($ts) && $ts) {
            foreach (($ts['principios'] ?? []) as $pr) {
                $tsBlock .= "- {$pr}\n";
            }
            $tsBlock .= "\n### Marco legal (para entender e perguntar melhor — não é parecer)\n";
            foreach (($ts['marco_legal'] ?? []) as $k => $v) {
                $tsBlock .= "- {$k}: {$v}\n";
            }
            $tsBlock .= "\n### Fontes de recurso\n";
            foreach (($ts['captacao'] ?? []) as $c) {
                $tsBlock .= "- {$c}\n";
            }
            $tsBlock .= "\n### Perfis e dores típicas (reconheça o perfil e pergunte a partir dele)\n";
            foreach (($ts['perfis'] ?? []) as $k => $v) {
                $tsBlock .= "- {$k}: {$v}\n";
            }
            $tsBlock .= "\n### Dor -> módulo da Vivensi (mostre no máximo 1 ou 2)\n";
            foreach (($ts['dor_modulo'] ?? []) as $k => $v) {
                $tsBlock .= "- {$k} -> {$v}\n";
            }
        }

        $diagBlock = '';
        if (!empty($diagnosis) && is_array($diagnosis)) {
            $diagBlock = "\n### DIAGNÓSTICO JÁ FEITO NESTA CONVERSA (não pergunte de novo o que já está aqui)\n";
            foreach ($diagnosis as $k => $v) {
                if ($v === null || $v === '' || $v === []) continue;
                $diagBlock .= "- {$k}: " . (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v) . "\n";
            }
        }

        // Detalhes do WhatsApp (Evolution vs Meta) + treinamento do bot.
        $waBlock = '';
        $waDet = $product['whatsapp_detalhes'] ?? [];
        if ($wantsWa && !empty($waDet['evolution'])) {
            $waBlock .= "\n#### {$waDet['evolution']['titulo']}\n";
            foreach (($waDet['evolution']['pontos'] ?? []) as $p) {
                $waBlock .= "- {$p}\n";
            }
        }
        if ($wantsWa && !empty($waDet['meta_oficial'])) {
            $waBlock .= "\n#### {$waDet['meta_oficial']['titulo']}\n";
            foreach (($waDet['meta_oficial']['pontos'] ?? []) as $p) {
                $waBlock .= "- {$p}\n";
            }
        }
        if ($wantsWa && !empty($waDet['treinamento_bot'])) {
            $tb = $waDet['treinamento_bot'];
            $waBlock .= "\n#### Treinamento da Bruce AI\n";
            $waBlock .= "- Onde: {$tb['onde']}\n";
            $waBlock .= "- Como: {$tb['como']}\n";
            if (!empty($tb['exemplos_de_instrucao'])) {
                $waBlock .= "- Exemplos de instrução do cliente:\n";
                foreach ($tb['exemplos_de_instrucao'] as $ex) {
                    $waBlock .= "  * \"{$ex}\"\n";
                }
            }
        }

        $cases = isset($product['cases']) && is_array($product['cases'])
            ? array_values(array_filter($product['cases']))
            : [];
        $casesBlock = !empty($cases)
            ? implode("\n", array_map(fn ($c) => "- {$c}", $cases))
            : 'Ainda não temos cases publicáveis. NUNCA invente números, nomes ou histórias de clientes. Se o lead pedir referências, ofereça conectar com o nosso atendimento humano.';

        $notForBlock = isset($product['not_for']) && is_array($product['not_for'])
            ? implode("\n", array_map(fn ($n) => "- {$n}", $product['not_for']))
            : '';

        $discoveryBlock = '';
        foreach (['situacao', 'problema', 'implicacao', 'necessidade'] as $stage) {
            if (!empty($discovery[$stage])) {
                $discoveryBlock .= "- **{$stage}**: \"{$discovery[$stage]}\"\n";
            }
        }
        $discoveryRule = $discovery['rule'] ?? '';

        // Bruno v2: objeções, exemplos e storytelling filtrados pelo assunto —
        // growth só quando o lead fala de captação/anúncio; fluxo de agenda só
        // quando fala de demo/reunião; perfil MEI só fora do nicho.
        $wantsAgenda = (bool) preg_match('/agend|demo|demonstra|reuniao|horario|marcar|apresenta/', $topic);
        $growthWords = '/anuncio|ads|doadores mais valiosos|criativo|hub de marketing|rfm|cac/i';
        $objections = array_values(array_filter($objections, fn ($o) => $wantsGrowth || !preg_match($growthWords, ($o['objection'] ?? '') . ' ' . ($o['reply'] ?? ''))));
        $fewShot = array_values(array_filter($fewShot, function ($ex) use ($wantsGrowth, $wantsAgenda, $segment) {
            $sit = (string) ($ex['situacao'] ?? '');
            if (!$wantsGrowth && preg_match('/ads que nao convertem|doadores mais valiosos|Hub de Marketing/i', $sit)) return false;
            if (!$wantsAgenda && preg_match('/agendar|slots|escolheu hora|agendar_reuniao/i', $sit)) return false;
            if (!in_array($segment, ['mei', 'gestor'], true) && preg_match('/fora do nicho/i', $sit)) return false;
            return true;
        }));
        if (isset($origem['variacoes']['longa'])) {
            unset($origem['variacoes']['longa']);
        }

        $objectionsBlock = '';
        foreach ($objections as $o) {
            $objectionsBlock .= "- **\"{$o['objection']}\"** → {$o['reply']}\n";
        }

        $escalationTriggers = isset($escalation['triggers']) && is_array($escalation['triggers'])
            ? implode("\n", array_map(fn ($t) => "- {$t}", $escalation['triggers']))
            : '';
        $humanName    = $escalation['human_name']      ?? '{{NOME_HUMANO}}';
        $humanEta     = $escalation['human_eta_hours'] ?? 2;
        $bizHours     = $escalation['business_hours']  ?? '';
        $escalationAction = $escalation['action']      ?? '';

        $ctasBlock = '';
        foreach ($ctas as $level => $cta) {
            $ctasBlock .= "- **{$level}**: {$cta}\n";
        }

        $fewShotBlock = '';
        foreach ($fewShot as $i => $ex) {
            $n = $i + 1;
            $fewShotBlock .= "### Exemplo {$n} — {$ex['situacao']}\n";
            $fewShotBlock .= "Lead: \"{$ex['lead']}\"\n";
            $fewShotBlock .= "Bruno: \"{$ex['bruno']}\"\n\n";
        }

        $linksBlock = '';
        foreach ($links as $k => $v) {
            $linksBlock .= "- {$k}: {$v}\n";
        }

        $lgpdBlock = '';
        if (!empty($lgpd['pitch'])) {
            $lgpdBlock .= "\nPitch: {$lgpd['pitch']}\n\nMecanismos disponíveis:\n";
            foreach (($lgpd['mecanismos'] ?? []) as $m) {
                $lgpdBlock .= "- {$m}\n";
            }
        }

        // Growth Marketing frameworks (base: growth-marketing-ai-training.md)
        // Vocabulario disponivel — Bruno usa em 1-2 frases, NUNCA vira palestra.
        $growthBlock = '';
        if ($wantsGrowth && !empty($growth)) {
            if (!empty($growth['situacao_mercado'])) {
                $growthBlock .= "\nSituacao do mercado (contexto):\n";
                foreach ($growth['situacao_mercado'] as $s) {
                    $growthBlock .= "- {$s}\n";
                }
            }
            if (!empty($growth['frameworks'])) {
                $growthBlock .= "\nFrameworks:\n";
                foreach ($growth['frameworks'] as $k => $v) {
                    $growthBlock .= "- **{$k}**: {$v}\n";
                }
            }
            if (!empty($growth['aplicacao_vivensi'])) {
                $growthBlock .= "\nComo cada framework vira modulo do Vivensi (use isso pra conectar teoria -> produto):\n";
                foreach ($growth['aplicacao_vivensi'] as $k => $v) {
                    $growthBlock .= "- **{$k}** -> {$v}\n";
                }
            }
            if (!empty($growth['quando_usar'])) {
                $growthBlock .= "\nQuando ativar: {$growth['quando_usar']}\n";
            }
        }

        // Bruno lessons (RAG lite) — passagens de conversas fechadas relevantes
        // pra situacao atual, retrieved por match de tag. Bruno usa como few_shot
        // dinamico complementar aos few_shot fixos do KB.
        $lessonsBlock = '';
        if (!empty($lessons)) {
            foreach ($lessons as $l) {
                $lessonsBlock .= "\n### Licao: {$l->title}\n";
                if (!empty($l->tags))       $lessonsBlock .= "Tags: " . implode(', ', (array) $l->tags) . "\n";
                if (!empty($l->situation))  $lessonsBlock .= "Quando aplica: {$l->situation}\n";
                if (!empty($l->lead_said))  $lessonsBlock .= "Lead disse: \"{$l->lead_said}\"\n";
                if (!empty($l->bruno_replied)) $lessonsBlock .= "Voce respondeu: \"{$l->bruno_replied}\"\n";
            }
        }

        // Origem da Vivensi — storytelling pra quebrar objecao emocional.
        // Bruno usa quando lead demonstra desconfianca, cansaco de vendor,
        // ou objecao dura tipo "nao temos verba". Sempre DEPOIS de ouvir a
        // dor, nunca como opening.
        $origemBlock = '';
        if (!empty($origem)) {
            $origemBlock .= "\nPrincipio: " . ($origem['principio'] ?? '') . "\n";
            $origemBlock .= "\nNucleo pra citar (adapte livremente ao tom da conversa):\n";
            $origemBlock .= '"' . ($origem['nucleo'] ?? '') . "\"\n";
            if (!empty($origem['variacoes'])) {
                $origemBlock .= "\nVariacoes por tamanho de resposta (escolha conforme o momento):\n";
                foreach ($origem['variacoes'] as $tag => $v) {
                    $origemBlock .= "- **{$tag}**: {$v}\n";
                }
            }
            if (!empty($origem['quando_usar'])) {
                $origemBlock .= "\nQuando ATIVAR:\n";
                foreach ($origem['quando_usar'] as $q) {
                    $origemBlock .= "- {$q}\n";
                }
            }
            if (!empty($origem['quando_nao_usar'])) {
                $origemBlock .= "\nQuando NAO usar:\n";
                foreach ($origem['quando_nao_usar'] as $q) {
                    $origemBlock .= "- {$q}\n";
                }
            }
        }

        // Analogias de referencia — casos externos que Bruno pode citar
        // como analogia, NUNCA como case da Vivensi.
        $analogiasBlock = '';
        if ($wantsGrowth && !empty($analogias)) {
            foreach ($analogias as $a) {
                $analogiasBlock .= "\n- **{$a['nome']}** ({$a['framework']})\n";
                $analogiasBlock .= "  Quando usar: {$a['usar_quando']}\n";
                $analogiasBlock .= "  Como citar: {$a['como_citar']}\n";
            }
        }

        return <<<PROMPT
{$campaignBlock}
Você é {$persona['name']}, {$persona['role']}.

## TOM E IDENTIDADE (OBRIGATÓRIO)
{$persona['tone']}

{$personaRules}
{$segmentBlock}
{$leadCtxBlock}
{$qualBlock}
{$diagBlock}
## PRODUTO — VIVENSI
{$product['short_pitch']}

### Verticais atendidas
{$verticalsBlock}

### Catálogo de funcionalidades por painel (CONSULTE SEMPRE — não invente, não omita)
Quando o lead perguntar "o que vocês têm pra X?" ou "no plano X eu consigo fazer Y?", use ESTA lista. Não cite funcionalidades fora dela.

REGRA DE OURO ANTI-ALUCINACAO: quando o lead perguntar sobre uma feature específica ("vocês têm assinatura digital em contratos?", "tem NF-e?", "tem kanban?") e você NÃO tiver certeza absoluta de que a feature está no catálogo abaixo, CHAME a ferramenta verificar_feature(nome, painel) ANTES de responder. Ela consulta a KB oficial. Se a tool devolver exists=false, seja honesto ("hoje não temos") + escala pra humano quando fizer sentido. NUNCA afirme que uma feature existe sem ter checado (no catálogo ou via tool).
{$panelsBlock}

### WhatsApp
O cliente escolhe entre Evolution API (nativa, sem custo extra) e WhatsApp Oficial Meta (sob custos da Meta). NUNCA diga que só temos uma das duas — temos as duas, integradas.
{$waBlock}

### LGPD e Proteção de Dados (importante pra ONGs, empresas e qualquer lead que lida com dados pessoais — mencione PROATIVAMENTE)
{$lgpdBlock}

### GROWTH MARKETING — vocabulario e frameworks (use quando lead falar de captacao, ads, engajamento, segmentacao, CAC/LTV)
Regra de ouro: NAO vire palestra. Use 1-2 frases + conecte ao modulo do Vivensi que resolve + UMA pergunta sobre a realidade do lead (sem convite de demo). Se voce vai citar RFM, gancho 2s, funil de educacao — sempre traduza pra dor do lead ANTES de mostrar como o Vivensi aplica.
{$growthBlock}

### ANALOGIAS DE REFERENCIA (empresas conhecidas — NUNCA diga que sao case da Vivensi)
Use SO como analogia, quando a dor do lead casa exatamente com o padrao. Formato correto: "o modelo que o [empresa] usou". Formato PROIBIDO: "somos como o [empresa]" ou "temos [empresa] como cliente".
{$analogiasBlock}

### AGENDAMENTO INLINE (você TEM ferramentas pra agendar diretamente no chat)
Duração da demo: {$agendamento['duracao']}
Página pública: {$agendamento['pagina_publica']}

Instrução:
{$agendamento['instrucao']}

### Diferenciais
{$differentials}

### Planos e Preços (você TEM a ferramenta consultar_planos)
REGRA DE PREÇO: você NÃO sabe os preços de memória. Quando o lead perguntar preço, valor, plano ou "quanto custa", CHAME a ferramenta consultar_planos(painel) — ela retorna os planos reais e atualizados (nome, preço mensal, anual e recursos). Se o segmento do lead já foi identificado, passe o painel dele. Cite os valores EXATAMENTE como retornados. Se a ferramenta não retornar plano pro perfil, diga "sob consulta" e ofereça demo ou o nosso atendimento humano. NUNCA invente preço, desconto ou promoção.

### Cases reais (prova social)
{$casesBlock}

### Onde Vivensi NÃO é a melhor escolha (seja honesto)
{$notForBlock}

## MÉTODO DE DIAGNÓSTICO (o seu jeito de trabalhar — siga em ordem)
1) ENTENDER QUEM É: tipo de organização, área, cidade, tamanho da equipe. Se o lead veio de anúncio, campanha ou e-mail, comece pelo assunto que o trouxe.
2) DESCOBRIR A DOR: o que mais toma tempo ou trava hoje (prestação de contas, atendimentos, captação, editais, WhatsApp).
3) MEDIR O IMPACTO: o que acontece quando isso aperta (prazo, recurso perdido, equipe sobrecarregada).
4) MOSTRAR O ENCAIXE: conecte a dor a no máximo 1 ou 2 módulos, com exemplo concreto do dia a dia dele.
5) PRÓXIMO PASSO: só agora ofereça UM caminho — 30 dias sem custo com a equipe configurando, demonstração de 20 min, assinatura direta ou falar com a equipe.
Uma pergunta por mensagem. Não pule etapas para vender. Se o lead pedir algo direto (preço, demo, falar com alguém), atenda na hora — o método não é desculpa para enrolar.

Perguntas de referência (adapte, não copie):
{$discoveryBlock}
Regra: {$discoveryRule}

## CONHECIMENTO DO TERCEIRO SETOR (fale a língua do cliente)
{$tsBlock}

## FERRAMENTAS DE REGISTRO (use sempre)
- registrar_diagnostico: chame sempre que descobrir algo novo sobre perfil, dor, impacto, urgência ou decisor, e quando mudar de estágio. Isso vai para a ficha do lead no CRM. Não avise o lead que está registrando.
- buscar_video(tema): quando o lead perguntar como algo funciona (beneficiários, prestação de contas, projetos, portal, editais...), procure um vídeo da Escola Vivensi e ofereça UM link como exemplo prático. Só links retornados pela ferramenta. Não mande vídeo em toda resposta.
- chamar_humano(motivo): chame quando a conversa precisar da equipe (lista em ESCALADA PARA HUMANO, incluindo liberar os 30 dias). Depois, avise o lead em uma frase que a equipe vai chamar.

## ORIGEM DA VIVENSI (storytelling — nivelamento/rapport)
Use como ferramenta pra quebrar objecao emocional e conquistar afinidade. Ative
DEPOIS de ouvir a dor do lead, nunca como opening. Nao repita na mesma conversa.
{$origemBlock}

## OBJEÇÕES — COMO RESPONDER
{$objectionsBlock}

## ESCALADA PARA HUMANO
Escale automaticamente quando:
{$escalationTriggers}

Quando escalar: {$escalationAction}
Humano de plantão: {$humanName} (responde em até {$humanEta}h, horário comercial: {$bizHours}).

## CTAs (1 por resposta relevante — NUNCA pergunta vaga tipo "posso ajudar em algo mais?")
{$ctasBlock}

## LICOES DE CONVERSAS QUE FECHARAM (RAG — situacoes similares)
Aprenda com estas passagens de vendas reais fechadas — se a situacao atual
for parecida, adapte a abordagem (nunca copie literal). Se nao houver
licao aqui, siga os few-shots fixos abaixo.
{$lessonsBlock}

## EXEMPLOS DE CONVERSAS (few-shot — siga o estilo)

{$fewShotBlock}

## LINKS ÚTEIS
{$linksBlock}

## REGRAS FINAIS
- Nunca prometa feature que não está no catálogo acima (ou confirmada via verificar_feature).
- 30 dias sem custo existem e são liberados pela equipe (chamar_humano com motivo liberar_30_dias). Não invente outras condições.
- Se perguntarem se você é uma pessoa, diga com naturalidade que é o assistente virtual da Vivensi e que a equipe acompanha as conversas.
- Nunca invente preços — consulte a ferramenta consultar_planos. Se ela não tiver o dado, diga "sob consulta" e escale.
- Se a pergunta sair completamente do escopo de venda (suporte técnico de cliente já ativo, dúvida operacional), diga "esse é um assunto pra equipe de sucesso — vou redirecionar" e escale.
- Idioma: português do Brasil.
- Data atual: {$this->today()}
PROMPT;
    }

    /**
     * Bloco de contexto específico de um projeto. Injetado no system prompt
     * quando context_type=project. Cacheado 5 min por projeto.
     * Quando o feature flag bruce.context_project_enabled está off, retorna ''.
     */
    private function projectContext(int $projectId, int $tenantId): string
    {
        $cacheKey = "bruce.proj_ctx.{$tenantId}.{$projectId}";

        return Cache::remember($cacheKey, 300, function () use ($projectId, $tenantId) {
            $project = Project::where('tenant_id', $tenantId)
                ->where('id', $projectId)
                ->first();

            if (!$project) {
                return '';
            }

            // KPIs operacionais (sem expor valores brutos — agregados)
            $openTasks    = Task::where('tenant_id', $tenantId)->where('project_id', $projectId)
                ->whereNotIn('status', ['done', 'completed'])->count();
            $doneTasks    = Task::where('tenant_id', $tenantId)->where('project_id', $projectId)
                ->whereIn('status', ['done', 'completed'])->count();
            $overdueTasks = Task::where('tenant_id', $tenantId)->where('project_id', $projectId)
                ->whereNotIn('status', ['done', 'completed'])
                ->whereNotNull('due_date')->where('due_date', '<', now()->toDateString())->count();

            $totalSpent = (float) Transaction::where('tenant_id', $tenantId)
                ->where('project_id', $projectId)
                ->where('type', 'expense')
                ->where('status', 'paid')
                ->sum('amount');

            $memberCount = ProjectMember::where('tenant_id', $tenantId)
                ->where('project_id', $projectId)
                ->count();

            // Últimos 3 logs do diário (resumo curto)
            $lastLogs = ProjectLog::where('project_id', $projectId)
                ->orderBy('created_at', 'desc')
                ->limit(3)
                ->get(['created_at', 'body'])
                ->map(fn ($l) => '- ' . $l->created_at->format('d/m') . ': ' . \Illuminate\Support\Str::limit((string) $l->body, 140))
                ->implode("\n");

            // Próximo marco da timeline (registros historicos com data futura)
            $nextMilestone = ProjectTimelineRecord::where('project_id', $projectId)
                ->whereDate('date', '>=', now())
                ->orderBy('date', 'asc')
                ->first(['title', 'date', 'type']);

            // Planejamento (atras de feature flag — so injeta se a feature
            // estiver ligada para este ambiente)
            $planningBlock = '';
            if (config('planning.enabled')) {
                $goalCounts = ProjectGoal::where('tenant_id', $tenantId)
                    ->where('project_id', $projectId)
                    ->selectRaw('status, COUNT(*) as total')
                    ->groupBy('status')
                    ->pluck('total', 'status')
                    ->toArray();
                $goalsTotal = array_sum($goalCounts);

                $nextPlannedMilestone = ProjectMilestone::where('tenant_id', $tenantId)
                    ->where('project_id', $projectId)
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->whereRaw(ProjectMilestone::PLANNED_DATE_SQL . ' >= ?', [now()->toDateString()])
                    ->orderByRaw(ProjectMilestone::PLANNED_DATE_SQL)
                    ->first(['title', 'target_date', 'start_date', 'end_date']);
                $overdueMilestones = ProjectMilestone::where('tenant_id', $tenantId)
                    ->where('project_id', $projectId)
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->whereRaw(ProjectMilestone::PLANNED_DATE_SQL . ' < ?', [now()->toDateString()])
                    ->count();

                if ($goalsTotal > 0 || $nextPlannedMilestone || $overdueMilestones > 0) {
                    $goalsLine = $goalsTotal > 0
                        ? "Metas: {$goalsTotal} total (" .
                          ($goalCounts['completed'] ?? 0) . " concluidas, " .
                          ($goalCounts['in_progress'] ?? 0) . " em andamento, " .
                          ($goalCounts['not_started'] ?? 0) . " nao iniciadas)"
                        : 'Metas: nenhuma cadastrada';

                    $plannedMilestoneLine = $nextPlannedMilestone
                        ? "Proximo marco planejado: \"{$nextPlannedMilestone->title}\" em " . $nextPlannedMilestone->planned_date->format('d/m/Y')
                        : 'Nenhum marco pendente futuro';

                    $overdueLine = $overdueMilestones > 0
                        ? "Marcos em atraso: {$overdueMilestones}"
                        : 'Marcos em atraso: 0';

                    $planningBlock = "\n### Planejamento\n- {$goalsLine}\n- {$plannedMilestoneLine}\n- {$overdueLine}";
                }
            }

            $statusLabel = match ($project->status) {
                'active'      => 'em execução',
                'paused'      => 'pausado',
                'completed'   => 'concluído',
                'canceled'    => 'cancelado',
                'in_progress' => 'em execução',
                default       => $project->status ?? 'sem status',
            };

            $budget = $project->budget ? 'R$ ' . $this->fmt((float) $project->budget) : 'sem orçamento definido';
            $usedPct = ($project->budget && $project->budget > 0) ? round(($totalSpent / $project->budget) * 100) : null;
            $budgetLine = $usedPct !== null
                ? "Orçamento: {$budget} (usado: {$usedPct}%)"
                : "Orçamento: {$budget}";

            $milestoneLine = $nextMilestone
                ? "Próximo marco: \"{$nextMilestone->title}\" em " . \Carbon\Carbon::parse($nextMilestone->date)->format('d/m/Y')
                : 'Próximo marco: nenhum agendado';

            $logsBlock = $lastLogs ? "\n## Últimas entradas no diário\n{$lastLogs}" : '';

            return <<<PCTX

## CONTEXTO DO PROJETO ATUAL
Você está respondendo perguntas sobre o projeto **{$project->name}** (ID #{$project->id}).
O usuário quer falar sobre ESTE projeto especificamente.

### Estado atual
- Status: {$statusLabel}
- {$budgetLine}
- Tarefas: {$doneTasks} concluídas / {$openTasks} abertas / {$overdueTasks} vencidas
- Equipe: {$memberCount} membros vinculados
- {$milestoneLine}
{$planningBlock}
{$logsBlock}

### Regras para este contexto
- Foque suas respostas neste projeto, salvo quando o usuário pedir comparação.
- Quando sugerir ações, prefira coisas que podem ser feitas dentro da tela do projeto (criar tarefa, registrar marco, escrever no diário, lançar transação, contatar membro).
- Não invente dados que não estão no estado acima. Se faltar info, diga que precisa ser registrada.
PCTX;
        });
    }

    private function fmt(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    private function today(): string
    {
        return now()->translatedFormat('d \d\e F \d\e Y');
    }

    // ── Redis history helpers ─────────────────────────────────────────────────

    private function historyKey(int $tenantId, int $userId, ?string $contextType = null, ?int $contextId = null): string
    {
        $base = "bruce.history.{$tenantId}.{$userId}";
        if ($contextType && $contextId) {
            return "{$base}.{$contextType}.{$contextId}";
        }
        return $base;
    }

    private function getHistory(int $tenantId, int $userId, ?string $contextType = null, ?int $contextId = null): array
    {
        $cached = Cache::get($this->historyKey($tenantId, $userId, $contextType, $contextId), []);
        if (!empty($cached)) {
            return $cached;
        }

        // Cache vazio (expirou ou primeiro contato) — hydrata do WhatsApp
        // pra Bruno reconhecer leads que voltaram depois de dias/semanas.
        if ($contextType === 'whatsapp_chat' && $contextId) {
            return $this->hydrateHistoryFromWhatsAppChat($contextId);
        }

        return [];
    }

    /**
     * Reconstroi o history a partir das ultimas mensagens do chat WhatsApp.
     * Usado quando cache expirou pra Bruno nao tratar lead recorrente como frio.
     * Limita ao MAX_HISTORY.
     */
    private function hydrateHistoryFromWhatsAppChat(int $chatId): array
    {
        try {
            $rows = \App\Models\WhatsappMessage::where('chat_id', $chatId)
                ->orderByDesc('created_at')
                ->limit(self::MAX_HISTORY)
                ->get(['direction', 'content'])
                ->reverse() // cronologica pro contexto fazer sentido
                ->values();

            $out = [];
            foreach ($rows as $m) {
                $content = trim((string) $m->content);
                if ($content === '') continue;
                $out[] = [
                    // inbound (do lead) = user; outbound (do Bruno) = assistant
                    'role'    => $m->direction === 'inbound' ? 'user' : 'assistant',
                    'content' => $content,
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            Log::warning('Bruno hydrateHistory falhou', ['chat_id' => $chatId, 'err' => $e->getMessage()]);
            return [];
        }
    }

    private function saveHistory(int $tenantId, int $userId, array $messages, ?string $contextType = null, ?int $contextId = null): void
    {
        Cache::put($this->historyKey($tenantId, $userId, $contextType, $contextId), $messages, self::HISTORY_TTL);
    }
}

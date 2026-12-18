<?php

namespace App\Services\Bruno;

use App\Jobs\SendMeetingEmailsJob;
use App\Models\MeetingBooking;
use App\Models\Lesson;
use App\Models\SubscriptionPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Ferramentas que o Bot Vendedor "Bruno" pode executar via function calling
 * do DeepSeek. Por enquanto: consulta de slots e criação de agendamento.
 *
 * Convenção: cada tool retorna array com 'success' bool + payload OU 'error' string.
 * O LLM recebe esse payload serializado e formula a próxima resposta.
 */
class BrunoTools
{
    /**
     * Definições no formato OpenAI / DeepSeek tools — vão direto no payload.
     */
    public static function definitions(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'consultar_slots',
                    'description' => 'Consulta os horários livres na agenda do Vivensi para uma data específica. Use quando o lead mencionar uma data que quer marcar reunião. Retorna lista de horários no formato HH:MM. Se a lista vier vazia, sugira outra data.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => [
                                'type' => 'string',
                                'description' => 'Data no formato YYYY-MM-DD (exemplo: 2026-07-03 para 03 de julho de 2026). Não pode ser data passada. Se o lead disser "amanhã", "quinta", "semana que vem" — converta voce mesmo pra YYYY-MM-DD considerando a data de hoje informada no system prompt.',
                            ],
                        ],
                        'required' => ['data'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'verificar_feature',
                    'description' => 'Consulta o catálogo de features do Vivensi para saber se determinada funcionalidade existe (e em qual painel/grupo). Use SEMPRE antes de afirmar "temos X" ou "não temos Y" — evita alucinação. Não use pra features óbvias já cobertas no system prompt (ex: "WhatsApp", "Bruce AI"). Retorna se a feature existe, o painel onde está e sugestões similares se não encontrar.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'nome' => [
                                'type'        => 'string',
                                'description' => 'Nome ou descrição curta da feature perguntada pelo lead. Ex: "assinatura digital em contratos", "emissão de NF-e", "kanban", "prospecção IA".',
                            ],
                            'painel' => [
                                'type'        => 'string',
                                'enum'        => ['terceiro_setor', 'mei', 'gestor'],
                                'description' => 'Opcional. Filtra a busca a um painel específico. Se o segmento do lead já foi identificado, passe o painel dele pra resposta ser mais precisa. Se omitido, busca em todos os painéis.',
                            ],
                        ],
                        'required' => ['nome'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'consultar_planos',
                    'description' => 'Consulta os planos de assinatura REAIS do Vivensi (nome, preço mensal, preço anual e recursos), direto do cadastro oficial — sempre atualizados. Use SEMPRE que o lead perguntar preço, valor, plano ou "quanto custa", ANTES de responder. NUNCA cite preço de memória.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'painel' => [
                                'type'        => 'string',
                                'enum'        => ['terceiro_setor', 'mei', 'gestor'],
                                'description' => 'Opcional. Filtra os planos pro perfil do lead (terceiro_setor = ONG/OSC, mei = MEI/autônomo/pequena empresa, gestor = gestor de projetos/PME). Se o segmento do lead já foi identificado, passe-o. Se omitido, retorna todos os planos.',
                            ],
                        ],
                        'required' => [],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'agendar_reuniao',
                    'description' => 'Confirma o agendamento de uma reunião de 20 minutos. SÓ chame depois que: (1) o lead escolheu data e hora dentre os slots disponíveis retornados por consultar_slots, e (2) você coletou nome completo, e-mail e telefone/WhatsApp do lead. Retorna token de cancelamento e link.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'nome'        => ['type' => 'string', 'description' => 'Nome completo do lead'],
                            'email'       => ['type' => 'string', 'description' => 'E-mail válido do lead'],
                            'telefone'    => ['type' => 'string', 'description' => 'Telefone ou WhatsApp do lead (com DDD)'],
                            'data'        => ['type' => 'string', 'description' => 'Data no formato YYYY-MM-DD'],
                            'hora'        => ['type' => 'string', 'description' => 'Horário no formato HH:MM (24h, ex: 14:00)'],
                            'observacoes' => ['type' => 'string', 'description' => 'Opcional. Notas sobre o interesse do lead (vertical, dor, plano de interesse).'],
                        ],
                        'required' => ['nome', 'email', 'telefone', 'data', 'hora'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'buscar_video',
                    'description' => 'Busca vídeos da Escola Vivensi que mostram uma funcionalidade na prática (ex.: beneficiários, prestação de contas, projetos, portal da transparência, editais). Use quando o lead perguntar como algo funciona e um vídeo curto ajudar. Envie no máximo 1 link por vez, só um dos retornados — nunca invente link.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'tema' => ['type' => 'string', 'description' => 'Assunto em poucas palavras, ex.: "cadastro de beneficiários", "prestação de contas"'],
                        ],
                        'required' => ['tema'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'registrar_diagnostico',
                    'description' => 'Registra na ficha do lead o que você descobriu sobre a organização e a dor dele. Chame sempre que aprender algo novo ou mudar de estágio. Preencha só o que o lead disse — nunca invente. Não avise o lead.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'tipo_entidade' => ['type' => 'string', 'description' => 'associacao, instituto, fundacao, oscip, conselho, secretaria, outro'],
                            'area'          => ['type' => 'string', 'description' => 'Área de atuação (assistência social, criança e adolescente, cultura, patrimônio...)'],
                            'cidade'        => ['type' => 'string'],
                            'porte_equipe'  => ['type' => 'string', 'description' => 'Quantas pessoas tocam a gestão (texto curto)'],
                            'parcerias'     => ['type' => 'string', 'description' => 'Termo de fomento, convênio, edital, FIA, emenda... (o que o lead citou)'],
                            'dor_principal' => ['type' => 'string'],
                            'impacto'       => ['type' => 'string'],
                            'urgencia'      => ['type' => 'string', 'enum' => ['imediata', 'trimestre', 'sem_previsao']],
                            'decisor'       => ['type' => 'string', 'enum' => ['sim', 'nao', 'desconhecido']],
                            'estagio'       => ['type' => 'string', 'enum' => ['entendendo', 'dor_clara', 'encaixe_mostrado', 'proximo_passo']],
                            'resumo'        => ['type' => 'string', 'description' => 'Resumo em 1-2 frases para o vendedor humano'],
                        ],
                        'required' => ['estagio'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'chamar_humano',
                    'description' => 'Passa a conversa para a equipe humana. Use para: liberar os 30 dias sem custo, pedido de proposta/contrato/desconto, dúvida sobre edital ou termo específico, pedido LGPD, reclamação ou irritação, lead que pede uma pessoa, 3 trocas sem avanço. Depois de chamar, avise o lead em uma frase.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'motivo'  => ['type' => 'string', 'enum' => self::MOTIVOS_HUMANO],
                            'detalhe' => ['type' => 'string', 'description' => 'Contexto curto para a equipe (ex.: nome da organização, cidade, e-mail de quem vai usar)'],
                        ],
                        'required' => ['motivo'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Vídeos da Escola Vivensi (cursos ativos) com link do YouTube/Vimeo.
     * Busca por palavras do tema no título da aula, do módulo e do curso.
     */
    private static function buscarVideo(array $args): array
    {
        $tema = mb_strtolower(trim((string) ($args['tema'] ?? '')));
        $palavras = array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', $tema) ?: [],
            fn ($w) => mb_strlen($w) >= 4
        ));
        if ($palavras === []) {
            return ['error' => 'Informe o tema do vídeo em poucas palavras.'];
        }

        $aulas = Lesson::query()
            ->with('module.course')
            ->whereNotNull('video_url')
            ->whereHas('module.course', fn ($c) => $c->where('is_active', true))
            ->where(function ($q) use ($palavras) {
                foreach ($palavras as $w) {
                    $q->orWhere('title', 'like', "%{$w}%")
                      ->orWhereHas('module', fn ($m) => $m->where('title', 'like', "%{$w}%"))
                      ->orWhereHas('module.course', fn ($c) => $c->where('title', 'like', "%{$w}%"));
                }
            })
            ->limit(20)
            ->get()
            ->filter(fn ($a) => Lesson::toEmbedUrl($a->video_url) !== null) // só YouTube/Vimeo (link público)
            ->sortByDesc(function ($a) use ($palavras) {
                $txt = mb_strtolower($a->title . ' ' . ($a->module->title ?? '') . ' ' . ($a->module->course->title ?? ''));
                return collect($palavras)->filter(fn ($w) => str_contains($txt, $w))->count();
            })
            ->take(3)
            ->values();

        if ($aulas->isEmpty()) {
            return [
                'success' => true,
                'videos'  => [],
                'instrucao_llm' => 'Nenhum vídeo sobre esse tema. Não mencione vídeo nem invente link — explique em 1-2 frases.',
            ];
        }

        return [
            'success' => true,
            'videos'  => $aulas->map(fn ($a) => [
                'titulo'  => $a->title,
                'curso'   => $a->module->course->title ?? null,
                'minutos' => $a->duration_minutes,
                'link'    => trim($a->video_url),
            ])->all(),
            'instrucao_llm' => 'Ofereça no máximo 1 vídeo, o mais ligado à pergunta, com uma frase dizendo o que ele mostra e o link exatamente como veio. Depois siga o diagnóstico com uma pergunta.',
        ];
    }

    /** Motivos aceitos por chamar_humano. */
    public const MOTIVOS_HUMANO = [
        'liberar_30_dias', 'pedido_proposta', 'duvida_caso_especifico', 'lgpd',
        'reclamacao', 'pediu_pessoa', 'sem_avanco', 'outro',
    ];

    private const DIAGNOSTICO_CAMPOS = [
        'tipo_entidade', 'area', 'cidade', 'porte_equipe', 'parcerias', 'dor_principal',
        'impacto', 'urgencia', 'decisor', 'estagio', 'resumo',
    ];

    private static function registrarDiagnostico(array $args): array
    {
        $diag = [];
        foreach (self::DIAGNOSTICO_CAMPOS as $campo) {
            $v = $args[$campo] ?? null;
            if (is_string($v) && trim($v) !== '') {
                $diag[$campo] = mb_substr(trim($v), 0, 300);
            }
        }
        if (isset($diag['estagio']) && !in_array($diag['estagio'], ['entendendo', 'dor_clara', 'encaixe_mostrado', 'proximo_passo'], true)) {
            unset($diag['estagio']);
        }
        if ($diag === []) {
            return ['error' => 'Nada para registrar — preencha ao menos um campo com o que o lead disse.'];
        }

        return ['ok' => true, 'diagnostico' => $diag];
    }

    private static function chamarHumano(array $args): array
    {
        $motivo = (string) ($args['motivo'] ?? 'outro');
        if (!in_array($motivo, self::MOTIVOS_HUMANO, true)) {
            $motivo = 'outro';
        }
        $detalhe = trim((string) ($args['detalhe'] ?? ''));
        $texto   = $motivo . ($detalhe !== '' ? ': ' . mb_substr($detalhe, 0, 300) : '');

        return [
            'ok'        => true,
            'motivo'    => $texto,
            'instrucao' => 'A equipe foi avisada. Diga ao lead, em uma frase, que vamos acionar o nosso atendimento humano e que chamam em até 2h em horário comercial. Não prometa nada além disso.',
        ];
    }

    /**
     * Executa uma tool por nome com argumentos do LLM.
     */
    public static function execute(string $name, array $args): array
    {
        Log::info('BrunoTools: execute', ['name' => $name, 'args' => $args]);

        return match ($name) {
            'consultar_slots'   => self::consultarSlots($args),
            'agendar_reuniao'   => self::agendarReuniao($args),
            'verificar_feature' => self::verificarFeature($args),
            'consultar_planos'  => self::consultarPlanos($args),
            'buscar_video'      => self::buscarVideo($args),
            'registrar_diagnostico' => self::registrarDiagnostico($args),
            'chamar_humano'     => self::chamarHumano($args),
            default             => ['error' => "Ferramenta desconhecida: {$name}"],
        };
    }

    // Mapeia o painel usado na KB do Bruno pro target_audience do banco.
    private const PAINEL_TO_AUDIENCE = [
        'terceiro_setor' => 'ngo',
        'mei'            => 'common',
        'gestor'         => 'manager',
    ];

    /**
     * Consulta os planos de assinatura reais (subscription_plans) — fonte única
     * de verdade de preço. Elimina os placeholders {{R$ XXX}} que existiam no
     * config e o risco de Bruno alucinar valores.
     */
    private static function consultarPlanos(array $args): array
    {
        $painel = $args['painel'] ?? null;

        if ($painel !== null && !isset(self::PAINEL_TO_AUDIENCE[$painel])) {
            return ['error' => "Painel inválido: {$painel}. Use: terceiro_setor, mei ou gestor."];
        }

        // Planos ativos e pagos — inclusive os que não aparecem na home (o site
        // diz "planos por porte" e não mostra preço). Plano Cortesia (R$ 1,00,
        // uso interno) NUNCA pode chegar ao lead.
        $query = SubscriptionPlan::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('is_courtesy', false)->orWhereNull('is_courtesy'))
            ->where('price', '>', 1)
            ->orderBy('price');
        if ($painel) {
            $query->where('target_audience', self::PAINEL_TO_AUDIENCE[$painel]);
        }

        $plans = $query->get();

        if ($plans->isEmpty()) {
            return [
                'success' => true,
                'total'   => 0,
                'escopo'  => $painel ?? 'todos os perfis',
                'planos'  => [],
                'instrucao_llm' => 'Nenhum plano ativo cadastrado pra esse perfil. NAO invente preço — diga que a equipe confirma o valor e chame chamar_humano com motivo "pedido_proposta". Pode mencionar os 30 dias sem custo.',
            ];
        }

        $audienceToPainel = array_flip(self::PAINEL_TO_AUDIENCE);

        return [
            'success' => true,
            'total'   => $plans->count(),
            'escopo'  => $painel ?? 'todos os perfis',
            'planos'  => $plans->map(fn ($p) => [
                'nome'         => $p->name,
                'painel'       => $audienceToPainel[$p->target_audience] ?? $p->target_audience,
                'preco_mensal' => 'R$ ' . number_format((float) $p->price, 2, ',', '.'),
                'preco_anual'  => $p->price_yearly !== null
                    ? 'R$ ' . number_format((float) $p->price_yearly, 2, ',', '.')
                    : null,
                'recursos'     => is_array($p->features) ? $p->features : [],
            ])->all(),
            'instrucao_llm' => 'Cite APENAS os preços retornados aqui, exatamente como estão. Não arredonde, não estime, não invente desconto ou promoção. Se o lead estranhar um valor ou disser que viu outro preço, não insista: diga que a equipe confirma e chame chamar_humano. Se achar caro, faça a conta de ROI (horas economizadas por semana x valor da hora dele).',
        ];
    }

    /**
     * Consulta a KB (config/bot-vendedor.php product.panels) por uma feature.
     * Retorna:
     *   - success + exists=true + matches [{painel, grupo, item, confidence}] se encontrou
     *   - success + exists=false + sugestoes [...] se não encontrou (top 5 mais próximos)
     *
     * Estratégia de match:
     *   1) Substring — se o termo aparece no item (ou vice-versa) após normalização
     *   2) Similaridade — similar_text >= 60% pra sugestões
     */
    private static function verificarFeature(array $args): array
    {
        $nome   = trim((string) ($args['nome'] ?? ''));
        $painel = $args['painel'] ?? null;

        if ($nome === '') {
            return ['error' => 'Campo nome é obrigatório.'];
        }

        $panels = config('bot-vendedor.product.panels', []);
        if (empty($panels)) {
            return ['error' => 'KB não carregada — config/bot-vendedor.php product.panels vazio.'];
        }

        if ($painel && !isset($panels[$painel])) {
            return ['error' => "Painel inválido: {$painel}. Use: terceiro_setor, mei ou gestor."];
        }

        $target  = self::normalizeFeatureName($nome);
        if ($target === '') {
            return ['error' => 'Nome muito curto após normalização.'];
        }
        $matches = [];
        $ranked  = []; // [{sim, painel, grupo, item}] pra sugestões

        $scope = $painel ? [$painel => $panels[$painel]] : $panels;

        foreach ($scope as $panelKey => $panelData) {
            $titulo = $panelData['titulo'] ?? $panelKey;
            foreach (($panelData['grupos'] ?? []) as $grupo => $itens) {
                foreach ($itens as $item) {
                    $normItem = self::normalizeFeatureName($item);
                    if ($normItem === '') continue;

                    $score = self::matchScore($target, $normItem);
                    if ($score['confianca'] === 'alta') {
                        $matches[] = [
                            'painel'         => $panelKey,
                            'painel_titulo'  => $titulo,
                            'grupo'          => $grupo,
                            'item'           => $item,
                            'confianca'      => 'alta',
                        ];
                    } elseif ($score['confianca'] === 'sugestao') {
                        $ranked[] = [
                            'sim'    => $score['score'],
                            'painel' => $panelKey,
                            'grupo'  => $grupo,
                            'item'   => $item,
                        ];
                    }
                }
            }
        }

        if (!empty($matches)) {
            return [
                'success'  => true,
                'exists'   => true,
                'consulta' => $nome,
                'escopo'   => $painel ?? 'todos os painéis',
                'total'    => count($matches),
                'matches'  => $matches,
                'instrucao_llm' => 'Confirme ao lead que a feature existe. Cite o grupo/painel se ajudar. NAO invente detalhes técnicos além do nome retornado.',
            ];
        }

        // Sem match forte — ordena sugestões e devolve top 5.
        usort($ranked, fn ($a, $b) => $b['sim'] <=> $a['sim']);
        $sugestoes = array_slice(array_map(fn ($r) => [
            'painel' => $r['painel'],
            'grupo'  => $r['grupo'],
            'item'   => $r['item'],
        ], $ranked), 0, 5);

        return [
            'success'  => true,
            'exists'   => false,
            'consulta' => $nome,
            'escopo'   => $painel ?? 'todos os painéis',
            'sugestoes' => $sugestoes,
            'instrucao_llm' => empty($sugestoes)
                ? 'Feature nao existe no catalogo. Seja honesto com o lead ("hoje nao temos"), pergunte pra que ele precisaria e ofereca escalar pro nosso atendimento humano se for critico.'
                : 'Feature exata NAO existe. Ofereca as sugestoes se forem relacionadas ("Temos X e Y, resolveria seu caso?"). Se nada bater, seja honesto: nao temos + escale pra humano.',
        ];
    }

    /**
     * Normaliza pra comparação. Preserva hifens INTERNOS ("e-mail", "nf-e") — só remove
     * como separador quando cercado de espaços. Cuidado: strip agressivo de "-" corta
     * "e-mail" em "e" e gera falso positivo em qualquer coisa com a letra "e".
     */
    private static function normalizeFeatureName(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
        $s = preg_replace('/\s*\(.*?\)\s*/u', ' ', $s);           // "(...)"
        $s = preg_replace('/\s+[—–\-]\s+.*$/u', ' ', $s);         // sufixo " — ..." (dash cercado de espaço)
        $s = preg_replace('/\s*&\s*/u', ' e ', $s);
        $s = preg_replace('/[^a-z0-9\- ]/u', ' ', $s);            // preserva hifens internos
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    /**
     * Devolve ['confianca' => 'alta'|'sugestao'|null, 'score' => 0..100].
     * Regras:
     *   - Substring bidirecional só se ambos os lados têm >= 4 chars (evita falso positivo)
     *   - Word-match: quantas palavras >=3 chars do target aparecem no item
     *   - Fallback: similar_text
     */
    private static function matchScore(string $target, string $item): array
    {
        if (strlen($target) >= 4 && strlen($item) >= 4) {
            if (str_contains($item, $target) || str_contains($target, $item)) {
                return ['confianca' => 'alta', 'score' => 100];
            }
        }

        $targetWords = array_values(array_filter(
            explode(' ', $target),
            fn ($w) => strlen($w) >= 3 && !in_array($w, ['com', 'para', 'por', 'dos', 'das', 'que', 'uma', 'seu', 'sua'], true)
        ));
        if (empty($targetWords)) {
            similar_text($target, $item, $sim);
            return ['confianca' => $sim >= 70 ? 'sugestao' : null, 'score' => $sim];
        }

        $itemWords = explode(' ', $item);
        $hits = 0;
        foreach ($targetWords as $tw) {
            foreach ($itemWords as $iw) {
                if ($tw === $iw) { $hits++; break; }
                if (strlen($tw) >= 4 && strlen($iw) >= 4 && (str_contains($iw, $tw) || str_contains($tw, $iw))) {
                    $hits++; break;
                }
            }
        }
        $wordScore = ($hits / count($targetWords)) * 100;

        if ($wordScore >= 66) return ['confianca' => 'alta',     'score' => $wordScore];
        if ($wordScore >= 40) return ['confianca' => 'sugestao', 'score' => $wordScore];

        similar_text($target, $item, $sim);
        return ['confianca' => $sim >= 65 ? 'sugestao' : null, 'score' => $sim];
    }

    private static function consultarSlots(array $args): array
    {
        $data = $args['data'] ?? null;
        if (!$data) {
            return ['error' => 'Campo data é obrigatório (formato YYYY-MM-DD)'];
        }

        try {
            $dia = Carbon::parse($data);
        } catch (\Throwable $e) {
            return ['error' => 'Data inválida. Use formato YYYY-MM-DD.'];
        }

        if ($dia->isPast() && !$dia->isToday()) {
            return ['error' => 'Não é possível consultar data no passado. Escolha outra data.'];
        }

        $slots = MeetingBooking::availableSlotsFor($data);

        return [
            'success'        => true,
            'data'           => $data,
            'data_formatada' => $dia->locale('pt_BR')->isoFormat('dddd, D [de] MMMM [de] YYYY'),
            'slots'          => $slots,
            'total'          => count($slots),
        ];
    }

    private static function agendarReuniao(array $args): array
    {
        foreach (['nome', 'email', 'telefone', 'data', 'hora'] as $f) {
            if (empty($args[$f])) {
                return ['error' => "Campo obrigatório ausente: {$f}"];
            }
        }

        if (!filter_var($args['email'], FILTER_VALIDATE_EMAIL)) {
            return ['error' => 'E-mail inválido. Peça novamente ao lead.'];
        }

        $available = MeetingBooking::availableSlotsFor($args['data']);
        if (!in_array($args['hora'], $available, true)) {
            return [
                'error'    => 'Horário não está mais disponível',
                'available' => $available,
            ];
        }

        // Prefixa notes com marca de origem pra dashboard de metricas saber
        // distinguir agendamentos via Bruno dos via pagina publica /agendar.
        $obs = trim((string) ($args['observacoes'] ?? ''));
        $notes = '[via Bruno]' . ($obs !== '' ? ' ' . $obs : '');

        try {
            $booking = MeetingBooking::create([
                'name'         => $args['nome'],
                'email'        => $args['email'],
                'phone'        => $args['telefone'],
                'notes'        => $notes,
                'meeting_date' => $args['data'],
                'meeting_time' => $args['hora'],
                'status'       => 'confirmed',
            ]);
        } catch (\Throwable $e) {
            Log::error('BrunoTools: agendar_reuniao falhou', ['err' => $e->getMessage()]);
            return ['error' => 'Não foi possível salvar o agendamento. Tente novamente.'];
        }

        SendMeetingEmailsJob::dispatch($booking->id);
        MeetingBooking::notifyAdmins($booking, 'via Bruno');

        return [
            'success'        => true,
            'token'          => $booking->confirmation_token,
            'data_formatada' => Carbon::parse($booking->meeting_date)->locale('pt_BR')->isoFormat('dddd, D [de] MMMM [de] YYYY'),
            'hora'           => $args['hora'],
            'link_cancelar'  => url('/agendar/cancelar/' . $booking->confirmation_token),
        ];
    }
}

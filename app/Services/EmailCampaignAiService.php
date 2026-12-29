<?php

namespace App\Services;

use App\Models\EmailCampaign;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Bruce IA aplicada a campanhas de email.
 *
 * Dois metodos publicos:
 *  - analyzeBeforeSend(): guard-rail pre-envio (score + riscos + sugestoes)
 *  - analyzePerformance(): insight pos-envio (interpretacao + proxima acao)
 *
 * Ambos combinam heuristicas deterministicas (regex + regras) com chamada
 * DeepSeek pra contextualizar. Cache defensivo pra nao gerar toda vez.
 */
class EmailCampaignAiService
{
    /**
     * Palavras-gatilho de spam (comparadas sem acento e como palavra inteira:
     * "free" não pega "freelancer"). Valor = peso na penalidade.
     */
    private const SPAM_TRIGGERS = [
        'gratis' => 5, 'gratuito' => 5, 'gratuita' => 5, '100% gratis' => 5, 'free' => 5,
        'urgente' => 5, 'urgent' => 5, 'aja agora' => 5, 'act now' => 5, 'ultima chance' => 5,
        'garantido' => 4, '100% garantido' => 5, 'sem risco' => 4, 'risk free' => 5,
        'ganhe dinheiro' => 5, 'renda extra' => 5, 'faca dinheiro' => 5, 'lucro certo' => 5,
        'clique aqui' => 4, 'click here' => 4,
        'oferta imperdivel' => 5, 'imperdivel' => 4, 'oportunidade unica' => 5, 'so hoje' => 5,
        'compre agora' => 5, 'buy now' => 5, 'promocao' => 3, 'desconto exclusivo' => 4,
    ];

    /** Trocas sugeridas para os gatilhos mais comuns. */
    private const TRIGGER_SWAPS = [
        'gratis' => 'sem custo', 'gratuito' => 'sem custo', 'gratuita' => 'sem custo', 'free' => 'sem custo',
        'clique aqui' => 'um texto que diga o destino ("Agendar demonstração", "Ver o relatório")',
        'click here' => 'um texto que diga o destino',
        'urgente' => 'importante', 'ultima chance' => 'prazo até dd/mm', 'so hoje' => 'até hoje às 23h',
        'garantido' => 'comprovado', 'imperdivel' => 'especial', 'oferta imperdivel' => 'condição especial',
    ];

    /** Variáveis que o envio próprio (SES) substitui. */
    private const OWN_TAGS = ['nome', 'name', 'primeiro_nome', 'email', 'unsubscribe_url', 'codigo'];

    private const SHORTENERS = ['bit.ly', 'tinyurl.com', 'cutt.ly', 'is.gd', 't.co', 'encurtador.com.br', 'rebrand.ly', 'ow.ly', 'shorturl.at', 'abre.ai'];

    public function __construct(
        private DeepSeekService $deepSeek,
    ) {}

    // ── F1: Análise pré-envio ─────────────────────────────────────────────────

    /**
     * Analisa um rascunho de campanha e devolve score, riscos e sugestões.
     *
     * As regras dependem do motor de envio: no envio próprio (SES) valem
     * {nome}, {primeiro_nome}, {email}, {unsubscribe_url} e {codigo}, e o
     * rodapé de descadastro entra sozinho se faltar; na Brevo valem as tags
     * da Brevo ({{ unsubscribe }}, {{ contact.NOME }}).
     *
     * @param  array{subject:string, html_content:string, preheader?:string, delivery_driver?:string} $draft
     * @return array{score:int, level:string, risks:array, suggestions:array, ai_notes:?string}
     */
    public function analyzeBeforeSend(array $draft, int $tenantId): array
    {
        $subject = trim((string) ($draft['subject'] ?? ''));
        $html    = (string) ($draft['html_content'] ?? '');
        $driver  = ($draft['delivery_driver'] ?? null) ?: config('campaign_mail.default_driver', 'own');
        $own     = $driver !== 'brevo';

        $risks = [];
        $add = function (string $severity, string $msg, int $penalty, ?string $tip = null) use (&$risks) {
            $risks[] = ['severity' => $severity, 'msg' => $msg, 'penalty' => $penalty, 'tip' => $tip];
        };

        // ── 1. Assunto ───────────────────────────────────────────────────
        $subjLen = mb_strlen($subject);
        if ($subjLen === 0) {
            $add('high', 'Assunto vazio.', 40, 'Escreva um assunto curto que diga o benefício para quem lê.');
        } else {
            if ($subjLen > 60) {
                $add('medium', "Assunto longo ({$subjLen} caracteres): no celular aparecem uns 40 a 50.", 10, 'Deixe o assunto com até 50 caracteres.');
            }
            $letters = preg_replace('/[^\p{L}]/u', '', $subject);
            if (mb_strlen($letters) > 5 && mb_strtoupper($letters) === $letters) {
                $add('high', 'Assunto TODO EM MAIÚSCULAS: o Gmail costuma mandar para o spam.', 15, 'Escreva o assunto com letras normais (só a primeira maiúscula).');
            }
            if (preg_match('/[!?]{2,}/', $subject)) {
                $add('medium', 'Assunto com pontuação repetida ("!!", "??").', 6, 'Use no máximo um ponto de exclamação ou interrogação.');
            }
            $emojiCount = preg_match_all('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $subject);
            if ($emojiCount > 2) {
                $add('medium', "Assunto com {$emojiCount} emojis.", 8, 'Use no máximo 1 emoji no assunto.');
            }
        }

        // ── 2. Corpo ─────────────────────────────────────────────────────
        $visible = $html === '' ? '' : $this->visibleText($html);

        $found = $this->spamTriggers($subject . ' ' . $visible);
        if ($found) {
            $penalty = min(array_sum($found), 25);
            $swaps = collect(array_keys($found))->filter(fn ($t) => isset(self::TRIGGER_SWAPS[$t]))
                ->map(fn ($t) => '"' . $t . '" → ' . self::TRIGGER_SWAPS[$t])->take(3)->implode('; ');
            $add($penalty >= 10 ? 'high' : 'medium',
                'Palavras que filtros de spam vigiam: "' . implode('", "', array_slice(array_keys($found), 0, 5)) . '".',
                $penalty, $swaps ? "Troque: {$swaps}." : 'Troque essas palavras por termos neutros.');
        }

        if ($html === '') {
            $add('high', 'Conteúdo do e-mail vazio.', 50);
        } else {
            $this->checkUnsubscribe($html, $visible, $own, $add);
            $this->checkTags($html, $own, $add);
            $this->checkLinks($html, $add);

            // Imagens sem alt
            $totalImgs = preg_match_all('/<img\b[^>]*>/i', $html, $imgs);
            $semAlt = collect($imgs[0] ?? [])->reject(fn ($img) => preg_match('/\balt\s*=\s*["\'][^"\']+["\']/i', $img))->count();
            if ($semAlt > 0) {
                $add('low', "{$semAlt} imagem(ns) sem atributo alt: quem bloqueia imagens não vê nada e alguns filtros penalizam.", min($semAlt * 2, 8), 'Adicione alt="descrição" nas imagens.');
            }

            // Pouco texto, muita imagem
            $textLen = mb_strlen($visible);
            if ($textLen < 200 && $totalImgs > 3) {
                $add('medium', "Muita imagem ({$totalImgs}) e pouco texto ({$textLen} caracteres): padrão comum de spam.", 10, 'Equilibre: pelo menos 200 caracteres de texto para cada 2 ou 3 imagens.');
            } elseif ($textLen < 60 && $totalImgs > 0) {
                $add('medium', 'O e-mail é quase só imagem.', 8, 'Escreva a mensagem principal em texto, não dentro da imagem.');
            }

            // Gmail corta mensagens acima de ~102 KB
            $kb = (int) round(strlen($html) / 1024);
            if ($kb > 95) {
                $add('medium', "HTML grande ({$kb} KB): o Gmail corta a mensagem perto de 102 KB e esconde o descadastro.", 8, 'Reduza o HTML (estilos repetidos, imagens embutidas em base64).');
            }

            // Pré-visualização (texto que aparece depois do assunto na caixa de entrada)
            $hasPreheader = trim((string) ($draft['preheader'] ?? '')) !== ''
                || preg_match('~<(div|span|p)\b[^>]*display\s*:\s*none[^>]*>\s*[^<\s]~i', $html);
            if (!$hasPreheader) {
                $add('low', 'Sem texto de pré-visualização: a caixa de entrada mostra o começo do e-mail (às vezes "Ver no navegador" ou o nome da imagem).', 0,
                    'Coloque logo depois de <body> um texto oculto de até 90 caracteres que complete o assunto.');
            }
        }

        // ── Score ────────────────────────────────────────────────────────
        $penaltySum = array_sum(array_column($risks, 'penalty'));
        $score = max(0, 100 - $penaltySum);
        $level = match (true) {
            $score >= 85 => 'excelente',
            $score >= 70 => 'bom',
            $score >= 50 => 'atencao',
            default      => 'ruim',
        };

        $suggestions = array_values(array_unique(array_filter(array_column($risks, 'tip'))));

        // IA só quando há risco relevante (economiza cota)
        $aiNotes = null;
        if ($penaltySum >= 10) {
            $aiResult = $this->askAiForImprovements($subject, $visible, $risks, $own, $tenantId, $html);
            if (!isset($aiResult['error'])) {
                $aiNotes = $aiResult['notes'] ?: null;
                $suggestions = array_values(array_unique(array_slice(array_merge($suggestions, $aiResult['suggestions']), 0, 6)));
            }
        }

        usort($risks, fn ($a, $b) => ['high' => 0, 'medium' => 1, 'low' => 2][$a['severity']] <=> ['high' => 0, 'medium' => 1, 'low' => 2][$b['severity']]);

        return [
            'score'       => $score,
            'level'       => $level,
            'risks'       => array_map(fn ($r) => ['severity' => $r['severity'], 'msg' => $r['msg']], $risks),
            'suggestions' => $suggestions,
            'ai_notes'    => $aiNotes,
        ];
    }

    /** Botões e links do e-mail ("texto → endereço"), para a IA saber qual é a chamada para ação. */
    public static function buttonsList(string $html): string
    {
        if (!preg_match_all('~<a\b[^>]*href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>~is', $html, $m, PREG_SET_ORDER)) {
            return '';
        }
        $out = [];
        foreach ($m as $a) {
            $txt = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($a[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $url = trim($a[2]);
            if ($txt === '' || str_starts_with($url, 'mailto:') || str_contains($url, 'unsubscribe')) {
                continue;
            }
            $out[] = '"' . mb_substr($txt, 0, 80) . '" → ' . mb_substr($url, 0, 120);
            if (count($out) >= 8) {
                break;
            }
        }

        return implode('; ', array_unique($out));
    }

    /** Texto que o leitor vê (sem <head>, estilos, scripts nem pré-cabeçalho oculto). */
    private function visibleText(string $html): string
    {
        $t = preg_replace('~<(head|style|script|title)\b[^>]*>.*?</\1>~is', ' ', $html);
        $t = preg_replace('~<(div|span|p)\b[^>]*display\s*:\s*none[^>]*>.*?</\1>~is', ' ', $t);
        $t = html_entity_decode(strip_tags(preg_replace('~<(br|/p|/div|/td|/tr|/h\d|/li)\b[^>]*>~i', "$0 ", $t)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $t));
    }

    /** @return array<string,int> gatilho => peso */
    private function spamTriggers(string $text): array
    {
        $norm = mb_strtolower(\Illuminate\Support\Str::ascii($text));
        $found = [];
        foreach (self::SPAM_TRIGGERS as $trigger => $weight) {
            if (preg_match('/(?<![a-z0-9])' . preg_quote($trigger, '/') . '(?![a-z0-9])/', $norm)) {
                $found[$trigger] = $weight;
            }
        }
        // "100% gratis" já conta "gratis"; "oferta imperdivel" já conta "imperdivel"
        if (isset($found['100% gratis'])) unset($found['gratis']);
        if (isset($found['100% garantido'])) unset($found['garantido']);
        if (isset($found['oferta imperdivel'])) unset($found['imperdivel']);
        return $found;
    }

    private function checkUnsubscribe(string $html, string $visible, bool $own, callable $add): void
    {
        $hasOwnTag   = str_contains($html, '{unsubscribe_url}');
        $hasBrevoTag = (bool) preg_match('/\{\{\s*unsubscribe\s*\}\}/i', $html);
        $hasWord     = (bool) preg_match('/descadastr|cancelar (a )?inscri|n[aã]o quero mais receber|unsubscribe/iu', $visible);

        if ($own) {
            if ($hasBrevoTag) {
                $add('high', '{{unsubscribe}} é a tag da Brevo: no envio próprio ela aparece escrita assim para o leitor.', 15,
                    'Troque {{unsubscribe}} por {unsubscribe_url} (ex.: <a href="{unsubscribe_url}">descadastre-se</a>).');
            } elseif (!$hasOwnTag && $hasWord) {
                $add('medium', 'Tem um texto de descadastro, mas o link não usa {unsubscribe_url}: ele não funciona e o sistema ainda vai acrescentar um rodapé próprio (fica duplicado).', 6,
                    'No link de descadastro, use href="{unsubscribe_url}".');
            } elseif (!$hasOwnTag) {
                $add('low', 'Sem link de descadastro no texto: o envio próprio acrescenta um rodapé "Não quero mais receber" automaticamente.', 0,
                    'Se quiser o descadastro no seu layout, use <a href="{unsubscribe_url}">descadastre-se</a>.');
            }
            return;
        }

        // Brevo
        if ($hasOwnTag) {
            $add('high', '{unsubscribe_url} só funciona no envio próprio (SES). Na Brevo o link fica quebrado.', 15, 'Na Brevo, use {{ unsubscribe }} no link de descadastro.');
        } elseif (!$hasBrevoTag) {
            $add('high', 'Sem link de descadastro com a tag da Brevo.', 15, 'Inclua <a href="{{ unsubscribe }}">descadastre-se</a> no rodapé.');
        }
    }

    private function checkTags(string $html, bool $own, callable $add): void
    {
        $body = preg_replace('~<(style|script)\b[^>]*>.*?</\1>~is', ' ', $html);

        if ($own) {
            preg_match_all('/\{\{\s*([^}]*?)\s*\}\}/', $body, $dbl);
            $dbl = array_values(array_unique(array_filter($dbl[1], fn ($t) => !preg_match('/^unsubscribe$/i', $t))));
            if ($dbl) {
                $add('medium', 'Tags de outro sistema que o envio próprio não troca: {{' . implode('}}, {{', array_slice($dbl, 0, 3)) . '}}.', 8,
                    'No envio próprio use {nome}, {primeiro_nome}, {email}, {unsubscribe_url} ou {codigo}.');
            }
            preg_match_all('/(?<!\{)\{([a-z_]+)(?:\|[^{}]*)?\}(?!\})/i', $body, $single);
            $unknown = array_values(array_unique(array_filter($single[1], fn ($t) => !in_array(strtolower($t), self::OWN_TAGS, true))));
            if ($unknown) {
                $add('medium', 'Variáveis desconhecidas, que vão aparecer escritas assim: {' . implode('}, {', array_slice($unknown, 0, 3)) . '}.', 6,
                    'Variáveis aceitas: {nome}, {primeiro_nome}, {email}, {unsubscribe_url}, {codigo}.');
            }
            return;
        }

        preg_match_all('/(?<!\{)\{(nome|name|primeiro_nome|email|codigo)(?:\|[^{}]*)?\}(?!\})/i', $body, $single);
        if ($single[1]) {
            $add('medium', 'Variáveis do envio próprio não funcionam na Brevo: {' . implode('}, {', array_unique($single[1])) . '}.', 6,
                'Na Brevo, use as tags da Brevo (ex.: {{ contact.NOME }}) ou troque o motor para Envio próprio.');
        }
    }

    private function checkLinks(string $html, callable $add): void
    {
        preg_match_all('~<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1~is', $html, $m);
        $urls = array_map(fn ($u) => html_entity_decode($u, ENT_QUOTES | ENT_HTML5), $m[2]);

        $short = collect($urls)->filter(function ($u) {
            $host = strtolower(preg_replace('/^www\./', '', (string) parse_url($u, PHP_URL_HOST)));
            return $host !== '' && in_array($host, self::SHORTENERS, true);
        });
        if ($short->isNotEmpty()) {
            $add('medium', 'Link encurtado (' . parse_url($short->first(), PHP_URL_HOST) . '): encurtadores são muito usados em spam.', 10, 'Use o endereço completo do seu site no lugar do encurtador.');
        }

        $http = collect($urls)->filter(fn ($u) => preg_match('~^http://~i', $u));
        if ($http->isNotEmpty()) {
            $add('low', 'Link sem https (' . $http->count() . ').', 3, 'Use https:// em todos os links.');
        }

        $web = collect($urls)->filter(fn ($u) => preg_match('~^https?://~i', $u))->count();
        if ($web > 15) {
            $add('low', "Muitos links ({$web}).", 4, 'Mantenha poucos links e um botão principal.');
        } elseif ($web === 0 && !preg_match('/\{unsubscribe_url\}|\{\{\s*unsubscribe/i', $html)) {
            // sem nenhum link: não é risco de spam, mas o e-mail não leva a lugar nenhum
            $add('low', 'Nenhum link no e-mail: o leitor não tem um próximo passo.', 0, 'Inclua um botão claro (ex.: "Agendar demonstração").');
        }
    }

    /**
     * Chama a IA para dar sugestões contextualizadas ao rascunho.
     * Retorna ['notes' => string, 'suggestions' => string[]] ou ['error' => ...].
     */
    /** Até quantos caracteres do texto do e-mail o Bruce lê (antes eram 900: ele não via o botão nem o fim). */
    public const AI_TEXT_LIMIT = 6000;

    private function askAiForImprovements(string $subject, string $visibleText, array $risks, bool $own, int $tenantId, string $html = ''): array
    {
        $textPreview = mb_substr($visibleText, 0, self::AI_TEXT_LIMIT);
        $cortado = mb_strlen($visibleText) > self::AI_TEXT_LIMIT
            ? "\n(O texto acima foi cortado por ser longo: não comente que o e-mail termina no meio, nem que falta chamada para ação por causa disso.)"
            : '';
        $botoes = self::buttonsList($html);
        $risksStr    = collect($risks)->where('penalty', '>', 0)->pluck('msg')->implode('; ');
        $motor = $own
            ? 'O envio é feito pelo sistema próprio (Amazon SES). Variáveis aceitas: {nome}, {primeiro_nome}, {email}, {unsubscribe_url} (link de descadastro), {codigo}. Se faltar descadastro, o sistema acrescenta um rodapé sozinho. Não mencione Brevo nem {{unsubscribe}}.'
            : 'O envio é feito pela Brevo. O descadastro usa {{ unsubscribe }}.';

        $prompt = "Você é consultor de e-mail marketing para organizações do terceiro setor no Brasil. Analise este rascunho e devolva JSON com 'notes' (2 frases interpretando os riscos) e 'suggestions' (2 ou 3 sugestões práticas, cada uma uma frase curta em português).\n"
                . "{$motor}\n"
                . "Não repita as sugestões que já resolvem os riscos listados; traga ideias concretas para este texto (assunto, chamada para ação, clareza).\n\n"
                . "Assunto: {$subject}\n\n"
                . "Texto do e-mail (completo): {$textPreview}{$cortado}\n\n"
                . "Botões e links do e-mail: " . ($botoes ?: 'nenhum') . "\n\n"
                . "Riscos já detectados: {$risksStr}\n\n"
                . "Responda APENAS JSON válido: {\"notes\": \"...\", \"suggestions\": [\"...\", \"...\"]}";

        $response = $this->deepSeek->chat(
            [['role' => 'user', 'content' => $prompt]],
            null,
            null,
            $tenantId
        );

        if (isset($response['error'])) {
            return ['error' => $response['error']];
        }

        $content = trim((string) data_get($response, 'choices.0.message.content', ''));
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $content);

        $parsed = json_decode($content, true);
        if (!is_array($parsed)) {
            Log::warning('EmailCampaignAiService: DeepSeek JSON invalido', [
                'raw' => mb_substr($content, 0, 300),
            ]);
            return ['error' => 'JSON invalido'];
        }

        return [
            'notes'       => (string) ($parsed['notes'] ?? ''),
            'suggestions' => array_values(array_filter(array_map('strval', (array) ($parsed['suggestions'] ?? [])))),
        ];
    }

    // ── F2: Análise pós-envio ─────────────────────────────────────────────────

    /**
     * Insight sobre uma campanha ja disparada — interpretacao das metricas +
     * proxima acao recomendada. Cache 1h por campanha pra nao gerar toda vez.
     *
     * @return array{insight:string, next_action:string, benchmark:array}
     */
    public function analyzePerformance(EmailCampaign $campaign): array
    {
        $cacheKey = "bruce.email_insight.{$campaign->id}";
        $cached   = Cache::get($cacheKey);
        if ($cached && is_array($cached)) {
            return $cached;
        }

        // Metricas da campanha
        $sent      = max(1, (int) ($campaign->recipient_count ?? 0));
        $delivered = (int) ($campaign->stat_delivered ?? 0);
        $opens     = (int) ($campaign->stat_opens ?? 0);
        $clicks    = (int) ($campaign->stat_clicks ?? 0);
        $bounces   = (int) ($campaign->stat_bounces ?? 0);

        $openRate   = $delivered > 0 ? round(($opens   / $delivered) * 100, 1) : 0.0;
        $clickRate  = $delivered > 0 ? round(($clicks  / $delivered) * 100, 1) : 0.0;
        $bounceRate = $sent      > 0 ? round(($bounces / $sent)      * 100, 1) : 0.0;

        // Benchmark historico do tenant (media das ultimas 5 campanhas fora essa)
        $historico = EmailCampaign::where('tenant_id', $campaign->tenant_id)
            ->where('id', '!=', $campaign->id)
            ->where('status', 'sent')
            ->whereNotNull('stat_opens')
            ->orderByDesc('sent_at')
            ->limit(5)
            ->get(['stat_delivered', 'stat_opens', 'stat_clicks', 'stat_bounces', 'recipient_count']);

        $avgOpen = 0.0; $avgClick = 0.0; $avgBounce = 0.0;
        if ($historico->isNotEmpty()) {
            $sums = ['open' => 0, 'click' => 0, 'bounce' => 0, 'n' => 0];
            foreach ($historico as $c) {
                $del = max(1, (int) $c->stat_delivered);
                $snt = max(1, (int) ($c->recipient_count ?? $del));
                $sums['open']   += ($c->stat_opens   / $del) * 100;
                $sums['click']  += ($c->stat_clicks  / $del) * 100;
                $sums['bounce'] += ($c->stat_bounces / $snt) * 100;
                $sums['n']++;
            }
            $avgOpen   = round($sums['open']   / $sums['n'], 1);
            $avgClick  = round($sums['click']  / $sums['n'], 1);
            $avgBounce = round($sums['bounce'] / $sums['n'], 1);
        }

        $benchmark = [
            'this_campaign' => compact('openRate', 'clickRate', 'bounceRate'),
            'tenant_avg'    => ['open' => $avgOpen, 'click' => $avgClick, 'bounce' => $avgBounce],
            'sample_size'   => $historico->count(),
        ];

        // Insight via IA
        $result = $this->askAiForInsight($campaign, $benchmark);

        if (isset($result['error'])) {
            return [
                'insight'     => 'Não foi possível gerar interpretação agora. Métricas: ' . "abertura {$openRate}%, clique {$clickRate}%, bounce {$bounceRate}%.",
                'next_action' => $bounceRate > 5
                    ? 'Bounce alto (>5%) — limpe a lista removendo os emails que rejeitaram antes da proxima campanha.'
                    : 'Repita o padrao do que funcionou aqui na proxima campanha.',
                'benchmark'   => $benchmark,
            ];
        }

        $out = [
            'insight'     => $result['insight']     ?? '',
            'next_action' => $result['next_action'] ?? '',
            'benchmark'   => $benchmark,
        ];

        Cache::put($cacheKey, $out, 3600); // 1h
        return $out;
    }

    private function askAiForInsight(EmailCampaign $c, array $benchmark): array
    {
        $me = $benchmark['this_campaign'];
        $avg = $benchmark['tenant_avg'];
        $sample = $benchmark['sample_size'];

        $ctx = "Campanha atual: assunto '{$c->subject}', {$c->recipient_count} enviados.\n"
             . "Taxas ATUAL: abertura {$me['openRate']}%, clique {$me['clickRate']}%, bounce {$me['bounceRate']}%.\n"
             . ($sample > 0
                ? "Media das ultimas {$sample} campanhas do mesmo tenant: abertura {$avg['open']}%, clique {$avg['click']}%, bounce {$avg['bounce']}%.\n"
                : "Sem historico anterior desse tenant pra comparar.\n");

        $prompt = "Você é um consultor de email marketing. Interprete as metricas dessa campanha e devolva JSON com 'insight' (2-3 frases interpretando resultado, comparando com historico) e 'next_action' (1-2 frases com recomendacao pratica pra proxima campanha).\n\n"
                . $ctx
                . "\nBenchmarks de mercado: email marketing brasileiro tipicamente tem abertura 20-25%, clique 2-4%, bounce <3%.\n\n"
                . "Responda APENAS JSON valido: {\"insight\": \"...\", \"next_action\": \"...\"}";

        $response = $this->deepSeek->chat(
            [['role' => 'user', 'content' => $prompt]],
            null,
            null,
            $c->tenant_id
        );

        if (isset($response['error'])) {
            return ['error' => $response['error']];
        }

        $content = trim(data_get($response, 'choices.0.message.content', ''));
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $content);
        $parsed  = json_decode($content, true);

        if (!is_array($parsed)) {
            Log::warning('EmailCampaignAiService: insight JSON invalido', ['raw' => mb_substr($content, 0, 300)]);
            return ['error' => 'JSON invalido'];
        }

        return $parsed;
    }
}

<?php

namespace App\Services\Blog;

use App\Services\DeepSeekService;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Gera posts do blog institucional em três etapas, com o modelo "pro":
 *   1. roteiro (JSON): público, promessa, seções, perguntas, dados da capa e de SEO;
 *   2. texto (HTML) a partir do roteiro;
 *   3. revisão de editor: corta vícios, confere regras e lista o que um humano deve checar.
 * O resultado é sempre rascunho: quem publica é o super admin, depois de revisar.
 */
class BlogPostGeneratorService
{
    public const MODEL = 'deepseek-v4-pro';
    private const TIMEOUT = 240;

    public const CURATED_THEMES = [
        'lgpd-terceiro-setor'        => 'LGPD no Terceiro Setor: cuidados com dados de beneficiários',
        'cebas-passo-a-passo'        => 'CEBAS: como obter e manter a certificação da sua ONG',
        'mrosc-parcerias'            => 'MROSC: como preparar sua ONG para parcerias públicas',
        'editais-captacao'           => 'Como captar recursos via editais públicos',
        'prestacao-de-contas'        => 'Prestação de contas transparente para ONGs',
        'voluntariado-gestao'        => 'Gestão de voluntários: engajamento e retenção',
        'impacto-social-mensuracao'  => 'Como medir o impacto social do seu projeto',
        'suas-conselhos'             => 'SUAS e conselhos: navegando a rede socioassistencial',
        'compliance-ong'             => 'Compliance no Terceiro Setor: fugindo dos riscos jurídicos',
        'planejamento-estrategico'   => 'Planejamento estratégico para ONGs pequenas',
        'comunicacao-doadores'       => 'Comunicação com doadores via WhatsApp: boas práticas',
        'lista-presenca-projetos'    => 'Como controlar frequência em projetos socioassistenciais',
        'financiamento-recorrente'   => 'Doação recorrente: construindo previsibilidade de caixa',
        'transparencia-portal'       => 'Portal da transparência: o que ONG obrigatoriamente publica',
        'radar-editais-tecnologia'   => 'Como a tecnologia acelera a busca por editais',
        'formalizar-associacao'      => 'Como formalizar um projeto social como associação',
        'cmdca-cmas-registro'        => 'Registro no conselho da criança e inscrição no conselho da assistência social',
        'emendas-parlamentares'      => 'Emendas parlamentares para OSCs: como funcionam',
    ];

    private const VIVENSI_CONTEXT = <<<TXT
Sobre a Vivensi (plataforma de gestão para organizações da sociedade civil), para citar no fechamento, se fizer sentido:
- projetos com metas e etapas, beneficiários e lista de presença por turma;
- doações, recibos, financeiro e prestação de contas com relatórios em PDF;
- portal da transparência da organização;
- WhatsApp oficial para falar com doadores e beneficiários;
- radar de editais e assistente de IA para o dia a dia.
Site: https://vivensi.app.br
TXT;

    private const STYLE = <<<TXT
Você escreve para o blog da Vivensi. O leitor é dirigente, coordenador ou voluntário de uma organização da sociedade civil pequena ou média, sem formação jurídica, que lê no celular entre uma tarefa e outra.

Como escrever:
- Português do Brasil, frases curtas (até 25 palavras), voz ativa, falando com o leitor ("você", "sua organização").
- Parágrafos de no máximo 3 frases. Use listas quando houver passos, documentos ou itens.
- Seja concreto: diga o que fazer, quem faz, com que documento e em que ordem.
- Use o vocabulário do setor (OSC, associação, termo de fomento, termo de colaboração, prestação de contas, plano de trabalho) e explique cada termo técnico na primeira vez.
- Alterne "organização", "OSC" e "associação"; não repita "ONG" a cada frase.

Nunca:
- Frases feitas: "no mundo atual", "nos dias de hoje", "cada vez mais", "em suma", "em conclusão", "neste artigo", "vamos explorar", "é importante ressaltar", "vale destacar", "desvendando", "jornada", "crucial", "não é apenas X, é Y".
- Perguntas retóricas em sequência, emojis, pontos de exclamação, texto em caixa alta.
- Inventar números, percentuais, pesquisas, valores, prazos, nomes de editais, de órgãos ou de pessoas. Sem um dado confiável, fale de forma geral.
- Citar artigo de lei sem ter certeza. Na dúvida, cite só a lei (por exemplo, Lei 13.019/2014, o Marco Regulatório das OSCs). Quando a regra depender do município ou do estado, diga isso.
- Incluir links para outros sites. Os únicos links permitidos são https://vivensi.app.br e os artigos do próprio blog (https://vivensi.app.br/blog/...) que vierem na lista do pedido.
- Prometer teste grátis, desconto ou resultado garantido.
TXT;

    public function __construct(private DeepSeekService $deepSeek) {}

    public static function themeChoices(): array
    {
        return self::CURATED_THEMES;
    }

    public static function themeLabel(string $theme): string
    {
        return self::CURATED_THEMES[$theme] ?? $theme;
    }

    /**
     * @return array{title:string, excerpt:string, content:string, meta_description:string, tags:string,
     *               cover:array{category:string,title:string,subtitle:string,illustration:string}, notes:array<int,string>}
     */
    public function generateDraft(string $theme): array
    {
        $theme = trim($theme);
        if ($theme === '') {
            throw new RuntimeException('Tema obrigatório.');
        }
        return $this->generateFromBrief(['title' => self::themeLabel($theme)]);
    }

    /**
     * Gera o post a partir de uma pauta: assunto, palavra-chave, ângulo,
     * perguntas do leitor e artigos do blog que podem receber link.
     *
     * @param array{title:string, keyword?:string, angle?:string, questions?:array, links?:array} $brief
     */
    public function generateFromBrief(array $brief): array
    {
        $label = trim((string) ($brief['title'] ?? ''));
        if ($label === '') {
            throw new RuntimeException('Tema obrigatório.');
        }

        $plan  = $this->plan($label, $brief);
        $draft = $this->write($label, $plan, $brief);
        [$final, $notes] = $this->review($draft, $brief);

        // Se o revisor devolver algo muito menor, fica o texto da etapa 2
        if (mb_strlen(strip_tags($final)) < 0.7 * mb_strlen(strip_tags($draft))) {
            Log::warning('BlogPostGenerator: revisão encurtou demais; mantido o texto original', ['tema' => $label]);
            $final = $draft;
        }

        $ill = (string) ($plan['ilustracao'] ?? '');
        return [
            'title'            => $this->cut($plan['titulo'] ?? $label, 255),
            'excerpt'          => $this->cut($plan['resumo'] ?? '', 500),
            'content'          => $final,
            'meta_description' => $this->cut($plan['meta_description'] ?? ($plan['resumo'] ?? ''), 255),
            'tags'             => $this->cut(mb_strtolower((string) ($plan['tags'] ?? '')), 255),
            'keyword'          => $this->cut($plan['palavra_chave'] ?? ($brief['keyword'] ?? ''), 120),
            'cover'            => [
                'category'     => $this->cut($plan['categoria'] ?? 'Terceiro setor', 32),
                'title'        => $this->cut($plan['titulo_capa'] ?? ($plan['titulo'] ?? $label), 80),
                'subtitle'     => $this->cut($plan['subtitulo_capa'] ?? '', 90),
                'illustration' => isset(BlogCoverService::ILLUSTRATIONS[$ill]) ? $ill : 'passos',
            ],
            // imagens do meio do texto
            'steps_title'      => $this->cut($plan['titulo_passos'] ?? '', 70),
            'steps'            => $this->shortList($plan['passos'] ?? [], 6, 80),
            'checklist'        => $this->shortList($plan['checklist'] ?? [], 7, 80),
            'notes'            => $notes,
        ];
    }

    // ------------------------------------------------------------------ etapas

    private function plan(string $label, array $brief = []): array
    {
        $ills = implode(', ', array_map(fn ($k, $v) => "\"$k\" ($v)", array_keys(BlogCoverService::ILLUSTRATIONS), BlogCoverService::ILLUSTRATIONS));
        $pauta = $this->briefText($brief);
        $user = <<<PROMPT
Planeje um post do blog sobre: **{$label}**.
{$pauta}
Pense em quem vai ler, na dúvida concreta que essa pessoa tem e no que ela vai conseguir fazer depois de ler.
O texto precisa servir para quem procura o tema no Google: escolha uma palavra-chave principal (o que a pessoa digitaria) e use as perguntas que ela realmente faz.

Responda APENAS com um objeto JSON válido, sem markdown, com estes campos:
{
  "publico": "quem lê, em uma frase",
  "duvida": "a dúvida ou o problema concreto do leitor, em uma frase",
  "promessa": "o que o leitor vai saber fazer depois de ler, em uma frase",
  "titulo": "título específico e útil, até 70 caracteres, sem caça-clique",
  "titulo_capa": "versão curta do título para a imagem de capa, até 55 caracteres",
  "subtitulo_capa": "complemento curto para a capa, até 60 caracteres, sem ponto final duplo",
  "categoria": "categoria do blog em 1 a 3 palavras (ex.: Captação de recursos, Prestação de contas, LGPD)",
  "ilustracao": "uma destas chaves: {$ills}",
  "palavra_chave": "a busca principal, em 2 a 5 palavras, como a pessoa digitaria no Google",
  "secoes": [{"titulo": "título da seção", "pontos": ["o que a seção explica: quem faz, o quê, com que documento, em que ordem"]}],
  "exemplo": "um caso prático com uma organização fictícia, com começo, problema e o que ela fez; será marcada como exemplo no texto",
  "modelo": "um modelo pronto para o leitor copiar e adaptar (ex.: texto curto de ofício, roteiro de reunião, campos de uma planilha), ou vazio se não fizer sentido",
  "titulo_passos": "título curto para a imagem de passo a passo, até 45 caracteres",
  "passos": ["de 3 a 6 passos curtos (até 70 caracteres cada), na ordem em que o leitor deve fazer"],
  "checklist": ["de 5 a 7 itens curtos (até 70 caracteres cada) que o leitor pode conferir esta semana"],
  "links_internos": ["até 3 URLs da lista de artigos do blog que ajudam o leitor a ir além; deixe vazio se nenhum servir"],
  "perguntas": ["3 a 4 perguntas frequentes reais sobre o tema"],
  "afirmacoes_legais": ["leis ou regras que o texto vai citar; deixe vazio se não tiver certeza"],
  "resumo": "resumo de 1 a 2 frases, até 200 caracteres",
  "meta_description": "descrição para o Google, até 155 caracteres, começando pela palavra-chave",
  "tags": "3 a 5 tags em minúsculas, separadas por vírgula"
}
Use de 4 a 6 seções.
PROMPT;

        $data = json_decode($this->extractJson($this->ask($user)), true);
        if (!is_array($data) || empty($data['titulo']) || empty($data['secoes'])) {
            throw new RuntimeException('A IA devolveu um roteiro em formato inesperado. Tente novamente.');
        }
        // só vale link para artigo que está na lista
        $allowed = array_column($brief['links'] ?? [], 'url');
        $data['links_internos'] = array_values(array_slice(array_filter(
            (array) ($data['links_internos'] ?? []),
            fn ($u) => is_string($u) && in_array($u, $allowed, true)
        ), 0, 3));
        return $data;
    }

    private function write(string $label, array $plan, array $brief = []): string
    {
        $planJson = json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $kw = trim((string) ($plan['palavra_chave'] ?? ($brief['keyword'] ?? '')));
        $links = $this->linksText($plan['links_internos'] ?? [], $brief['links'] ?? []);
        $user = <<<PROMPT
Escreva o post sobre **{$label}** seguindo este roteiro:

{$planJson}

Estrutura obrigatória:
1. Abertura em 2 parágrafos curtos, sem título: uma situação real que o leitor reconhece e o que ele vai aprender. A palavra-chave "{$kw}" aparece no primeiro parágrafo, de forma natural.
2. As seções do roteiro, cada uma com <h2>. Use <h3> só se ajudar. Explique o "como", não só o "o quê". Use a palavra-chave ou uma variação em pelo menos um <h2>.
3. Uma seção <h2>Na prática</h2> com o exemplo do roteiro, contado como uma pequena história (situação, problema, o que fizeram, resultado). A organização é fictícia: escreva "(exemplo)" logo depois do nome dela.
4. Se o roteiro tiver "modelo", uma seção <h2>Modelo pronto para usar</h2> com o modelo dentro de <blockquote>, para o leitor copiar e adaptar.
5. Uma seção <h2>Checklist</h2> com uma <ul> com os itens do checklist do roteiro.
6. Uma seção <h2>Perguntas frequentes</h2> com as perguntas em <h3> e a resposta em um <p> direto, de 2 a 4 frases.
7. Um fechamento <h2>Próximo passo</h2> com 1 parágrafo. Pode citar a Vivensi uma única vez, como ferramenta para organizar o que foi explicado, com link para https://vivensi.app.br. Sem tom de propaganda.

Para não ficar genérico:
- Cada seção traz pelo menos uma ação concreta: quem faz, o que faz, com que documento ou ferramenta e quando.
- Prefira exemplos do dia a dia de uma organização pequena a explicações abstratas.
- Não repita a mesma ideia em seções diferentes.
{$links}
Tamanho: de 1.200 a 1.500 palavras.
Formato: só HTML, com as tags <h2>, <h3>, <p>, <ul>, <ol>, <li>, <strong>, <em>, <blockquote> e <a href>. Sem <h1>, sem estilos, sem scripts, sem crases de código. Comece direto pelo primeiro <p>.

{$this->context()}
PROMPT;

        $html = $this->cleanHtml($this->ask($user));
        if (mb_strlen(strip_tags($html)) < 2500) {
            throw new RuntimeException('A IA devolveu um texto curto demais. Tente novamente.');
        }
        return $html;
    }

    /** @return array{0:string,1:array<int,string>} */
    private function review(string $html, array $brief = []): array
    {
        $blogLinks = array_column($brief['links'] ?? [], 'url');
        $allowedLinks = $blogLinks ? "https://vivensi.app.br e estes artigos do blog: " . implode(', ', $blogLinks) : 'https://vivensi.app.br';
        $user = <<<PROMPT
Você é o editor do blog. Revise o post abaixo e devolva a versão final.

O que fazer:
- Corte frases feitas, repetições, rodeios e qualquer trecho proibido pelas regras de estilo.
- Quebre frases com mais de 25 palavras e parágrafos com mais de 3 frases.
- Troque termos vagos por instruções concretas, sem inventar dados.
- Remova números, prazos, valores ou artigos de lei de que você não tenha certeza, ou deixe a frase mais geral.
- Garanta que a organização do exemplo esteja marcada com "(exemplo)" e que os únicos links sejam: {$allowedLinks}. Remova qualquer outro link.
- Troque trechos genéricos ("é fundamental", "busque se organizar") por uma ação concreta, sem inventar dados.
- Mantenha a estrutura, as seções e o tamanho (no máximo 10% mais curto).

Formato da resposta:
- Primeiro, o HTML final completo, só com as tags permitidas (<h2>, <h3>, <p>, <ul>, <ol>, <li>, <strong>, <em>, <blockquote>, <a href>).
- Depois, numa linha sozinha, escreva ===CONFERIR===
- Depois, de 0 a 6 linhas começando com "- ", cada uma com uma afirmação do texto que uma pessoa deve conferir antes de publicar (lei, artigo, prazo, valor, órgão). Se não houver, escreva "- nada a conferir".

POST:
{$html}
PROMPT;

        $raw = $this->ask($user);
        $parts = preg_split('/^\s*={3}\s*CONFERIR\s*={3}\s*$/mi', $raw, 2);
        $final = $this->cleanHtml($parts[0] ?? '');
        $notes = [];
        foreach (preg_split('/\R/', $parts[1] ?? '') as $line) {
            $line = trim(ltrim(trim($line), "-•* \t"));
            if ($line !== '' && !preg_match('/^nada a conferir\.?$/i', $line)) {
                $notes[] = $this->cut($line, 300);
            }
        }
        return [$final !== '' ? $final : $html, array_slice($notes, 0, 6)];
    }

    // ------------------------------------------------------------------ apoio

    private function briefText(array $brief): string
    {
        $out = [];
        if (!empty($brief['keyword'])) $out[] = 'Palavra-chave sugerida na pauta: ' . $brief['keyword'];
        if (!empty($brief['angle']))   $out[] = 'Ângulo combinado na pauta: ' . $brief['angle'];
        $qs = array_values(array_filter(array_map('trim', (array) ($brief['questions'] ?? []))));
        if ($qs) $out[] = "Perguntas que o leitor faz (use como perguntas frequentes):\n- " . implode("\n- ", $qs);
        $links = $brief['links'] ?? [];
        if ($links) {
            $out[] = "Artigos já publicados no blog (pode escolher até 3 para \"links_internos\"):\n"
                . implode("\n", array_map(fn ($l) => '- ' . $l['title'] . ' — ' . $l['url'], $links));
        }
        return $out ? "\n" . implode("\n\n", $out) . "\n" : '';
    }

    private function linksText(array $chosen, array $all): string
    {
        if (!$chosen) return '';
        $titles = array_column($all, 'title', 'url');
        $lines = array_map(fn ($u) => '- <a href="' . $u . '">' . ($titles[$u] ?? $u) . '</a>', $chosen);
        return "- Coloque estes links para outros artigos do blog dentro do texto, onde fizerem sentido, com o título como texto do link (no máximo uma vez cada):\n"
            . implode("\n", $lines) . "\n";
    }

    private function shortList($items, int $max, int $len): array
    {
        $out = [];
        foreach ((array) $items as $it) {
            $it = trim(strip_tags((string) $it));
            if ($it !== '') $out[] = $this->cut($it, $len);
        }
        return array_slice($out, 0, $max);
    }

    private function context(): string
    {
        return self::VIVENSI_CONTEXT;
    }

    private function ask(string $user): string
    {
        $response = $this->deepSeek->chat(
            messages: [
                ['role' => 'system', 'content' => self::STYLE],
                ['role' => 'user',   'content' => $user],
            ],
            model: self::MODEL,
            tenantId: null,
            timeout: self::TIMEOUT,
        );

        if (isset($response['error'])) {
            throw new RuntimeException((string) $response['error']);
        }
        $raw = trim((string) ($response['choices'][0]['message']['content'] ?? ''));
        if ($raw === '') {
            throw new RuntimeException('IA retornou resposta vazia. Tente novamente.');
        }
        return $raw;
    }

    private function cleanHtml(string $raw): string
    {
        $html = trim($raw);
        $html = preg_replace('/^```(?:html)?\s*|\s*```$/i', '', $html);
        $html = preg_replace('#<h1[^>]*>.*?</h1>#si', '', $html);
        // tudo o que vier antes do primeiro bloco HTML (ex.: "Aqui está o post:")
        $pos = stripos($html, '<');
        if ($pos !== false && $pos > 0) $html = substr($html, $pos);
        return trim($html);
    }

    private function cut($value, int $max): string
    {
        return mb_substr(trim((string) $value), 0, $max);
    }

    /** Modelo às vezes envolve JSON em ```json ... ```. Extrai só o objeto. */
    private function extractJson(string $raw): string
    {
        $raw = trim($raw);
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $raw, $m)) {
            return $m[1];
        }
        $start = strpos($raw, '{');
        $end   = strrpos($raw, '}');
        if ($start !== false && $end !== false && $end > $start) {
            return substr($raw, $start, $end - $start + 1);
        }
        return $raw;
    }
}

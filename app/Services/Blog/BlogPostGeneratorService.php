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
- Incluir links para outros sites. O único link permitido é https://vivensi.app.br.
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
        $label = self::themeLabel($theme);

        $plan  = $this->plan($label);
        $draft = $this->write($label, $plan);
        [$final, $notes] = $this->review($draft);

        // Se o revisor devolver algo muito menor, fica o texto da etapa 2
        if (mb_strlen(strip_tags($final)) < 0.7 * mb_strlen(strip_tags($draft))) {
            Log::warning('BlogPostGenerator: revisão encurtou demais; mantido o texto original', ['theme' => $theme]);
            $final = $draft;
        }

        $ill = (string) ($plan['ilustracao'] ?? '');
        return [
            'title'            => $this->cut($plan['titulo'] ?? $label, 255),
            'excerpt'          => $this->cut($plan['resumo'] ?? '', 500),
            'content'          => $final,
            'meta_description' => $this->cut($plan['meta_description'] ?? ($plan['resumo'] ?? ''), 255),
            'tags'             => $this->cut(mb_strtolower((string) ($plan['tags'] ?? '')), 255),
            'cover'            => [
                'category'     => $this->cut($plan['categoria'] ?? 'Terceiro setor', 32),
                'title'        => $this->cut($plan['titulo_capa'] ?? ($plan['titulo'] ?? $label), 80),
                'subtitle'     => $this->cut($plan['subtitulo_capa'] ?? '', 90),
                'illustration' => isset(BlogCoverService::ILLUSTRATIONS[$ill]) ? $ill : 'passos',
            ],
            'notes'            => $notes,
        ];
    }

    // ------------------------------------------------------------------ etapas

    private function plan(string $label): array
    {
        $ills = implode(', ', array_map(fn ($k, $v) => "\"$k\" ($v)", array_keys(BlogCoverService::ILLUSTRATIONS), BlogCoverService::ILLUSTRATIONS));
        $user = <<<PROMPT
Planeje um post do blog sobre: **{$label}**.

Pense em quem vai ler, na dúvida concreta que essa pessoa tem e no que ela vai conseguir fazer depois de ler.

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
  "secoes": [{"titulo": "título da seção", "pontos": ["o que a seção explica, com o máximo de concretude"]}],
  "exemplo": "um caso prático com uma organização fictícia, que será marcada como exemplo no texto",
  "perguntas": ["3 perguntas frequentes reais sobre o tema"],
  "afirmacoes_legais": ["leis ou regras que o texto vai citar; deixe vazio se não tiver certeza"],
  "resumo": "resumo de 1 a 2 frases, até 200 caracteres",
  "meta_description": "descrição para o Google, até 155 caracteres, com a palavra-chave do tema",
  "tags": "3 a 5 tags em minúsculas, separadas por vírgula"
}
Use de 4 a 6 seções.
PROMPT;

        $data = json_decode($this->extractJson($this->ask($user)), true);
        if (!is_array($data) || empty($data['titulo']) || empty($data['secoes'])) {
            throw new RuntimeException('A IA devolveu um roteiro em formato inesperado. Tente novamente.');
        }
        return $data;
    }

    private function write(string $label, array $plan): string
    {
        $planJson = json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $user = <<<PROMPT
Escreva o post sobre **{$label}** seguindo este roteiro:

{$planJson}

Estrutura obrigatória:
1. Abertura em 2 parágrafos curtos, sem título: uma situação real que o leitor reconhece e o que ele vai aprender.
2. As seções do roteiro, cada uma com <h2>. Use <h3> só se ajudar. Explique o "como", não só o "o quê".
3. Uma seção <h2>Na prática</h2> com o exemplo do roteiro. A organização é fictícia: escreva "(exemplo)" logo depois do nome dela.
4. Uma seção <h2>Checklist</h2> com uma <ul> de 5 a 8 itens que o leitor pode fazer esta semana.
5. Uma seção <h2>Perguntas frequentes</h2> com as 3 perguntas em <h3> e a resposta em <p>.
6. Um fechamento <h2>Próximo passo</h2> com 1 parágrafo. Pode citar a Vivensi uma única vez, como ferramenta para organizar o que foi explicado, com link para https://vivensi.app.br. Sem tom de propaganda.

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
    private function review(string $html): array
    {
        $user = <<<PROMPT
Você é o editor do blog. Revise o post abaixo e devolva a versão final.

O que fazer:
- Corte frases feitas, repetições, rodeios e qualquer trecho proibido pelas regras de estilo.
- Quebre frases com mais de 25 palavras e parágrafos com mais de 3 frases.
- Troque termos vagos por instruções concretas, sem inventar dados.
- Remova números, prazos, valores ou artigos de lei de que você não tenha certeza, ou deixe a frase mais geral.
- Garanta que a organização do exemplo esteja marcada com "(exemplo)" e que o único link seja https://vivensi.app.br.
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

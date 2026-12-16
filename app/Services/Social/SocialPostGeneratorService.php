<?php

namespace App\Services\Social;

use App\Services\DeepSeekService;
use RuntimeException;

/**
 * Escreve posts de Instagram/Facebook (da Vivensi ou, com $ctx['org'], de uma
 * organização cliente) em duas etapas com o modelo "pro":
 *   1. redação: textos da arte (no formato do tipo) + legenda + hashtags;
 *   2. revisão de editor: corta vícios, confere tamanhos e regras, lista o que conferir.
 * O resultado nunca é publicado sozinho: entra como "aguardando aprovação".
 */
class SocialPostGeneratorService
{
    public const MODEL = 'deepseek-v4-pro';
    private const TIMEOUT = 140; // 2 chamadas: cabe no limite de 295 s do job

    /** Assuntos dos posts (o planejador escolhe um que não saiu há tempo). */
    public const PILLARS = [
        'planejamento-anual'     => 'Planejamento do ano da organização: metas, calendário e rotina',
        'metas-indicadores'      => 'Metas e indicadores de projetos sociais',
        'prestacao-contas'       => 'Prestação de contas sem correria',
        'financeiro-projetos'    => 'Organização financeira por projeto (termo de fomento, rubricas)',
        'editais-captacao'       => 'Captação de recursos por editais',
        'editais-prazos'         => 'Como não perder prazos de editais',
        'doacao-recorrente'      => 'Doação recorrente e relacionamento com doadores',
        'agradecer-doadores'     => 'Como agradecer e reter doadores',
        'voluntariado'           => 'Gestão e engajamento de voluntários',
        'atendimentos-registro'  => 'Registro de atendimentos e histórico dos beneficiários',
        'lista-presenca'         => 'Lista de presença e frequência em oficinas e turmas',
        'impacto-social'         => 'Como mostrar o impacto social com números simples',
        'transparencia'          => 'Transparência e portal da transparência da organização',
        'lgpd-beneficiarios'     => 'LGPD e cuidado com os dados dos beneficiários',
        'mrosc-parcerias'        => 'Parcerias com o poder público pelo MROSC',
        'conselhos-registro'     => 'Registro no conselho da criança e no conselho da assistência social',
        'formalizacao'           => 'Formalizar um projeto social como associação',
        'comunicacao-whatsapp'   => 'Comunicação com doadores e famílias pelo WhatsApp',
        'redes-sociais-osc'      => 'Redes sociais para organizações: o que postar',
        'equipe-rotina'          => 'Rotina da equipe e divisão de tarefas na organização',
        'relatorio-anual'        => 'Relatório anual de atividades',
        'documentos-em-dia'      => 'Documentos e certidões da organização em dia',
        'governanca'             => 'Diretoria, assembleia e governança da associação',
        'emendas-parlamentares'  => 'Emendas parlamentares para organizações sociais',
    ];

    /** Assuntos dos posts das organizações (painel do cliente). */
    public const ORG_PILLARS = [
        'causa'            => 'A causa da organização: por que este trabalho importa para a comunidade',
        'como-apoiar'      => 'Como apoiar a organização: doar, ser voluntário ou divulgar',
        'voluntariado'     => 'Convite ao voluntariado: como ajudar com tempo e talento',
        'transparencia'    => 'Transparência: como a organização presta contas e cuida dos recursos',
        'como-funciona'    => 'Como funciona o trabalho da organização com o público atendido',
        'agradecimento'    => 'Agradecimento a quem apoia: doadores, voluntários e parceiros',
        'orientacao'       => 'Orientação útil para o público atendido, ligada à área de atuação (direitos, serviços públicos, cuidados)',
        'comunidade'       => 'A comunidade e o território onde a organização atua',
        'missao-valores'   => 'A missão e os valores da organização no dia a dia',
        'doacao-mensal'    => 'Por que uma doação mensal, mesmo pequena, faz diferença',
        'parcerias'        => 'Convite a empresas e parceiros para apoiar os projetos',
        'acompanhe'        => 'Convite para conhecer o trabalho e acompanhar as redes da organização',
    ];

    private const VIVENSI = <<<TXT
A Vivensi é uma plataforma de gestão para organizações da sociedade civil. Recursos reais que podem ser citados:
- projetos com metas, etapas e indicadores;
- beneficiários, atendimentos e lista de presença por turma;
- doações, recibos, financeiro por projeto e prestação de contas com relatórios em PDF;
- relatório anual com o perfil do público atendido;
- portal da transparência da organização;
- WhatsApp oficial para falar com doadores e famílias;
- radar de editais e assistente de IA para o dia a dia.
Site: vivensi.app.br (no Instagram, o link fica na bio).
TXT;

    private const STYLE = <<<TXT
Você é o social media da Vivensi. Escreve para o Instagram e o Facebook da marca.
O público são dirigentes, coordenadores e voluntários de organizações da sociedade civil pequenas e médias, que leem no celular.

Regras:
- Português do Brasil, frases curtas, voz ativa, falando com o leitor ("você", "sua organização").
- Concreto e útil: cada post ensina algo que a pessoa consegue aplicar nesta semana.
- Alterne "organização", "OSC", "associação" e "entidade"; evite repetir "ONG".
- Nunca invente números, pesquisas, percentuais, valores, leis, prazos legais ou nomes de pessoas. Se não tiver certeza de um fato, não use.
- Sem clichês de IA: nada de "no mundo atual", "é fundamental", "desbloqueie", "jornada", "potencialize", "transforme", "eleve".
- A Vivensi aparece no máximo uma vez nos textos da arte e uma vez na legenda, de forma natural (como ajuda, não como anúncio).
- Emojis só na legenda, no máximo 3.
- Responda sempre só com JSON válido, sem texto antes ou depois.
TXT;

    /** Regras quando o post é da própria organização (painel do cliente). */
    private const ORG_STYLE = <<<TXT
Você é o social media de uma organização da sociedade civil e escreve para o Instagram e o Facebook dela.
O público é a comunidade atendida, apoiadores, doadores, voluntários e parceiros, que leem no celular.

Regras:
- Português do Brasil, frases curtas, voz ativa, tom acolhedor e próximo. A organização fala na primeira pessoa do plural ("nós", "nosso projeto").
- Use só o que está nas informações da organização. Nunca invente números, resultados, atividades, eventos, datas, horários, endereços, telefones, parcerias, prêmios, nomes de pessoas ou depoimentos.
- Números: só os que vierem nas informações, exatamente como estão.
- Nunca cite nome de beneficiário, criança ou família; fale do grupo ("as famílias", "as crianças do projeto").
- Quando faltar informação, escreva de forma geral e verdadeira em vez de inventar detalhes.
- Sem clichês de IA: nada de "no mundo atual", "é fundamental", "desbloqueie", "jornada", "potencialize", "transforme", "eleve".
- Não mencione a Vivensi nem outras marcas de software.
- Emojis só na legenda, no máximo 3.
- Responda sempre só com JSON válido, sem texto antes ou depois.
TXT;

    public function __construct(private DeepSeekService $deepSeek) {}

    private function isOrg(array $ctx): bool
    {
        return !empty($ctx['org']);
    }

    /**
     * @param array $ctx tema (label), blog ([titulo, resumo, url]) ou data ([nome, gancho, dia, mes])
     * @return array{art: array, caption: string, hashtags: string[], conferir: string[]}
     */
    public function generate(string $type, array $ctx): array
    {
        if (!isset(SocialArtService::TYPES[$type])) {
            throw new RuntimeException("Tipo de post desconhecido: {$type}");
        }
        if ($type === 'bastidores' && !$this->isOrg($ctx)) {
            throw new RuntimeException('O post de bastidores é só para as organizações (usa as fotos delas).');
        }
        $raw = $this->json($this->ask($this->writePrompt($type, $ctx), $ctx));
        $draft = $this->normalize($type, $raw, $ctx);     // valida já a 1ª versão

        // revisão: se vier quebrada, fica a 1ª versão (melhor que perder o post)
        try {
            $reviewed = $this->json($this->ask($this->reviewPrompt($type, $raw, $ctx), $ctx));
            $final = $this->normalize($type, $reviewed + $raw, $ctx);
        } catch (RuntimeException $e) {
            $reviewed = ['conferir' => ['A revisão automática falhou; revise o texto com atenção.']];
            $final = $draft;
        }
        $final['conferir'] = array_values(array_slice(array_filter(array_map(
            fn ($c) => $this->cut($c, 200), (array) ($reviewed['conferir'] ?? [])
        )), 0, 5));
        return $final;
    }

    // ------------------------------------------------------------------ prompts

    private function writePrompt(string $type, array $ctx): string
    {
        if ($this->isOrg($ctx)) {
            return $this->orgWritePrompt($type, $ctx);
        }
        $assunto = match (true) {
            !empty($ctx['data']) => "Data comemorativa: {$ctx['data']['nome']} ({$ctx['data']['dia']} de {$ctx['data']['mes']}). Ligue a data ao dia a dia das organizações: {$ctx['data']['gancho']}.",
            !empty($ctx['blog'])  => "Transforme este artigo do blog da Vivensi em post (sem copiar frases longas):\nTítulo: {$ctx['blog']['titulo']}\nResumo: {$ctx['blog']['resumo']}\nNa legenda, convide a ler o artigo completo no blog (link na bio).",
            default               => 'Assunto: ' . ($ctx['tema'] ?? 'gestão de organizações sociais') . '.',
        };
        $quando = !empty($ctx['quando']) ? "\nO post sai em {$ctx['quando']}; se fizer sentido, considere a época do ano." : '';

        $formato = match ($type) {
            'carrossel' => <<<TXT
Formato: CARROSSEL passo a passo (capa, de 3 a 5 passos e um slide final).
JSON:
{"categoria": "tema curto, até 24 caracteres",
 "titulo": "título da capa que prende, até 70 caracteres",
 "subtitulo": "promessa do carrossel, até 100 caracteres",
 "passos": [{"titulo": "ação no imperativo, até 45 caracteres", "texto": "como fazer, 2 ou 3 frases, até 230 caracteres", "vivensi": "opcional: como a Vivensi ajuda nesse passo, até 80 caracteres, ou vazio"}],
 "final": {"titulo": "fechamento, até 70 caracteres", "itens": ["de 3 a 5 recursos da Vivensi ligados ao tema, até 30 caracteres cada"], "botao": "chamada curta, até 24 caracteres, ex.: Conheça no link da bio"},
 "legenda": "...", "hashtags": ["..."]}
Use "vivensi" em no máximo 2 passos.
TXT,
            'dica' => <<<TXT
Formato: DICA com lista (uma imagem).
JSON:
{"categoria": "tema curto, até 24 caracteres",
 "titulo": "título que prende, até 65 caracteres",
 "subtitulo": "uma frase de apoio, até 90 caracteres",
 "itens": ["de 3 a 5 itens curtos e práticos, até 34 caracteres cada"],
 "legenda": "...", "hashtags": ["..."]}
TXT,
            'frase' => <<<TXT
Formato: FRASE para refletir (uma imagem), autoral da Vivensi (não atribua a outra pessoa).
JSON:
{"categoria": "até 24 caracteres, ex.: Para refletir",
 "frase": "frase marcante e verdadeira sobre o assunto, até 140 caracteres",
 "autor": "",
 "legenda": "...", "hashtags": ["..."]}
TXT,
            'data' => <<<TXT
Formato: DATA COMEMORATIVA (uma imagem).
JSON:
{"categoria": "até 24 caracteres, ex.: Data do terceiro setor",
 "nome": "nome oficial da data",
 "texto": "mensagem curta ligando a data às organizações, até 140 caracteres",
 "legenda": "...", "hashtags": ["..."]}
TXT,
        };

        $vivensi = self::VIVENSI;
        return <<<TXT
{$assunto}{$quando}

{$formato}

Legenda ("legenda"): primeira linha forte (até 90 caracteres) que faça parar de rolar; depois de 3 a 6 parágrafos curtos que completam a arte sem repeti-la; termine com uma chamada (salvar, comentar, compartilhar com a diretoria ou o link na bio). Até 1.200 caracteres. Sem hashtags no meio do texto.
Hashtags ("hashtags"): de 5 a 8, sem acento, misturando gerais (#terceirosetor, #osc) e do assunto.

{$vivensi}
TXT;
    }

    private function orgWritePrompt(string $type, array $ctx): string
    {
        $org = (array) $ctx['org'];
        $nome = (string) ($org['nome'] ?? 'a organização');
        $assunto = match (true) {
            !empty($ctx['data'])     => "Data comemorativa: {$ctx['data']['nome']} ({$ctx['data']['dia']} de {$ctx['data']['mes']}). Ligue a data à causa e ao trabalho da {$nome}, sem inventar atividades.",
            !empty($ctx['numeros'])  => "Resultados de {$ctx['numeros']['periodo']}. Os números (já entram na arte, não repita outros):\n"
                . implode("\n", array_map(fn ($i) => "- {$i['valor']} {$i['rotulo']}", (array) $ctx['numeros']['itens']))
                . "\nAgradeça e mostre o que esses números significam para a comunidade.",
            !empty($ctx['projeto'])  => "Apresentar o projeto \"{$ctx['projeto']['nome']}\" da organização (dados abaixo). Conte o que é, para quem é e como apoiar, só com o que está nos dados.",
            default                  => 'Assunto: ' . ($ctx['tema'] ?? 'o trabalho da organização') . '.',
        };
        $quando = !empty($ctx['quando']) ? "\nO post sai em {$ctx['quando']}; se fizer sentido, considere a época do ano." : '';

        $formato = match ($type) {
            'carrossel' => <<<TXT
Formato: CARROSSEL (capa, de 3 a 5 slides e um slide final).
JSON:
{"categoria": "tema curto, até 24 caracteres",
 "titulo": "título da capa que prende, até 70 caracteres",
 "subtitulo": "promessa do carrossel, até 100 caracteres",
 "passos": [{"titulo": "até 45 caracteres", "texto": "2 ou 3 frases, até 230 caracteres", "destaque": "opcional: como isso acontece na organização, só com base nas informações, até 80 caracteres, ou vazio"}],
 "final": {"titulo": "fechamento, até 70 caracteres", "itens": ["de 3 a 5 formas de apoiar ou próximos passos, até 30 caracteres cada"], "botao": "chamada curta, até 24 caracteres, ex.: Saiba mais no link da bio"},
 "legenda": "...", "hashtags": ["..."]}
TXT,
            'dica' => <<<TXT
Formato: POST com lista (uma imagem).
JSON:
{"categoria": "tema curto, até 24 caracteres",
 "titulo": "título que prende, até 65 caracteres",
 "subtitulo": "uma frase de apoio, até 90 caracteres",
 "itens": ["de 3 a 5 itens curtos, até 34 caracteres cada"],
 "legenda": "...", "hashtags": ["..."]}
TXT,
            'frase' => <<<TXT
Formato: FRASE (uma imagem), autoral da organização (não atribua a outra pessoa).
JSON:
{"categoria": "até 24 caracteres, ex.: Para refletir",
 "frase": "frase marcante e verdadeira sobre a causa, até 140 caracteres",
 "autor": "",
 "legenda": "...", "hashtags": ["..."]}
TXT,
            'data' => <<<TXT
Formato: DATA COMEMORATIVA (uma imagem).
JSON:
{"categoria": "até 24 caracteres",
 "nome": "nome oficial da data",
 "texto": "mensagem curta ligando a data à causa da organização, até 140 caracteres",
 "legenda": "...", "hashtags": ["..."]}
TXT,
            'numeros' => <<<TXT
Formato: RESULTADOS DO MÊS (uma imagem; os números entram sozinhos na arte).
JSON:
{"categoria": "até 24 caracteres, ex.: Resultados de novembro",
 "titulo": "título curto e caloroso, até 60 caracteres, sem números",
 "texto": "uma ou duas frases sobre o que esses números significam, até 150 caracteres, sem números novos",
 "legenda": "...", "hashtags": ["..."]}
TXT,
            'bastidores' => <<<TXT
Formato: BASTIDORES (uma imagem com fotos da organização ao lado do texto).
As fotos são escolhidas pela organização e você NÃO as vê: não descreva o que aparece nelas, não diga quem está nelas nem onde foram tiradas. Fale do dia a dia, do cuidado e de quem faz o trabalho acontecer, de forma geral e verdadeira.
JSON:
{"categoria": "até 24 caracteres, ex.: Bastidores",
 "titulo": "título caloroso, até 60 caracteres",
 "subtitulo": "uma frase de apoio, até 90 caracteres",
 "legenda": "...", "hashtags": ["..."]}
TXT,
        };

        $info = $this->orgInfo($ctx);
        return <<<TXT
{$assunto}{$quando}

{$formato}

Legenda ("legenda"): primeira linha forte (até 90 caracteres); depois de 2 a 5 parágrafos curtos que completam a arte sem repeti-la; termine com uma chamada (compartilhar, comentar, apoiar ou o link na bio). Até 1.000 caracteres. Sem hashtags no meio do texto.
Hashtags ("hashtags"): de 5 a 8, sem acento, ligadas à causa, à cidade e à organização.

{$info}
TXT;
    }

    /** Bloco com o que se sabe da organização (é a única fonte de fatos). */
    private function orgInfo(array $ctx): string
    {
        $o = (array) $ctx['org'];
        $l = ['Informações da organização (use só estas; não invente nada além):', '- Nome: ' . ($o['nome'] ?? '')];
        if (!empty($o['cidade'])) $l[] = '- Cidade: ' . $o['cidade'];
        if (!empty($o['area'])) $l[] = '- Área de atuação: ' . $o['area'];
        if (!empty($o['missao'])) $l[] = '- Missão: ' . $o['missao'];
        if (!empty($o['visao'])) $l[] = '- Visão: ' . $o['visao'];
        if (!empty($o['valores'])) $l[] = '- Valores: ' . $o['valores'];
        if (!empty($o['portal'])) $l[] = '- Tem portal da transparência público (no Instagram, o link fica na bio).';
        $projetos = !empty($ctx['projeto']) ? [$ctx['projeto']] : (array) ($o['projetos'] ?? []);
        foreach (array_slice($projetos, 0, 6) as $p) {
            $d = array_filter([$p['descricao'] ?? null, isset($p['objetivo']) ? 'Objetivo: ' . $p['objetivo'] : null, isset($p['publico']) ? 'Público: ' . $p['publico'] : null]);
            $l[] = '- Projeto "' . ($p['nome'] ?? '') . '"' . ($d ? ': ' . implode(' ', $d) : '');
        }
        return implode("\n", $l);
    }

    private function reviewPrompt(string $type, array $draft, array $ctx = []): string
    {
        $json = json_encode(array_diff_key($draft, ['conferir' => 1]), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($this->isOrg($ctx)) {
            $info = $this->orgInfo($ctx);
            return <<<TXT
Revise este post ({$type}) como editor exigente e devolva o MESMO JSON corrigido, com os mesmos campos, mais "conferir": uma lista (pode ser vazia) do que um humano da organização deve checar antes de publicar.

Corrija:
- português, clareza e frases longas;
- tamanhos acima dos limites (títulos curtos cabem melhor na arte);
- clichês de IA e exageros;
- qualquer fato, número, atividade, evento, data, parceria ou nome que NÃO esteja nas informações abaixo: retire;
- nome de beneficiário, criança ou família: retire;
- descrição do que apareceria nas fotos (quem, onde, o que estão fazendo): retire, a IA não vê as fotos;
- menção à Vivensi: retire;
- legenda que só repete a arte: deixe complementar.

{$info}

Post:
{$json}
TXT;
        }
        return <<<TXT
Revise este post ({$type}) como editor exigente e devolva o MESMO JSON corrigido, com os mesmos campos, mais "conferir": uma lista (pode ser vazia) do que um humano deve checar antes de publicar (fatos, datas, menções a leis).

Corrija:
- português, clareza e frases longas;
- tamanhos acima dos limites (títulos curtos cabem melhor na arte);
- clichês de IA e exageros de venda;
- qualquer número, pesquisa ou fato que não seja certo: retire;
- legenda que só repete a arte: deixe complementar;
- a Vivensi aparecendo mais de uma vez na arte ou na legenda.

Post:
{$json}
TXT;
    }

    // ------------------------------------------------------------------ saída

    private function normalize(string $type, array $d, array $ctx): array
    {
        $s = fn ($k, $max) => $this->cut($d[$k] ?? '', $max);
        $list = fn ($v, $max, $n) => array_values(array_slice(array_filter(array_map(fn ($x) => $this->cut(is_array($x) ? ($x['texto'] ?? $x['titulo'] ?? '') : $x, $max), (array) $v)), 0, $n));

        $art = match ($type) {
            'carrossel' => [
                'categoria' => $s('categoria', 28),
                'titulo'    => $s('titulo', 90),
                'subtitulo' => $s('subtitulo', 120),
                'passos'    => array_values(array_slice(array_filter(array_map(fn ($p) => is_array($p) ? [
                    'titulo'  => $this->cut($p['titulo'] ?? '', 60),
                    'texto'   => $this->cut($p['texto'] ?? '', 280),
                    'vivensi' => $this->cut($p['vivensi'] ?? $p['destaque'] ?? '', 100),
                ] : null, (array) ($d['passos'] ?? [])), fn ($p) => $p && $p['titulo'] !== ''), 0, 6)),
                'final'     => [
                    'titulo' => $this->cut($d['final']['titulo'] ?? '', 90),
                    'itens'  => $list($d['final']['itens'] ?? [], 34, 5),
                    'botao'  => $this->cut($d['final']['botao'] ?? '', 28) ?: ($this->isOrg($ctx) ? 'Saiba mais no link da bio' : 'Conheça no link da bio'),
                ],
            ],
            'dica' => [
                'categoria' => $s('categoria', 28),
                'titulo'    => $s('titulo', 90),
                'subtitulo' => $s('subtitulo', 120),
                'itens'     => $list($d['itens'] ?? [], 40, 5),
            ],
            'frase' => [
                'categoria' => $s('categoria', 28) ?: 'Para refletir',
                'frase'     => $s('frase', 180),
                'autor'     => $s('autor', 60),
            ],
            'data' => [
                'categoria' => $s('categoria', 28) ?: 'Data do terceiro setor',
                'dia'       => (string) ($ctx['data']['dia'] ?? ''),
                'mes'       => (string) ($ctx['data']['mes'] ?? ''),
                'nome'      => $s('nome', 110) ?: (string) ($ctx['data']['nome'] ?? ''),
                'texto'     => $s('texto', 170),
                'icone'     => (string) ($ctx['data']['icone'] ?? 'calendario'),
            ],
            'bastidores' => [
                'categoria' => $s('categoria', 28) ?: 'Bastidores',
                'titulo'    => $s('titulo', 80),
                'subtitulo' => $s('subtitulo', 120),
            ],
            'numeros' => [
                'categoria' => $s('categoria', 28) ?: 'Resultados de ' . mb_strtolower(explode(' ', (string) ($ctx['numeros']['periodo'] ?? 'mês'))[0]),
                'titulo'    => $s('titulo', 80),
                // os números vêm do sistema, nunca da IA
                'itens'     => array_values(array_slice((array) ($ctx['numeros']['itens'] ?? []), 0, 3)),
                'texto'     => $s('texto', 170),
            ],
        };
        if ($type === 'numeros' && !$art['itens']) {
            throw new RuntimeException('Não há números do mês para este post.');
        }

        $main = $art['titulo'] ?? $art['frase'] ?? $art['nome'] ?? '';
        if ($main === '') {
            throw new RuntimeException('A IA não devolveu o texto principal da arte.');
        }
        if ($type === 'carrossel' && count($art['passos']) < 2) {
            throw new RuntimeException('A IA devolveu um carrossel com menos de 2 passos.');
        }
        if ($type === 'dica' && count($art['itens']) < 2) {
            throw new RuntimeException('A IA devolveu uma dica sem itens.');
        }

        $caption = trim((string) ($d['legenda'] ?? ''));
        $caption = preg_replace('/(^|\s)#[\p{L}\p{N}_]+/u', '$1', $caption); // hashtags vão no fim
        $caption = trim(preg_replace("/\n{3,}/", "\n\n", $caption));
        if ($caption === '') {
            throw new RuntimeException('A IA não devolveu a legenda.');
        }
        $tags = [];
        foreach ((array) ($d['hashtags'] ?? []) as $t) {
            $t = preg_replace('/[^\p{L}\p{N}_]/u', '', \Illuminate\Support\Str::ascii((string) $t));
            if ($t !== '' && !in_array(mb_strtolower($t), array_map('mb_strtolower', $tags), true)) $tags[] = mb_strtolower($t);
        }
        $tags = array_slice($tags ?: ['terceirosetor', 'osc', 'gestaosocial'], 0, 8);

        return ['art' => $art, 'caption' => mb_substr($caption, 0, 1800), 'hashtags' => $tags,
            'conferir' => (array) ($d['conferir'] ?? [])];
    }

    /** Legenda final, pronta para publicar: texto + hashtags no fim. */
    public static function fullCaption(string $caption, array $hashtags): string
    {
        $tags = implode(' ', array_map(fn ($t) => '#' . ltrim($t, '#'), $hashtags));
        return trim($caption . ($tags !== '' ? "\n\n" . $tags : ''));
    }

    // ------------------------------------------------------------------ apoio

    private function ask(string $user, array $ctx = []): string
    {
        $response = $this->deepSeek->chat(
            messages: [
                ['role' => 'system', 'content' => $this->isOrg($ctx) ? self::ORG_STYLE : self::STYLE],
                ['role' => 'user',   'content' => $user],
            ],
            model: self::MODEL,
            tenantId: isset($ctx['tenant_id']) ? (int) $ctx['tenant_id'] : null,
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

    private function json(string $raw): array
    {
        $raw = trim($raw);
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $raw, $m)) {
            $raw = $m[1];
        } else {
            $a = strpos($raw, '{'); $b = strrpos($raw, '}');
            if ($a !== false && $b !== false && $b > $a) $raw = substr($raw, $a, $b - $a + 1);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('A IA devolveu um formato inesperado. Tente gerar de novo.');
        }
        return $data;
    }

    private function cut($value, int $max): string
    {
        $v = is_scalar($value) ? (string) $value : '';
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $v)), 0, $max);
    }
}

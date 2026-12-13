<?php

namespace App\Services\StrategyRoom;

use App\Models\StrategyMessage;

/**
 * Nomes legíveis da Sala de Estratégia.
 *
 * Os agentes citam as fontes com "handles" técnicos em crase (`saldo_mes`,
 * `tool:frequencia_e_evasao`). Isso é bom para rastrear, mas não pode
 * aparecer cru para o gestor. Aqui fica a tradução usada na tela e o nome
 * de cada pessoa da diretoria (usado também nos prompts).
 */
final class StrategyLabels
{
    /** Agente → nome da persona. */
    public const PERSONAS = [
        'financeiro'         => 'Olga',
        'inteligencia'       => 'Maria',
        'mobilizacao'        => 'Time Vibra',
        'programas'          => 'Sofia',
        'marketing'          => 'Cristiane',
        'atendimentos'       => 'Noêmia',
        'estrategista_chefe' => 'Bruce',
        'gestor'             => 'Você',
    ];

    /** Papel curto, para o transcript que vai aos prompts. */
    public const ROLES = [
        'financeiro'         => 'Financeiro',
        'inteligencia'       => 'Inteligência',
        'mobilizacao'        => 'Mobilização',
        'programas'          => 'Programas',
        'marketing'          => 'Marketing e Captação',
        'atendimentos'       => 'Atendimentos',
        'estrategista_chefe' => 'Estrategista-Chefe',
        'gestor'             => 'Gestor da organização',
    ];

    /** Fatos do catálogo e consultas (tools) → texto para o gestor. */
    public const FACTS = [
        // Catálogo da Olga
        'saldo_mes'            => 'saldo do mês',
        'receita_mes'          => 'receita do mês',
        'despesa_mes'          => 'despesa do mês',
        'receita_mes_anterior' => 'receita do mês anterior',
        'despesa_mes_anterior' => 'despesa do mês anterior',
        'receita_media_3m'     => 'média de receita dos últimos 3 meses',
        'despesa_media_3m'     => 'média de despesa dos últimos 3 meses',
        'dia_do_mes'           => 'dia do mês',
        'projetos_ativos'      => 'projetos ativos',
        'tarefas_vencidas'     => 'tarefas vencidas',
        'project_health_score' => 'nota financeira dos projetos',
        // Consultas
        'analisar_transacoes_por_projeto'  => 'receitas e despesas por projeto',
        'historico_health_score'           => 'histórico da nota dos projetos',
        'buscar_editais_cadastrados'       => 'editais cadastrados',
        'buscar_projetos_ativos_com_score' => 'projetos ativos e suas notas',
        'pipeline_de_clientes'             => 'carteira de clientes',
        'recibos_emitidos'                 => 'recibos emitidos',
        'prospeccao'                       => 'prospecção',
        'metricas_whatsapp_broadcasts'     => 'disparos de WhatsApp',
        'metricas_email_campaigns'         => 'campanhas de e-mail',
        'saude_da_base'                    => 'saúde da base de contatos',
        'frequencia_e_evasao'              => 'frequência e evasão',
        'termometro_teto_mei'              => 'teto anual do MEI',
        'notas_fiscais_pendentes'          => 'notas fiscais pendentes',
        'execucao_de_tarefas'              => 'execução das tarefas',
        'vitrine_de_captacao'              => 'vaquinhas, rifas e páginas de captação',
        'doadores_e_recorrencia'           => 'doadores e recorrência',
        'conteudo_e_redes'                 => 'posts e redes sociais',
        'calendario_de_captacao'           => 'calendário de captação',
        'panorama_atendimentos'            => 'panorama dos atendimentos',
        'alertas_de_acompanhamento'        => 'alertas de acompanhamento',
    ];

    /**
     * A equipe que fala na reunião (sem o Bruce), na ordem de fala.
     * Cristiane e Noêmia só sentam à mesa no modo institucional.
     */
    public const TEAM = ['financeiro', 'inteligencia', 'mobilizacao', 'programas', 'marketing', 'atendimentos'];

    private const SO_INSTITUCIONAL = ['marketing', 'atendimentos'];

    /** Quem fala na reunião deste tenant. @return string[] */
    public static function team(string $mode): array
    {
        return $mode === \App\Enums\StrategyRoomMode::Negocio
            ? array_values(array_diff(self::TEAM, self::SO_INSTITUCIONAL))
            : self::TEAM;
    }

    /**
     * A reunião roda em etapas de até 3 falas, cada uma num job com o próprio
     * tempo limite (6 falas seguidas passam dos 4 minutos de um job).
     * O modo negócio (4 falas) continua numa etapa só.
     *
     * @return array<int, string[]>
     */
    public static function stages(string $mode): array
    {
        $team = self::team($mode);

        return count($team) > 4 ? array_chunk($team, 3) : [$team];
    }

    /** "Olga (Financeiro), Maria (Inteligência) e Sofia (Programas)" — para os prompts. */
    public static function teamLine(string $mode): string
    {
        $nomes = array_map(fn ($a) => self::persona($a) . ' (' . self::ROLES[$a] . ')', self::team($mode));
        $ultimo = array_pop($nomes);

        return $nomes ? implode(', ', $nomes) . ' e ' . $ultimo : (string) $ultimo;
    }

    private const ENTITY = [
        'projeto'  => 'projeto',
        'edital'   => 'edital',
        'cliente'  => 'cliente',
        'prospect' => 'contato em prospecção',
    ];

    /**
     * Rótulo de uma reação do debate com o artigo certo:
     * "Concorda com a Maria", "Discorda do Time Vibra", "Complementa a Sofia".
     */
    public static function reactionLabel(string $posicao, string $alvo): string
    {
        $masc = $alvo === 'mobilizacao';
        $nome = self::persona($alvo);

        return match ($posicao) {
            'concorda'    => 'Concorda com ' . ($masc ? 'o ' : 'a ') . $nome,
            'discorda'    => 'Discorda ' . ($masc ? 'do ' : 'da ') . $nome,
            'complementa' => 'Complementa ' . ($masc ? 'o ' : 'a ') . $nome,
            default       => 'Comenta',
        };
    }

    /** Minúsculas e sem acento — para achar "Noemia" quando a fala diz "Noêmia". */
    public static function fold(string $text): string
    {
        return mb_strtolower(\Illuminate\Support\Str::ascii($text));
    }

    public static function persona(string $agent): string
    {
        return self::PERSONAS[$agent] ?? ucfirst(str_replace('_', ' ', $agent));
    }

    /** Texto legível de um handle (`saldo_mes`, `tool:x`, `projeto:12`, `financeiro`). */
    public static function fact(string $handle): string
    {
        $handle = trim($handle);
        if (isset(self::FACTS[$handle])) {
            return self::FACTS[$handle];
        }
        if (isset(self::PERSONAS[$handle])) {
            return self::PERSONAS[$handle];
        }
        if (str_contains($handle, ':')) {
            [$type, $id] = explode(':', $handle, 2);
            if ($type === 'tool') {
                return self::FACTS[$id] ?? str_replace('_', ' ', $id);
            }
            if (isset(self::ENTITY[$type])) {
                return self::ENTITY[$type] . (is_numeric($id) ? " #{$id}" : " {$id}");
            }
        }
        return str_replace('_', ' ', $handle);
    }

    /**
     * Fala pronta para a tela: escapa o HTML e troca `handle` pelo nome
     * legível em negrito. Vale também para falas antigas já gravadas.
     */
    public static function renderContent(string $content): string
    {
        $safe = e($content);

        $out = preg_replace_callback('/`([^`\n]{1,80})`/u', function ($m) {
            return '<strong>' . e(self::fact(html_entity_decode($m[1], ENT_QUOTES))) . '</strong>';
        }, $safe) ?? $safe;

        // Código de beneficiário (B-00042) abre o cadastro, dentro da organização.
        return preg_replace_callback('/\bB-\d{5,}\b/u', function ($m) {
            return '<a href="' . e(url('/ngo/beneficiaries/codigo/' . $m[0])) . '" class="sr-codigo" title="Abrir o caso">' . $m[0] . '</a>';
        }, $out) ?? $out;
    }

    /**
     * Conversa da reunião em texto, para dar contexto a quem vai responder
     * uma pergunta do gestor. Usa os nomes das personas.
     */
    public static function transcript(int $sessionId, int $maxChars = 9000): string
    {
        $lines = StrategyMessage::withoutGlobalScopes()
            ->where('strategy_session_id', $sessionId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['agent', 'content'])
            ->map(fn ($m) => self::persona($m->agent) . ' (' . (self::ROLES[$m->agent] ?? $m->agent) . '): '
                . preg_replace('/`([^`]+)`/u', '$1', trim((string) $m->content)))
            ->all();

        $text = implode("\n", $lines);

        // Mantém o fim da conversa (o mais recente) se passar do limite.
        return mb_strlen($text) > $maxChars ? '…' . mb_substr($text, -$maxChars) : $text;
    }
}

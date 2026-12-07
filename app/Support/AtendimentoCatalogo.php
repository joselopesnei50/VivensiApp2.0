<?php

namespace App\Support;

/**
 * Listas fixas do registro de atendimento.
 *
 * Tipificação: Resolução CNAS nº 109/2009 (Tipificação Nacional de Serviços
 * Socioassistenciais) + assessoramento/defesa de direitos (Resolução CNAS nº 27/2011).
 * O banco guarda a chave; relatórios mostram o rótulo.
 */
class AtendimentoCatalogo
{
    public const TIPIFICACOES = [
        'Proteção Social Básica' => [
            'paif'                 => 'PAIF – Proteção e Atendimento Integral à Família',
            'scfv'                 => 'SCFV – Convivência e Fortalecimento de Vínculos',
            'psb_domicilio'        => 'PSB no Domicílio – Pessoas com Deficiência e Idosas',
        ],
        'Proteção Social Especial – Média Complexidade' => [
            'paefi'                => 'PAEFI – Proteção e Atendimento Especializado a Famílias e Indivíduos',
            'abordagem_social'     => 'Serviço Especializado em Abordagem Social',
            'mse_meio_aberto'      => 'Medidas Socioeducativas em Meio Aberto (LA e PSC)',
            'pse_pcd_idosos'       => 'PSE para Pessoas com Deficiência, Idosas e suas Famílias',
            'pop_rua'              => 'Serviço Especializado para Pessoas em Situação de Rua',
        ],
        'Proteção Social Especial – Alta Complexidade' => [
            'acolhimento_institucional' => 'Acolhimento Institucional',
            'acolhimento_republica'     => 'Acolhimento em República',
            'familia_acolhedora'        => 'Acolhimento em Família Acolhedora',
            'calamidades'               => 'Proteção em Situações de Calamidades e Emergências',
        ],
        'Outros' => [
            'assessoramento'       => 'Assessoramento, Defesa e Garantia de Direitos',
            'nao_se_aplica'        => 'Não se aplica',
        ],
    ];

    /** Encaminhamentos dados na evolução: chave => [rótulo, ícone Font Awesome]. */
    public const ENCAMINHAMENTOS = [
        'cras'             => ['CRAS', 'fa-house-user'],
        'creas'            => ['CREAS', 'fa-shield-heart'],
        'saude'            => ['Saúde', 'fa-heart-pulse'],
        'conselho_tutelar' => ['Conselho Tutelar', 'fa-child-reaching'],
        'educacao'         => ['Educação', 'fa-graduation-cap'],
        'cesta_basica'     => ['Cesta básica', 'fa-basket-shopping'],
        'outros'           => ['Outros', 'fa-ellipsis'],
    ];

    /** @return array<string,string> chave => rótulo, sem grupos. */
    public static function tipificacoesPlanas(): array
    {
        $out = [];
        foreach (self::TIPIFICACOES as $itens) {
            $out += $itens;
        }
        return $out;
    }

    /** Rótulo da tipificação; texto antigo (não é chave) volta como está. */
    public static function tipificacaoLabel(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }
        return self::tipificacoesPlanas()[$key] ?? $key;
    }

    public static function encaminhamentoLabel(string $key): string
    {
        return self::ENCAMINHAMENTOS[$key][0] ?? $key;
    }

    public static function encaminhamentoIcon(string $key): string
    {
        return self::ENCAMINHAMENTOS[$key][1] ?? 'fa-share';
    }
}

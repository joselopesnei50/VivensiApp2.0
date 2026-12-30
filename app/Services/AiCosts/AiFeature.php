<?php

namespace App\Services\AiCosts;

/** Descobre qual função do sistema fez a chamada de IA, pela pilha de execução. */
class AiFeature
{
    public const LABELS = [
        'atendimento'  => 'Atendimento (WhatsApp e chat do site)',
        'transcricao'  => 'Transcrição de áudio',
        'sala'         => 'Sala de Estratégia',
        'blog'         => 'Blog da Vivensi',
        'posts'        => 'Posts para redes sociais',
        'sdr'          => 'Agente SDR',
        'radar'        => 'Radar de Editais',
        'editais'      => 'Análise e proposta de edital',
        'marketing'    => 'Plano de marketing',
        'email'        => 'E-mail marketing',
        'beneficiario' => 'Revisão de casos',
        'analise'      => 'Análise financeira',
        'indicadores'  => 'Indicadores Sociais',
        'projetos'     => 'Resumo de projetos',
        'relatorio'    => 'Relatório semanal',
        'prospeccao'   => 'Prospecção',
        'bruce'        => 'Bruce (assistente do painel)',
        'teste'        => 'Teste de conexão',
        'outros'       => 'Outros',
    ];

    /** Usadas pela própria Vivensi: não entram na conta de nenhuma organização. */
    private const INTERNAL = ['blog', 'sdr', 'radar', 'teste'];

    /**
     * A ordem importa: a primeira regra que bater com qualquer classe da pilha
     * vence. Por isso quem usa o Bruce por dentro (WhatsApp, chat do site) vem
     * antes do próprio Bruce.
     */
    private const RULES = [
        'Services\\Messaging\\AudioTranscriptionService'    => 'transcricao',
        'Services\\StrategyRoom\\'                          => 'sala',
        'Services\\Blog\\'                                  => 'blog',
        'Services\\Social\\'                                => 'posts',
        'Services\\SocialAIContentService'                  => 'posts',
        'Http\\Controllers\\ScheduledPostController'        => 'posts',
        'Http\\Controllers\\BannerController'               => 'posts',
        'Services\\Sdr\\'                                   => 'sdr',
        'Services\\Radar\\'                                 => 'radar',
        'Jobs\\GenerateGrant'                               => 'editais',
        'Services\\MarketingAIService'                      => 'marketing',
        'Services\\Email'                                   => 'email',
        'Services\\Beneficiaries\\'                         => 'beneficiario',
        'Services\\GeminiAnalysisService'                   => 'prospeccao',
        'Jobs\\GenerateProjectLogSummaryJob'                => 'projetos',
        'Jobs\\SendWeeklyReportJob'                         => 'relatorio',
        'Http\\Controllers\\SmartAnalysisController'        => 'analise',
        'Http\\Controllers\\PersonalBudgetController'       => 'analise',
        'Http\\Controllers\\SocialIndicatorController'      => 'indicadores',
        'Http\\Controllers\\IntegrationTestController'      => 'teste',
        'Jobs\\ProcessWhatsappAiResponse'                   => 'atendimento',
        'Http\\Controllers\\WhatsappController'             => 'atendimento',
        'Services\\Messaging\\'                             => 'atendimento',
        'Services\\WebChat\\'                               => 'atendimento',
        'Services\\Bruno\\'                                 => 'atendimento',
        'Http\\Controllers\\Admin\\Bruno'                   => 'atendimento',
        'Services\\BruceAiService'                          => 'bruce',
        'Http\\Controllers\\ChatController'                 => 'bruce',
    ];

    public static function detect(): string
    {
        $classes = [];
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 120) as $frame) {
            $class = $frame['class'] ?? '';
            if (str_starts_with($class, 'App\\') && !str_starts_with($class, __NAMESPACE__)) {
                $classes[substr($class, 4)] = true;
            }
        }
        return self::fromClasses(array_keys($classes));
    }

    /** @param string[] $classes classes da pilha, sem o "App\" */
    public static function fromClasses(array $classes): string
    {
        foreach (self::RULES as $prefix => $feature) {
            foreach ($classes as $class) {
                if (str_starts_with($class, $prefix)) {
                    return $feature;
                }
            }
        }
        return 'outros';
    }

    public static function isInternal(string $feature): bool
    {
        return in_array($feature, self::INTERNAL, true);
    }

    public static function label(string $feature): string
    {
        return self::LABELS[$feature] ?? $feature;
    }
}

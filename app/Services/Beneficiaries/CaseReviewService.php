<?php

namespace App\Services\Beneficiaries;

use App\Models\Attendance;
use App\Models\Beneficiary;
use App\Models\BeneficiaryCaseReview;
use App\Models\User;
use App\Services\DeepSeekService;
use App\Services\StrategyRoom\PromptRules;
use App\Services\StrategyRoom\ToolCallingAgent;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Orientação da Noêmia para um caso.
 *
 * O que vai para a IA (payload()): código, faixa etária, status, tamanho da
 * família, e a linha do tempo dos atendimentos só com data, tipo,
 * tipificação, destino dos encaminhamentos e se houve retorno, mais os
 * alertas do sistema. Nunca nome, CPF, NIS, endereço, telefone, a descrição
 * da evolução, complementos, detalhe ou observação de encaminhamento.
 */
class CaseReviewService
{
    public const MAX_ATENDIMENTOS = 12;

    public function __construct(private DeepSeekService $deepSeek, private CaseAlertService $alerts) {}

    /** Dados do caso que podem ir à IA. */
    public function payload(Beneficiary $b): array
    {
        $tenantId = (int) $b->tenant_id;
        $hoje = now()->startOfDay();

        $atendimentos = Attendance::where('tenant_id', $tenantId)
            ->where('beneficiary_id', $b->id)
            ->with(['referrals' => fn ($q) => $q->select('id', 'attendance_id', 'destino', 'retorno_em', 'created_at')])
            ->withCount('complements')
            ->orderByDesc('date')->orderByDesc('id')
            ->limit(self::MAX_ATENDIMENTOS)
            ->get(['id', 'date', 'type', 'tipificacao_suas'])
            ->reverse()
            ->map(fn ($a) => [
                'data'          => $a->date?->format('d/m/Y'),
                'dias_atras'    => $a->date ? (int) $a->date->copy()->startOfDay()->diffInDays($hoje) : null,
                'tipo'          => CaseAlertService::tipo($a->type),
                'tipificacao'   => CaseAlertService::tipificacao($a->tipificacao_suas),
                'encaminhamentos' => $a->referrals->map(fn ($r) => [
                    'destino'  => $r->label(),
                    'situacao' => $r->retorno_em
                        ? 'retorno registrado após ' . (int) Carbon::parse($r->created_at)->startOfDay()->diffInDays($r->retorno_em->copy()->startOfDay()) . ' dias'
                        : 'aguardando retorno há ' . (int) Carbon::parse($r->created_at)->startOfDay()->diffInDays($hoje) . ' dias',
                ])->values()->all(),
                'complementos'  => (int) $a->complements_count,
            ])
            ->values()
            ->all();

        $alertas = collect($this->alerts->all($tenantId, (int) $b->id))
            ->flatten(1)
            ->map(fn ($row) => CaseAlertService::titulo($row['tipo']) . ': ' . CaseAlertService::descricao($row))
            ->values()
            ->all();

        return [
            'codigo'              => $b->codigo,
            'faixa_etaria'        => CaseAlertService::faixaEtaria($b->birth_date),
            'status'              => ['active' => 'ativo', 'inactive' => 'inativo', 'graduated' => 'desligado por conclusão'][$b->status] ?? 'não informado',
            'cadastrado_ha_dias'  => $b->created_at ? (int) $b->created_at->copy()->startOfDay()->diffInDays($hoje) : null,
            'pessoas_na_familia'  => $b->familyMembers()->count(),
            'total_atendimentos'  => Attendance::where('tenant_id', $tenantId)->where('beneficiary_id', $b->id)->count(),
            'ultimos_atendimentos' => $atendimentos,
            'alertas_do_sistema'  => $alertas,
        ];
    }

    /** Pede a orientação e grava. Retorna ['review' => BeneficiaryCaseReview] ou ['error' => ...]. */
    public function review(Beneficiary $b, ?User $user): array
    {
        $dados = $this->payload($b);

        $messages = [
            ['role' => 'system', 'content' => self::systemPrompt() . "\n\n" . PromptRules::LANGUAGE],
            ['role' => 'user', 'content' => "DADOS DO CASO (estruturados, sem identificacao):\n"
                . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
                . "\n\nDe a sua orientacao para a equipe tecnica. Devolva SOMENTE o JSON no formato instruido."],
        ];

        $model = (string) config('strategy_room.models.atendimentos', 'deepseek-v4-flash');
        $response = $this->deepSeek->chat($messages, $model, null, (int) $b->tenant_id, 60);
        if (isset($response['error'])) {
            Log::warning('Beneficiarios/Orientacao: DeepSeek erro', ['tenant_id' => $b->tenant_id, 'err' => $response['error']]);
            return ['error' => $response['error']];
        }

        $parsed = ToolCallingAgent::parseJson((string) data_get($response, 'choices.0.message.content', ''));
        $orientacao = trim((string) ($parsed['orientacao'] ?? ''));
        if ($orientacao === '') {
            return ['error' => 'Resposta fora do formato.'];
        }

        $passos = collect(is_array($parsed['passos'] ?? null) ? $parsed['passos'] : [])
            ->filter(fn ($p) => is_string($p) && trim($p) !== '')
            ->map(fn ($p) => mb_substr(trim($p), 0, 300))
            ->take(3)->values()->all();

        $review = BeneficiaryCaseReview::create([
            'tenant_id'      => (int) $b->tenant_id,
            'beneficiary_id' => $b->id,
            'user_id'        => $user?->id,
            'orientacao'     => mb_substr($orientacao, 0, 1500),
            'passos'         => $passos,
            'atencao'        => ($a = trim((string) ($parsed['atencao'] ?? ''))) !== '' ? mb_substr($a, 0, 500) : null,
        ]);

        return ['review' => $review];
    }

    private static function systemPrompt(): string
    {
        return <<<'PROMPT'
Voce e a Noemia, consultora de Atendimentos do Vivensi. Assistente social com experiencia em SUAS (Tipificacao Nacional, Res. CNAS 109/2009), na articulacao com o SUS e no ECA. Vai orientar a equipe tecnica sobre UM caso, a partir dos dados estruturados do atendimento. Fala em portugues direto, com a equipe. Sem emojis.

## SIGILO
Voce so recebe o codigo do beneficiario (ex.: B-00042) e dados estruturados. Nao ha nome, documento, endereco nem o texto das evolucoes, e voce nunca pede nem tenta deduzir. Refira-se ao caso pelo codigo ou como "o caso".

## O QUE VOCE FAZ
Leia a linha do tempo (datas, tipos, tipificacao, encaminhamentos e retornos) e os alertas do sistema. Diga o que o padrao do acompanhamento sugere e quais os proximos passos, pensando na rede: CRAS/PAIF, CREAS/PAEFI, Saude (UBS, CAPS), Conselho Tutelar, Educacao e beneficios. Se ha crianca ou adolescente e indicio de violacao de direitos, o primeiro passo e verificar se o Conselho Tutelar ja acompanha e, se nao, comunicar (ECA art. 13). Encaminhamento sem retorno pede contrarreferencia.

## LIMITES
- So use o que esta nos dados. Nao invente fato, diagnostico ou situacao da familia.
- Nao conclua que houve violacao: fale em "indicio" e "verificar".
- Se os dados sao poucos, diga isso e sugira o que registrar para acompanhar melhor.
- A decisao e da equipe tecnica; voce apoia.

## FORMATO DE SAIDA (obrigatorio — devolva SOMENTE o JSON)
{"orientacao": "2 a 3 frases sobre o caso", "passos": ["verbo no infinitivo + o que fazer + prazo sugerido", "..."], "atencao": "1 frase de cuidado, ou vazio"}
- passos: de 1 a 3, o mais urgente primeiro.
PROMPT;
    }
}

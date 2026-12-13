<?php

namespace App\Services\Beneficiaries;

use App\Models\Beneficiary;
use App\Support\AtendimentoCatalogo;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Alertas de acompanhamento dos atendimentos, calculados no sistema.
 *
 * Fonte única para a tela "Casos para acompanhar", o cadastro do
 * beneficiário e a Noêmia na Sala de Estratégia. Cada linha traz o id do
 * beneficiário e o código (B-00042) — o nome só é buscado pela tela, nunca
 * aqui, para que o mesmo resultado possa ir à IA sem dado pessoal.
 */
class CaseAlertService
{
    public const DIAS_SEM_ATENDIMENTO = 60;

    public const DIAS_SEM_RETORNO = 30;

    public const DIAS_JANELA_VIOLACAO = 180;

    /**
     * Tipificações que indicam violação de direitos ou rompimento de
     * vínculos: PAEFI, abordagem social e acolhimento de crianças e
     * adolescentes. É indício, não confirmação — o alerta pede para
     * verificar se o Conselho Tutelar já acompanha.
     */
    public const TIPIFICACOES_VIOLACAO = ['paefi', 'abordagem_social', 'acolhimento_institucional', 'familia_acolhedora'];

    /** Tipos de atendimento da tela. Outro texto (importação antiga) vira "Outro". */
    public const TIPOS = ['Atendimento Social', 'Visita Domiciliar', 'Entr. Benefícios', 'Psicológico'];

    public const VIOLACAO = 'violacao_sem_conselho';
    public const SEM_RETORNO = 'encaminhamento_sem_retorno';
    public const SEM_ATENDIMENTO = 'sem_atendimento';

    public static function faixaEtaria($birthDate, ?Carbon $em = null): string
    {
        if (!$birthDate) {
            return 'sem data de nascimento';
        }
        try {
            $idade = Carbon::parse($birthDate)->diffInYears($em ?? now());
        } catch (\Throwable) {
            return 'sem data de nascimento';
        }

        return match (true) {
            $idade < 12 => 'criança',
            $idade < 18 => 'adolescente',
            $idade < 60 => 'adulto',
            default     => 'pessoa idosa',
        };
    }

    /** Rótulo da tipificação só para chave conhecida (texto antigo nunca sai daqui). */
    public static function tipificacao(?string $key): string
    {
        if ($key === null || $key === '') {
            return 'Sem tipificação';
        }

        return AtendimentoCatalogo::tipificacoesPlanas()[$key] ?? 'Outra (texto antigo)';
    }

    public static function tipo(?string $type): string
    {
        return in_array($type, self::TIPOS, true) ? $type : 'Outro';
    }

    /** Ativos sem atendimento há mais de 60 dias (ou nunca atendidos, cadastrados há mais de 60). */
    public function semAtendimento(int $tenantId, ?int $beneficiaryId = null): Collection
    {
        $hoje = now()->startOfDay();

        return DB::table('beneficiaries as b')
            ->leftJoin('attendances as a', function ($j) {
                $j->on('a.beneficiary_id', '=', 'b.id')->on('a.tenant_id', '=', 'b.tenant_id');
            })
            ->where('b.tenant_id', $tenantId)
            ->where('b.status', 'active')
            ->when($beneficiaryId, fn ($q) => $q->where('b.id', $beneficiaryId))
            ->groupBy('b.id', 'b.codigo_seq', 'b.created_at')
            ->select('b.id', 'b.codigo_seq', 'b.created_at', DB::raw('MAX(a.date) as ultimo'))
            ->get()
            ->map(function ($r) use ($hoje) {
                $ref = $r->ultimo ?: $r->created_at;
                if (!$ref) {
                    return null;
                }

                return [
                    'tipo'           => self::SEM_ATENDIMENTO,
                    'beneficiary_id' => (int) $r->id,
                    'codigo'         => Beneficiary::formatCodigo($r->codigo_seq),
                    'dias'           => (int) Carbon::parse($ref)->startOfDay()->diffInDays($hoje),
                    'nunca_atendido' => !$r->ultimo,
                ];
            })
            ->filter(fn ($x) => $x && $x['dias'] > self::DIAS_SEM_ATENDIMENTO)
            ->sortByDesc('dias')
            ->values();
    }

    /** Encaminhamentos sem retorno há mais de 30 dias (só o destino; nunca o detalhe digitado). */
    public function encaminhamentosSemRetorno(int $tenantId, ?int $beneficiaryId = null): Collection
    {
        $hoje = now()->startOfDay();

        return DB::table('attendance_referrals as r')
            ->join('beneficiaries as b', 'b.id', '=', 'r.beneficiary_id')
            ->where('r.tenant_id', $tenantId)
            ->where('b.tenant_id', $tenantId)
            ->whereNull('r.retorno_em')
            ->where('r.created_at', '<', $hoje->copy()->subDays(self::DIAS_SEM_RETORNO))
            ->when($beneficiaryId, fn ($q) => $q->where('b.id', $beneficiaryId))
            ->orderBy('r.created_at')
            ->get(['b.id as beneficiary_id', 'b.codigo_seq', 'r.id as referral_id', 'r.attendance_id', 'r.destino', 'r.created_at'])
            ->map(fn ($r) => [
                'tipo'           => self::SEM_RETORNO,
                'beneficiary_id' => (int) $r->beneficiary_id,
                'codigo'         => Beneficiary::formatCodigo($r->codigo_seq),
                'referral_id'    => (int) $r->referral_id,
                'attendance_id'  => (int) $r->attendance_id,
                'destino'        => (string) $r->destino,
                'destino_label'  => AtendimentoCatalogo::encaminhamentoLabel((string) $r->destino),
                'dias'           => (int) Carbon::parse($r->created_at)->startOfDay()->diffInDays($hoje),
            ])
            ->values();
    }

    /**
     * Criança ou adolescente com atendimento de PAEFI, abordagem ou
     * acolhimento nos últimos 180 dias e nenhum encaminhamento ao Conselho
     * Tutelar registrado nesse período (o caso pode até ter vindo do
     * Conselho — por isso o próximo passo é verificar).
     */
    public function violacaoSemConselho(int $tenantId, ?int $beneficiaryId = null): Collection
    {
        $hoje  = now()->startOfDay();
        $desde = $hoje->copy()->subDays(self::DIAS_JANELA_VIOLACAO)->toDateString();

        $casos = DB::table('attendances as a')
            ->join('beneficiaries as b', 'b.id', '=', 'a.beneficiary_id')
            ->where('a.tenant_id', $tenantId)
            ->where('b.tenant_id', $tenantId)
            ->whereIn('a.tipificacao_suas', self::TIPIFICACOES_VIOLACAO)
            ->where('a.date', '>=', $desde)
            ->whereNotNull('b.birth_date')
            ->when($beneficiaryId, fn ($q) => $q->where('b.id', $beneficiaryId))
            ->groupBy('b.id', 'b.codigo_seq', 'b.birth_date')
            ->select('b.id', 'b.codigo_seq', 'b.birth_date', DB::raw('MIN(a.date) as primeiro'), DB::raw('MAX(a.tipificacao_suas) as tipificacao'))
            ->get()
            ->filter(fn ($c) => in_array(self::faixaEtaria($c->birth_date), ['criança', 'adolescente'], true));

        if ($casos->isEmpty()) {
            return collect();
        }

        $comCt = DB::table('attendance_referrals as r')
            ->join('attendances as a', 'a.id', '=', 'r.attendance_id')
            ->where('r.tenant_id', $tenantId)
            ->where('r.destino', 'conselho_tutelar')
            ->whereIn('r.beneficiary_id', $casos->pluck('id')->all())
            ->where('a.date', '>=', $desde)
            ->distinct()
            ->pluck('r.beneficiary_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $casos->reject(fn ($c) => in_array((int) $c->id, $comCt, true))
            ->sortBy('primeiro')
            ->map(fn ($c) => [
                'tipo'              => self::VIOLACAO,
                'beneficiary_id'    => (int) $c->id,
                'codigo'            => Beneficiary::formatCodigo($c->codigo_seq),
                'faixa'             => self::faixaEtaria($c->birth_date),
                'tipificacao_label' => self::tipificacao($c->tipificacao),
                'dias'              => (int) Carbon::parse($c->primeiro)->startOfDay()->diffInDays($hoje),
            ])
            ->values();
    }

    /** Todos os alertas, do mais grave ao menos grave. */
    public function all(int $tenantId, ?int $beneficiaryId = null): array
    {
        return [
            self::VIOLACAO        => $this->violacaoSemConselho($tenantId, $beneficiaryId),
            self::SEM_RETORNO     => $this->encaminhamentosSemRetorno($tenantId, $beneficiaryId),
            self::SEM_ATENDIMENTO => $this->semAtendimento($tenantId, $beneficiaryId),
        ];
    }

    public static function titulo(string $tipo): string
    {
        return match ($tipo) {
            self::VIOLACAO        => 'Indício de violação de direitos sem Conselho Tutelar',
            self::SEM_RETORNO     => 'Encaminhamento sem retorno há mais de ' . self::DIAS_SEM_RETORNO . ' dias',
            self::SEM_ATENDIMENTO => 'Sem atendimento há mais de ' . self::DIAS_SEM_ATENDIMENTO . ' dias',
            default               => 'Alerta',
        };
    }

    /** "PAEFI – Proteção e Atendimento..." → "PAEFI". */
    public static function curta(string $label): string
    {
        return trim(explode(' – ', $label, 2)[0]);
    }

    /** Descrição curta do alerta de uma linha. */
    public static function descricao(array $row): string
    {
        return match ($row['tipo']) {
            self::VIOLACAO        => ucfirst($row['faixa']) . ' com atendimento de ' . self::curta($row['tipificacao_label']) . ' há ' . $row['dias'] . ' dias e nenhum encaminhamento ao Conselho Tutelar registrado.',
            self::SEM_RETORNO     => 'Encaminhado a ' . $row['destino_label'] . ' há ' . $row['dias'] . ' dias, sem retorno registrado.',
            self::SEM_ATENDIMENTO => $row['nunca_atendido']
                ? 'Cadastrado há ' . $row['dias'] . ' dias e nunca atendido.'
                : 'Último atendimento há ' . $row['dias'] . ' dias.',
            default => '',
        };
    }

    /** Próximo passo sugerido pela regra (não depende da IA). */
    public static function proximoPasso(array $row): string
    {
        return match ($row['tipo']) {
            self::VIOLACAO => 'Verificar se o Conselho Tutelar já acompanha o caso. Se não, comunicar o Conselho Tutelar (ECA, art. 13) e registrar o encaminhamento na evolução.',
            self::SEM_RETORNO => match ($row['destino']) {
                'cesta_basica' => 'Confirmar se a cesta foi entregue e registrar o retorno no encaminhamento.',
                'conselho_tutelar' => 'Pedir ao Conselho Tutelar a devolutiva das medidas aplicadas e registrar o retorno no encaminhamento.',
                default => 'Cobrar a contrarreferência do serviço (' . $row['destino_label'] . '), falando com o técnico de referência, e registrar o retorno no encaminhamento.',
            },
            self::SEM_ATENDIMENTO => $row['nunca_atendido']
                ? 'Fazer a acolhida ou o primeiro atendimento e registrar a evolução.'
                : 'Fazer busca ativa ou visita domiciliar. Se a pessoa saiu do serviço, atualizar o status do cadastro.',
            default => '',
        };
    }
}

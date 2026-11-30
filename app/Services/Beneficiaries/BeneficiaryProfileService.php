<?php

namespace App\Services\Beneficiaries;

use App\Http\Controllers\BeneficiaryController;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Perfil agregado dos beneficiários de uma organização, para os gráficos da tela
 * de Beneficiários: sexo, cor ou raça, faixa etária, escolaridade, bairros e
 * novos cadastros por mês. Só devolve contagens; nenhum dado pessoal sai daqui.
 *
 * Escopo opcional: um projeto (vínculo em project_people) e uma situação.
 */
class BeneficiaryProfileService
{
    public const RACE_OPTIONS = [
        'parda'    => 'Parda',
        'preta'    => 'Preta',
        'branca'   => 'Branca',
        'indigena' => 'Indígena',
        'amarela'  => 'Amarela',
    ];

    /** Rótulos curtos das faixas (as mesmas chaves do filtro da lista). */
    public const AGE_SHORT = [
        'infantil'    => '0–6',
        'crianca'     => '7–14',
        'adolescente' => '15–17',
        'jovem'       => '18–29',
        'adulto'      => '30–59',
        'idoso'       => '60+',
    ];

    public function build(int $tenantId, ?int $projectId = null, ?string $status = null): array
    {
        $base = fn () => $this->base($tenantId, $projectId, $status);

        $total = (int) $base()->count();
        if ($total === 0) {
            return ['total' => 0];
        }

        $gender = $this->counts($base(), 'gender');
        $sexo = [
            ['key' => 'feminino',  'label' => 'Feminino',            'value' => $gender['feminino'] ?? 0],
            ['key' => 'masculino', 'label' => 'Masculino',           'value' => $gender['masculino'] ?? 0],
            ['key' => null,        'label' => 'Não binário / outro', 'value' => ($gender['nao_binario'] ?? 0) + ($gender['outro'] ?? 0)],
            ['key' => null,        'label' => 'Não informado',       'value' => ($gender['prefiro_nao_informar'] ?? 0) + ($gender[''] ?? 0)],
        ];

        $race = $this->counts($base(), 'race_color');
        $cor = [];
        foreach (self::RACE_OPTIONS as $key => $label) {
            $cor[] = ['key' => $key, 'label' => $label, 'value' => $race[$key] ?? 0];
        }
        $cor[] = ['key' => null, 'label' => 'Não informado', 'value' => ($race['prefiro_nao_informar'] ?? 0) + ($race[''] ?? 0)];

        $edu = $this->counts($base(), 'education');
        $escolaridade = [];
        foreach (BeneficiaryController::EDUCATION_OPTIONS as $key => $label) {
            $escolaridade[] = ['key' => $key, 'label' => $label, 'value' => $edu[$key] ?? 0];
        }
        $escolaridade[] = ['key' => null, 'label' => 'Não informado', 'value' => $edu[''] ?? 0];

        $idade = $this->ages($base());

        $bairros = $base()
            ->whereNotNull('address_neighborhood')
            ->where('address_neighborhood', '!=', '')
            ->selectRaw('TRIM(address_neighborhood) as n, COUNT(*) as c')
            ->groupBy(DB::raw('TRIM(address_neighborhood)'))
            ->orderByDesc('c')
            ->orderBy('n')
            ->limit(5)
            ->get()
            ->map(fn ($r) => ['key' => $r->n, 'label' => $r->n, 'value' => (int) $r->c])
            ->all();

        $sum = fn (array $rows, array $keys) => array_sum(array_map(fn ($r) => in_array($r['key'], $keys, true) ? $r['value'] : 0, $rows));
        $pct = fn (int $v) => (int) round($v / $total * 100);

        return [
            'total'        => $total,
            'sexo'         => $sexo,
            'cor'          => $cor,
            'idade'        => $idade,
            'escolaridade' => $escolaridade,
            'bairros'      => $bairros,
            'meses'        => $this->months($base()),
            'destaques'    => [
                'mulheres'      => $pct($sum($sexo, ['feminino'])),
                'negras'        => $pct($sum($cor, ['preta', 'parda'])),
                'ate17'         => $pct($sum($idade, ['infantil', 'crianca', 'adolescente'])),
                'idade_sem_data' => $total - array_sum(array_column($idade, 'value')),
            ],
        ];
    }

    private function base(int $tenantId, ?int $projectId, ?string $status)
    {
        $q = DB::table('beneficiaries')->where('tenant_id', $tenantId);
        if ($status !== null && $status !== '') {
            $q->where('status', $status);
        }
        if ($projectId) {
            $q->whereIn('id', function ($sub) use ($projectId, $tenantId) {
                $sub->select('beneficiary_id')->from('project_people')
                    ->where('tenant_id', $tenantId)->where('project_id', $projectId)
                    ->whereNotNull('beneficiary_id');
            });
        }
        return $q;
    }

    /** @return array<string,int> chave '' = campo vazio */
    private function counts($q, string $col): array
    {
        $out = [];
        foreach ($q->selectRaw("COALESCE($col, '') as k, COUNT(*) as c")->groupBy(DB::raw("COALESCE($col, '')"))->get() as $r) {
            $out[(string) $r->k] = (int) $r->c;
        }
        return $out;
    }

    /** Faixas pela data de nascimento, com as mesmas fronteiras do filtro da lista. */
    private function ages($q): array
    {
        $cols = []; $bind = [];
        foreach (BeneficiaryController::AGE_BRACKETS as $key => [$min, $max]) {
            $cond = 'birth_date <= ?';
            $bind[] = now()->subYears($min)->toDateString();
            if ($max !== null) {
                $cond .= ' AND birth_date > ?';
                $bind[] = now()->subYears($max + 1)->toDateString();
            }
            $cols[] = "SUM(CASE WHEN birth_date IS NOT NULL AND $cond THEN 1 ELSE 0 END) as $key";
        }
        $row = $q->selectRaw(implode(', ', $cols), $bind)->first();

        $out = [];
        foreach (self::AGE_SHORT as $key => $label) {
            $out[] = ['key' => $key, 'label' => $label, 'value' => (int) ($row->$key ?? 0)];
        }
        return $out;
    }

    /** Novos cadastros nos últimos 12 meses, mês a mês (agrupado em PHP: funciona em MySQL e SQLite). */
    private function months($q): array
    {
        $start = now()->startOfMonth()->subMonths(11);
        $rows = $q->where('created_at', '>=', $start)->pluck('created_at');

        $out = [];
        $names = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        for ($i = 0; $i < 12; $i++) {
            $m = $start->copy()->addMonths($i);
            $out[$m->format('Y-m')] = ['label' => $names[$m->month - 1], 'value' => 0];
        }
        foreach ($rows as $created) {
            $k = Carbon::parse($created)->format('Y-m');
            if (isset($out[$k])) $out[$k]['value']++;
        }
        return array_values($out);
    }
}

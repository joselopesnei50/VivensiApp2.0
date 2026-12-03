<?php

namespace App\Services\Social;

use App\Models\Attendance;
use App\Models\Beneficiary;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\Tenant;
use App\Models\TransparencyPortal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * O que a IA e a arte sabem de uma organização nos posts automáticos:
 * perfil (nome, cidade, missão, projetos), números do mês (só totais,
 * nunca nomes) e a marca (cor, logo, @ do Instagram).
 */
class OrgSocialProfile
{
    private const AREAS = [
        'assistencia_social' => 'assistência social',
        'saude'              => 'saúde',
        'educacao'           => 'educação',
    ];
    private const CLOSED = ['cancelled', 'canceled', 'completed', 'concluded', 'finished', 'archived'];

    public static function name(Tenant $t): string
    {
        return trim((string) ($t->brand_name ?: $t->name)) ?: 'nossa organização';
    }

    /** Perfil para o texto da IA. */
    public static function profile(int $tenantId): array
    {
        $t = Tenant::withoutGlobalScopes()->findOrFail($tenantId);
        $portal = TransparencyPortal::forTenantUnscoped($tenantId)->first();
        return [
            'nome'      => self::name($t),
            'cidade'    => trim(implode('/', array_filter([$t->cidade, $t->estado]))),
            'area'      => self::AREAS[$t->area_atuacao_cebas] ?? null,
            'missao'    => self::clip($portal?->mission, 400),
            'visao'     => self::clip($portal?->vision, 250),
            'valores'   => self::clip($portal?->values, 250),
            'portal'    => $portal && $portal->is_published ? route('transparency.portal', $portal->slug) : null,
            'projetos'  => self::projects($tenantId)->map(fn ($p) => self::projectInfo($p))->all(),
        ];
    }

    public static function projects(int $tenantId)
    {
        return Project::forTenantUnscoped($tenantId)
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', self::CLOSED))
            ->orderByDesc('updated_at')->limit(6)->get();
    }

    public static function project(int $tenantId, int $projectId): ?array
    {
        $p = Project::forTenantUnscoped($tenantId)->find($projectId);
        return $p ? self::projectInfo($p) : null;
    }

    private static function projectInfo(Project $p): array
    {
        return array_filter([
            'id'        => $p->id,
            'nome'      => (string) $p->name,
            'descricao' => self::clip($p->description, 500),
            'objetivo'  => self::clip($p->general_objective, 300),
            'publico'   => self::clip($p->target_audience, 200),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Números de um mês fechado, para o post "resultados". Só totais.
     * Devolve null quando não há atendimento registrado no mês.
     */
    public static function numbers(int $tenantId, CarbonInterface $month): ?array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $att = Attendance::forTenantUnscoped($tenantId)->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
        $atendimentos = (clone $att)->count();
        if ($atendimentos < 1) {
            return null;
        }
        $pessoas = (clone $att)->whereNotNull('beneficiary_id')->distinct()->count('beneficiary_id');
        $novos = Beneficiary::forTenantUnscoped($tenantId)->whereBetween('created_at', [$from, $to])->count();
        $projetos = self::projects($tenantId)->count();

        $itens = [['valor' => $atendimentos, 'rotulo' => $atendimentos === 1 ? 'atendimento realizado' : 'atendimentos realizados']];
        if ($pessoas > 0) $itens[] = ['valor' => $pessoas, 'rotulo' => $pessoas === 1 ? 'pessoa atendida' : 'pessoas atendidas'];
        if ($novos > 0) $itens[] = ['valor' => $novos, 'rotulo' => $novos === 1 ? 'nova inscrição' : 'novas inscrições'];
        elseif ($projetos > 0) $itens[] = ['valor' => $projetos, 'rotulo' => $projetos === 1 ? 'projeto em andamento' : 'projetos em andamento'];

        return [
            'periodo' => SocialDates::monthName((int) $from->month) . ' de ' . $from->year,
            'mes'     => $from->format('Y-m'),
            'itens'   => array_map(fn ($i) => ['valor' => number_format($i['valor'], 0, ',', '.'), 'rotulo' => $i['rotulo']], array_slice($itens, 0, 3)),
        ];
    }

    /**
     * Marca para a arte: nome, cor, logo (bytes PNG/JPG/WEBP) e rodapé
     * (@ do Instagram, senão o nome).
     */
    public static function brand(int $tenantId, ?int $accountId = null): array
    {
        $t = Tenant::withoutGlobalScopes()->findOrFail($tenantId);
        $acc = SocialAccount::forTenantUnscoped($tenantId)->where('is_active', true)
            ->when($accountId, fn ($q) => $q->orderByRaw('id = ? desc', [$accountId]))
            ->orderBy('id')->first();
        $logo = null;
        if ($t->brand_logo && !Str::endsWith(strtolower($t->brand_logo), '.svg')) {
            try {
                $logo = Storage::disk('public')->get($t->brand_logo);
            } catch (\Throwable $e) {
                $logo = null; // sem logo, a arte sai só com o nome
            }
        }
        $color = preg_match('/^#[0-9a-f]{6}$/i', (string) $t->brand_color) ? $t->brand_color : '#0f766e';
        return [
            'nome'   => self::name($t),
            'cor'    => $color,
            'logo'   => $logo ?: null,
            'rodape' => $acc?->instagram_username ? '@' . ltrim($acc->instagram_username, '@') : self::name($t),
        ];
    }

    private static function clip($v, int $max): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $v)));
        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}

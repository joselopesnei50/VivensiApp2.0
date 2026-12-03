<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesSocialAutoPosts;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use App\Models\Tenant;
use App\Services\Social\OrgSocialAutoConfig;
use App\Services\Social\SocialArtService;
use App\Services\Social\SocialAutoPlanner;
use App\Support\TeamAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Painel do cliente: posts automáticos de Instagram/Facebook da organização.
 * Mesma tela e mesmas ações do Super Admin, com a configuração da própria
 * organização, a marca dela nas artes e o limite de 3 posts por semana.
 * Usam o gestor (administrador) e a coordenação.
 */
class SocialAutoOrgController extends Controller
{
    use HandlesSocialAutoPosts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            Gate::authorize('access-social-auto');
            abort_unless(auth()->user()->tenant_id, 403, 'Seu usuário não está ligado a uma organização.');
            return $next($request);
        });
    }

    protected function autoConfig(): array
    {
        return OrgSocialAutoConfig::get((int) auth()->user()->tenant_id);
    }

    protected function autoRoutes(): string
    {
        return 'social.auto';
    }

    protected function autoStyles(): array
    {
        return SocialArtService::BRAND_STYLES;
    }

    protected function versionsLeft(ScheduledPost $p): ?int
    {
        return max(0, OrgSocialAutoConfig::MAX_VERSIONS - (int) ($p->ai_meta['versions'] ?? 1));
    }

    protected function emptyPlanMessage(): string
    {
        $tenantId = (int) auth()->user()->tenant_id;
        return OrgSocialAutoConfig::remainingThisWeek($tenantId) < 1
            ? 'Sua organização já usou os ' . OrgSocialAutoConfig::WEEKLY_LIMIT . ' posts desta semana. Na segunda-feira o limite renova.'
            : 'A pauta dos próximos dias já está completa.';
    }

    public function index(SocialAutoPlanner $planner)
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $tenant = Tenant::withoutGlobalScopes()->find($tenantId);
        $used = OrgSocialAutoConfig::usedThisWeek($tenantId);
        return view('social.auto.index', $this->autoPageData($planner) + [
            'org'       => true,
            'weekUsed'  => min($used, OrgSocialAutoConfig::WEEKLY_LIMIT),
            'weekLimit' => OrgSocialAutoConfig::WEEKLY_LIMIT,
            'weekLeft'  => max(0, OrgSocialAutoConfig::WEEKLY_LIMIT - $used),
            'brand'     => ['logo' => (bool) $tenant?->brand_logo, 'cor' => $tenant?->brand_color ?: null],
            'canBrand'  => TeamAccess::canSee(route('settings.branding')),
        ]);
    }

    public function saveConfig(Request $request)
    {
        $data = $request->validate([
            'dates'        => 'nullable|boolean',
            'numbers'      => 'nullable|boolean',
            'platform'     => 'required|in:both,instagram,facebook',
            'horizon'      => 'required|integer|min:2|max:14',
            'account_id'   => 'nullable|integer',
            'slots'        => 'nullable|array|max:' . OrgSocialAutoConfig::MAX_SLOTS,
            'slots.*.dow'  => 'nullable|integer|between:0,6',
            'slots.*.time' => 'nullable|date_format:H:i',
            'slots.*.type' => 'nullable|in:' . implode(',', OrgSocialAutoConfig::SLOT_TYPES),
            'visual'       => 'nullable|in:' . implode(',', OrgSocialAutoConfig::VISUALS),
        ], [
            'slots.max' => 'Escolha no máximo ' . OrgSocialAutoConfig::MAX_SLOTS . ' horários por semana.',
        ], [
            'horizon' => 'antecedência', 'platform' => 'onde publicar', 'slots.*.time' => 'horário',
        ]);

        $tenantId = (int) auth()->user()->tenant_id;
        $accountId = $data['account_id'] ?? null;
        if ($accountId && !SocialAccount::forTenantUnscoped($tenantId)->whereKey($accountId)->exists()) {
            $accountId = null;
        }
        $cfg = OrgSocialAutoConfig::get($tenantId);
        OrgSocialAutoConfig::save($tenantId, [
            'dates'      => (bool) ($data['dates'] ?? false),
            'numbers'    => (bool) ($data['numbers'] ?? false),
            'platform'   => $data['platform'],
            'horizon'    => (int) $data['horizon'],
            'account_id' => $accountId,
            'slots'      => OrgSocialAutoConfig::cleanSlots($data['slots'] ?? []),
            'visual'     => $data['visual'] ?? 'marca',
            'user_id'    => $cfg['user_id'] ?: (int) auth()->id(),
        ]);
        return back()->with('success', 'Configuração salva.');
    }

    /** Botão Ligar/Desligar (o resto da configuração continua como está). */
    public function toggle(Request $request)
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $on = $request->boolean('enabled');
        $cfg = OrgSocialAutoConfig::get($tenantId);
        OrgSocialAutoConfig::save($tenantId, [
            'enabled' => $on,
            'user_id' => $on ? (int) auth()->id() : $cfg['user_id'],
        ]);
        return back()->with('success', $on
            ? 'Posts automáticos ligados. Clique em "Gerar pauta agora" para criar os primeiros, ou espere a pauta de amanhã cedo.'
            : 'Posts automáticos desligados. Os posts já aprovados continuam agendados.');
    }

    public function createOne(Request $request, SocialAutoPlanner $planner)
    {
        $data = $request->validate([
            'type'         => 'required|in:carrossel,dica,frase,data,numeros',
            'tema'         => 'nullable|string|max:140',
            'scheduled_at' => 'required|date|after:now',
            'visual'       => 'nullable|in:' . implode(',', array_keys(SocialArtService::BRAND_STYLES)),
        ], [], ['type' => 'tipo', 'tema' => 'assunto', 'scheduled_at' => 'data e hora']);

        $tenantId = (int) auth()->user()->tenant_id;
        $cfg = OrgSocialAutoConfig::get($tenantId);
        if (empty($cfg['user_id'])) {
            $cfg = OrgSocialAutoConfig::save($tenantId, ['user_id' => (int) auth()->id()]);
        }
        try {
            $planner->createOne($data['type'], Carbon::parse($data['scheduled_at']), $data['tema'] ?? null, $data['visual'] ?? null, $cfg);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Post em geração. Em 1 a 3 minutos ele aparece aqui para aprovar.');
    }
}

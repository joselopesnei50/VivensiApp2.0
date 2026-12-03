<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\HandlesSocialAutoPosts;
use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Services\Social\SocialArtService;
use App\Services\Social\SocialAutoConfig;
use App\Services\Social\SocialAutoPlanner;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Super Admin: posts automáticos de Instagram/Facebook da Vivensi.
 * Pauta (dias, horários e tipos), geração com IA, aprovação e agenda.
 * A publicação continua sendo feita pelo posts:publish, só depois de aprovado.
 */
class SocialAutoController extends Controller
{
    use HandlesSocialAutoPosts;

    protected function autoConfig(): array
    {
        return SocialAutoConfig::get();
    }

    protected function autoRoutes(): string
    {
        return 'admin.social-auto';
    }

    protected function autoStyles(): array
    {
        return array_map(fn ($st) => $st['label'], SocialArtService::STYLES);
    }

    public function index(SocialAutoPlanner $planner)
    {
        return view('admin.social-auto.index', $this->autoPageData($planner));
    }

    public function saveConfig(Request $request)
    {
        $data = $request->validate([
            'dates'        => 'nullable|boolean',
            'blog'         => 'nullable|boolean',
            'platform'     => 'required|in:both,instagram,facebook',
            'horizon'      => 'required|integer|min:2|max:21',
            'account_id'   => 'nullable|integer',
            'slots'        => 'nullable|array|max:' . SocialAutoConfig::MAX_SLOTS,
            'slots.*.dow'  => 'nullable|integer|between:0,6',
            'slots.*.time' => 'nullable|date_format:H:i',
            'slots.*.type' => 'nullable|in:carrossel,dica,frase',
            'visual'       => 'nullable|in:' . implode(',', SocialAutoConfig::VISUALS),
        ], [], [
            'horizon' => 'antecedência', 'platform' => 'onde publicar', 'slots.*.time' => 'horário',
        ]);

        $user = auth()->user();
        if (!$user->tenant_id) {
            return back()->with('error', 'Seu usuário não está ligado a uma organização; não é possível usar as contas Meta.');
        }
        $accountId = $data['account_id'] ?? null;
        if ($accountId && !SocialAccount::forTenantUnscoped($user->tenant_id)->whereKey($accountId)->exists()) {
            $accountId = null;
        }

        SocialAutoConfig::save([
            'dates'      => (bool) ($data['dates'] ?? false),
            'blog'       => (bool) ($data['blog'] ?? false),
            'platform'   => $data['platform'],
            'horizon'    => (int) $data['horizon'],
            'account_id' => $accountId,
            'slots'      => SocialAutoConfig::cleanSlots($data['slots'] ?? []),
            'visual'     => $data['visual'] ?? 'azul',
            'tenant_id'  => (int) $user->tenant_id,
            'user_id'    => (int) $user->id,
        ]);

        return back()->with('success', 'Configuração salva.');
    }

    /** Botão Ligar/Desligar (o resto da configuração continua como está). */
    public function toggle(Request $request)
    {
        $on = $request->boolean('enabled');
        $user = auth()->user();
        if ($on && !$user->tenant_id) {
            return back()->with('error', 'Seu usuário não está ligado a uma organização; não é possível usar as contas Meta.');
        }
        $cfg = SocialAutoConfig::get();
        SocialAutoConfig::save([
            'enabled'   => $on,
            'tenant_id' => $cfg['tenant_id'] ?: (int) $user->tenant_id,
            'user_id'   => $cfg['user_id'] ?: (int) $user->id,
        ]);
        return back()->with('success', $on
            ? 'Posts automáticos ligados. Clique em "Gerar pauta agora" para criar os primeiros, ou espere a pauta de amanhã às 6h40.'
            : 'Posts automáticos desligados. Os posts já aprovados continuam agendados.');
    }

    public function createOne(Request $request, SocialAutoPlanner $planner)
    {
        $data = $request->validate([
            'type'         => 'required|in:carrossel,dica,frase,data',
            'tema'         => 'nullable|string|max:140',
            'scheduled_at' => 'required|date|after:now',
            'visual'       => 'nullable|in:' . implode(',', SocialAutoConfig::VISUALS),
        ], [], ['type' => 'tipo', 'tema' => 'assunto', 'scheduled_at' => 'data e hora']);

        $cfg = SocialAutoConfig::get();
        if (empty($cfg['tenant_id']) || empty($cfg['user_id'])) {
            if (!auth()->user()->tenant_id) {
                return back()->with('error', 'Seu usuário não está ligado a uma organização; não é possível usar as contas Meta.');
            }
            SocialAutoConfig::save(['tenant_id' => (int) auth()->user()->tenant_id, 'user_id' => (int) auth()->id()]);
        }
        try {
            $planner->createOne($data['type'], Carbon::parse($data['scheduled_at']), $data['tema'] ?? null, $data['visual'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Post em geração. Em 1 a 3 minutos ele aparece aqui para aprovar.');
    }
}

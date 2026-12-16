<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesSocialAutoPosts;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use App\Models\SocialPhoto;
use App\Models\Tenant;
use App\Services\Social\OrgSocialAutoConfig;
use App\Services\Social\SocialArtService;
use App\Services\Social\SocialArtStore;
use App\Services\Social\SocialAutoPlanner;
use App\Services\Social\SocialPhotoLibrary;
use App\Support\TeamAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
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

    public function index(SocialAutoPlanner $planner, SocialPhotoLibrary $library)
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $tenant = Tenant::withoutGlobalScopes()->find($tenantId);
        $used = OrgSocialAutoConfig::usedThisWeek($tenantId);
        $photos = array_map(fn ($ph) => $ph + ['url' => $this->photoUrl($ph)], $library->all($tenantId, OrgSocialAutoConfig::get($tenantId)));
        return view('social.auto.index', $this->autoPageData($planner) + [
            'photos'    => $photos,
            'photoMax'  => SocialPhotoLibrary::MAX_PHOTOS,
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
            'type'         => 'required|in:carrossel,dica,frase,data,numeros,bastidores',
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

    // ------------------------------------------------------------------ banco de fotos

    /** Envia fotos ao banco (até 10 por vez), com a confirmação de autorização de imagem. */
    public function photoUpload(Request $request, SocialPhotoLibrary $library)
    {
        $request->validate([
            'fotos'   => 'required|array|min:1|max:10',
            'fotos.*' => 'file|max:10240|mimes:jpg,jpeg,png,webp',
            'consent' => 'accepted',
        ], [
            'consent.accepted' => 'Confirme que a organização tem autorização de uso de imagem das pessoas que aparecem nas fotos.',
            'fotos.max'        => 'Envie no máximo 10 fotos por vez.',
            'fotos.*.max'      => 'Cada foto pode ter no máximo 10 MB.',
            'fotos.*.mimes'    => 'Envie fotos em JPG, PNG ou WEBP.',
        ], ['fotos' => 'fotos', 'fotos.*' => 'foto']);

        $tenantId = (int) auth()->user()->tenant_id;
        $ok = 0; $errors = [];
        foreach ((array) $request->file('fotos') as $file) {
            try {
                $library->store($file, $tenantId, (int) auth()->id());
                $ok++;
            } catch (RuntimeException $e) {
                $errors[] = $file->getClientOriginalName() . ': ' . $e->getMessage();
            }
        }
        $back = redirect(route('social.auto.index') . '#fotos');
        if ($errors) {
            return $back->with('error', ($ok ? "{$ok} foto(s) enviada(s). " : '') . 'Não entraram: ' . implode(' · ', array_slice($errors, 0, 4)));
        }
        return $back->with('success', $ok === 1 ? 'Foto enviada ao banco.' : "{$ok} fotos enviadas ao banco.");
    }

    /** Mostra uma foto do banco (miniatura com ?t=1). Arquivo privado, só da própria organização. */
    public function photoShow(Request $request, int $photo)
    {
        $p = SocialPhoto::forCurrentTenant()->findOrFail($photo);
        $path = $request->boolean('t') ? SocialPhotoLibrary::thumbPath($p->path) : $p->path;
        $disk = Storage::disk('local');
        if (!$disk->exists($path)) {
            abort_unless($disk->exists($p->path), 404);
            $path = $p->path;
        }
        return response()->file($disk->path($path), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function photoDelete(int $photo, SocialPhotoLibrary $library)
    {
        $p = SocialPhoto::forCurrentTenant()->findOrFail($photo);
        $library->delete($p);
        return redirect(route('social.auto.index') . '#fotos')->with('success', 'Foto apagada do banco. Posts já criados com ela continuam com a arte pronta.');
    }

    /** Liga/desliga o uso das fotos da linha do tempo dos projetos nas artes. */
    public function projectPhotos(Request $request)
    {
        $on = $request->boolean('project_photos');
        if ($on) {
            $request->validate(['consent' => 'accepted'], [
                'consent.accepted' => 'Para usar as fotos dos projetos, confirme que a organização tem autorização de uso de imagem das pessoas que aparecem nelas.',
            ]);
        }
        OrgSocialAutoConfig::save((int) auth()->user()->tenant_id, ['project_photos' => $on]);
        return redirect(route('social.auto.index') . '#fotos')->with('success', $on
            ? 'As fotos dos projetos também podem entrar nas artes.'
            : 'As fotos dos projetos não entram mais nas artes novas.');
    }

    /** Troca a foto da arte (outra do banco ou a escolhida), sem chamar a IA. */
    public function changePhoto(Request $request, int $post, SocialArtStore $store, SocialPhotoLibrary $library)
    {
        $p = $this->findAuto($post);
        abort_unless($p->status === 'pending_approval', 422, 'Só dá para trocar a foto de post aguardando aprovação.');
        $key = $request->validate(['photo' => ['required', 'string', 'regex:/^((up|pj):\d{1,12}|outra)$/']])['photo'];
        $meta = (array) $p->ai_meta;
        $type = (string) ($meta['type'] ?? '');
        $visual = (string) ($meta['visual'] ?? 'marca');
        if (empty($meta['art']) || SocialArtService::photosNeeded($type, $visual) < 1) {
            return back()->with('error', 'Esta arte não usa foto. Troque o visual para "' . SocialArtService::BRAND_STYLES['foto'] . '" primeiro.');
        }
        $tenantId = (int) $p->tenant_id;
        $cfg = OrgSocialAutoConfig::get($tenantId);
        $current = array_values((array) ($meta['photos'] ?? []));
        if ($key === 'outra') {
            $projectId = !empty($meta['project_id']) ? (int) $meta['project_id'] : null;
            $key = collect($library->pick($tenantId, $cfg, count($current) + 1, $projectId, $current))
                ->first(fn ($k) => !in_array($k, $current, true));
            if (!$key) {
                return back()->with('error', 'Não há outra foto no banco. Envie mais fotos em "Banco de fotos".');
            }
        } elseif ($library->bytes($tenantId, $key, $cfg) === null) {
            return back()->with('error', 'Essa foto não está mais no banco de fotos.');
        }
        try {
            $saved = $store->store($p, $type, $meta['art'], $visual, [$key]);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        $upd = [
            'media_items' => $saved['items'],
            'media_url'   => $saved['items'][0]['url'],
            'ai_meta'     => array_merge($meta, ['files' => $saved['files'], 'photos' => $saved['photos'], 'visual' => $saved['visual']]),
        ];
        $caption = $request->input('caption');
        if (is_string($caption) && trim($caption) !== '' && mb_strlen($caption) <= 2200) {
            $upd['caption'] = str_replace("\r\n", "\n", $caption);
        }
        $p->update($upd);
        return redirect(route('social.auto.index') . '#post-' . $p->id)->with('success', 'Foto trocada.');
    }

    private function photoUrl(array $ph): string
    {
        if ($ph['source'] === 'upload') {
            return route('social.auto.photos.show', ['photo' => $ph['id'], 't' => 1]);
        }
        return url(Storage::disk('public')->url($ph['public_path']));
    }
}

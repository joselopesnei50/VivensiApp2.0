<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateAutoSocialPostJob;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use App\Services\Social\SocialArtService;
use App\Services\Social\SocialAutoConfig;
use App\Services\Social\SocialAutoPlanner;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Super Admin: posts automáticos de Instagram/Facebook da Vivensi.
 * Pauta (dias, horários e tipos), geração com IA, aprovação e agenda.
 * A publicação continua sendo feita pelo posts:publish, só depois de aprovado.
 */
class SocialAutoController extends Controller
{
    public function index(SocialAutoPlanner $planner)
    {
        $cfg = SocialAutoConfig::get();
        $tenantId = (int) ($cfg['tenant_id'] ?: auth()->user()->tenant_id);

        // não espera o agendador: post parado há mais de 15 min já aparece com "Tentar de novo"
        \Illuminate\Support\Facades\Artisan::call('ia:destravar');

        $accounts = SocialAccount::forTenantUnscoped($tenantId)->where('is_active', true)->orderBy('id')->get();
        $base = fn () => ScheduledPost::forTenantUnscoped($tenantId)->where('origin', SocialAutoPlanner::ORIGIN);

        $pending = $base()->whereIn('status', ['generating', 'pending_approval', 'gen_error'])->orderBy('scheduled_at')->get();
        $approved = $base()->where('status', 'scheduled')->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->limit(12)->get();
        $recent = $base()->whereIn('status', ['published', 'failed'])->orderByDesc('scheduled_at')->limit(6)->get();

        $upcoming = [];
        try {
            $taken = $base()->where('scheduled_at', '>=', now()->startOfDay())->get(['ai_meta'])
                ->map(fn ($p) => $p->ai_meta['slot'] ?? null)->filter()->all();
            foreach (array_slice($planner->upcomingSlots($cfg, now()), 0, 10, true) as $key => $slot) {
                $upcoming[] = $slot + ['key' => $key, 'taken' => in_array($key, $taken, true)];
            }
        } catch (\Throwable $e) {
            // configuração ainda não salva: a lista fica vazia
        }

        return view('admin.social-auto.index', [
            'cfg'        => $cfg,
            'accounts'   => $accounts,
            'pending'    => $pending,
            'approved'   => $approved,
            'recent'     => $recent,
            'upcoming'   => $upcoming,
            'types'      => SocialArtService::TYPES,
            'days'       => SocialAutoConfig::DAYS,
            'generating' => $pending->where('status', 'generating')->count(),
        ]);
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

    public function planNow(SocialAutoPlanner $planner)
    {
        if (empty(SocialAutoConfig::get()['enabled'])) {
            return back()->with('error', 'Os posts automáticos estão desligados. Clique em "Ligar posts automáticos" no topo da página e depois em "Gerar pauta agora".');
        }
        try {
            $n = $planner->plan();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', $n
            ? "{$n} post(s) em geração. Em 1 a 3 minutos cada um aparece aqui para aprovar."
            : 'A pauta dos próximos dias já está completa.');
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

    public function approve(Request $request, int $post)
    {
        $p = $this->find($post);
        abort_unless($p->status === 'pending_approval', 422, 'Este post não está aguardando aprovação.');
        $data = $request->validate([
            'caption'      => 'required|string|max:2200',
            'scheduled_at' => 'required|date|after:+2 minutes',
        ], [], ['caption' => 'legenda', 'scheduled_at' => 'data e hora']);

        if (substr_count($data['caption'], '#') > 30) {
            return back()->with('error', 'O Instagram aceita no máximo 30 hashtags.');
        }
        $p->update([
            'caption'      => str_replace("\r\n", "\n", $data['caption']),
            'scheduled_at' => Carbon::parse($data['scheduled_at']),
            'status'       => 'scheduled',
            'approved_by'  => auth()->id(),
            'approved_at'  => now(),
        ]);
        return back()->with('success', 'Aprovado! Será publicado em ' . $p->scheduled_at->format('d/m \à\s H:i') . '.');
    }

    public function regenerate(int $post)
    {
        $p = $this->find($post);
        abort_unless(in_array($p->status, ['pending_approval', 'gen_error'], true), 422, 'Só dá para gerar outra versão de post que ainda não foi aprovado.');
        $p->update(['status' => 'generating', 'error_message' => null]);
        try {
            GenerateAutoSocialPostJob::dispatch($p->id);
        } catch (\Throwable $e) {
            // fila síncrona (ou falha ao enfileirar): mostra o motivo em vez de uma página de erro
            $p->refresh();
            if ($p->status === 'generating') {
                $p->update(['status' => 'gen_error', 'error_message' => mb_substr('Não foi possível gerar o post: ' . $e->getMessage(), 0, 1000)]);
            }
            return back()->with('error', 'Não deu para gerar outra versão: ' . $e->getMessage());
        }
        return back()->with('success', 'Gerando outra versão. Em 1 a 3 minutos ela aparece aqui.');
    }

    /** Redesenha a arte em outro visual, sem chamar a IA (texto igual). */
    public function restyle(Request $request, int $post, \App\Services\Social\SocialArtStore $store)
    {
        $p = $this->find($post);
        abort_unless($p->status === 'pending_approval', 422, 'Só dá para trocar o visual de post aguardando aprovação.');
        $visual = $request->validate(['visual' => 'required|in:' . implode(',', array_keys(SocialArtService::STYLES))])['visual'];
        $meta = (array) $p->ai_meta;
        if (empty($meta['art'])) {
            return back()->with('error', 'Este post não tem os textos da arte guardados; use "Gerar outra versão".');
        }
        ['files' => $files, 'items' => $items] = $store->store($p, (string) $meta['type'], $meta['art'], $visual);
        $upd = [
            'media_items' => $items,
            'media_url'   => $items[0]['url'],
            'ai_meta'     => array_merge($meta, ['visual' => $visual, 'files' => $files]),
        ];
        // o botão fica no formulário de aprovação: guarda a legenda que estava sendo editada
        $caption = $request->input('caption');
        if (is_string($caption) && trim($caption) !== '' && mb_strlen($caption) <= 2200) {
            $upd['caption'] = str_replace("\r\n", "\n", $caption);
        }
        $p->update($upd);
        return redirect(route('admin.social-auto.index') . '#post-' . $p->id)
            ->with('success', 'Visual trocado para "' . SocialArtService::STYLES[$visual]['label'] . '".');
    }

    /** Volta um post aprovado (ainda não publicado) para a aprovação. */
    public function unapprove(int $post)
    {
        $p = $this->find($post);
        abort_unless($p->status === 'scheduled', 422, 'Este post não está agendado.');
        $p->update(['status' => 'pending_approval', 'approved_by' => null, 'approved_at' => null]);
        return back()->with('success', 'O post voltou para a aprovação e não será publicado até ser aprovado de novo.');
    }

    /** Post automático que falhou ao publicar: agenda de novo para daqui a pouco. */
    public function republish(int $post)
    {
        $p = $this->find($post);
        abort_unless($p->status === 'failed', 422, 'Só dá para tentar de novo um post que falhou.');
        $p->update(['status' => 'scheduled', 'scheduled_at' => now()->addMinute(), 'error_message' => null]);
        $done = array_filter([$p->facebook_post_id ? 'Facebook' : null, $p->instagram_post_id ? 'Instagram' : null]);
        return back()->with('success', 'Vai tentar publicar de novo em até 5 minutos.'
            . ($done ? ' Já saiu no ' . implode(' e ', $done) . ', que não recebe o post de novo.' : ''));
    }

    public function discard(int $post)
    {
        $p = $this->find($post);
        abort_if($p->status === 'published', 422, 'Post já publicado não pode ser descartado aqui.');
        $disk = Storage::disk('public');
        foreach ((array) ($p->ai_meta['files'] ?? []) as $f) {
            if (is_string($f) && str_contains($f, '/social-auto/')) $disk->delete($f);
        }
        // fica registrado como descartado para o horário não ser preenchido de novo
        $p->update(['status' => 'discarded', 'media_items' => null, 'media_url' => null]);
        return back()->with('success', 'Post descartado. A pauta não repõe este horário sozinha; use "Gerar um post" se quiser outro.');
    }

    private function find(int $id): ScheduledPost
    {
        $tenantId = (int) (SocialAutoConfig::get()['tenant_id'] ?: auth()->user()->tenant_id);
        return ScheduledPost::forTenantUnscoped($tenantId)->where('origin', SocialAutoPlanner::ORIGIN)->findOrFail($id);
    }
}

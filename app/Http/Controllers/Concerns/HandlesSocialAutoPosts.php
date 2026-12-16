<?php

namespace App\Http\Controllers\Concerns;

use App\Jobs\GenerateAutoSocialPostJob;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use App\Services\Social\SocialArtService;
use App\Services\Social\SocialArtStore;
use App\Services\Social\SocialAutoConfig;
use App\Services\Social\SocialAutoPlanner;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Ações dos posts automáticos que são iguais no Super Admin (Vivensi) e no
 * painel do cliente (organização): tela, gerar pauta, aprovar, nova versão,
 * trocar visual, desfazer, tentar publicar de novo e descartar.
 *
 * Quem usa informa a configuração, o prefixo das rotas e as regras próprias.
 */
trait HandlesSocialAutoPosts
{
    /** Configuração em uso (com tenant_id e, para organização, scope = org). */
    abstract protected function autoConfig(): array;

    /** Prefixo dos nomes de rota: "admin.social-auto" ou "social.auto". */
    abstract protected function autoRoutes(): string;

    /** Visuais que a arte aceita nesta tela (chave => rótulo). */
    abstract protected function autoStyles(): array;

    /** Quantas versões novas ainda dá para gerar deste post (null = sem limite). */
    protected function versionsLeft(ScheduledPost $p): ?int
    {
        return null;
    }

    /** Dados comuns da tela. */
    protected function autoPageData(SocialAutoPlanner $planner): array
    {
        $cfg = $this->autoConfig();
        $tenantId = (int) ($cfg['tenant_id'] ?: auth()->user()->tenant_id);

        // não espera o agendador: post parado há mais de 15 min já aparece com "Tentar de novo"
        Artisan::call('ia:destravar');

        $accounts = SocialAccount::forTenantUnscoped($tenantId)->where('is_active', true)->orderBy('id')->get();
        $base = fn () => $this->autoQuery($tenantId);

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

        return [
            'cfg'        => $cfg,
            'accounts'   => $accounts,
            'pending'    => $pending,
            'approved'   => $approved,
            'recent'     => $recent,
            'upcoming'   => $upcoming,
            'types'      => SocialArtService::TYPES,
            'days'       => SocialAutoConfig::DAYS,
            'generating' => $pending->where('status', 'generating')->count(),
            'r'          => $this->autoRoutes(),
            'styles'     => $this->autoStyles(),
            'versionsLeft' => fn (ScheduledPost $p) => $this->versionsLeft($p),
        ];
    }

    /** Posts automáticos desta tela (a da organização só vê os dela). */
    protected function autoQuery(int $tenantId)
    {
        $q = ScheduledPost::forTenantUnscoped($tenantId)->where('origin', SocialAutoPlanner::ORIGIN);
        $scope = $this->autoConfig()['scope'] ?? null;
        // a tela da Vivensi não mostra posts de organização do mesmo tenant, e vice-versa
        return $scope ? $q->where('ai_meta->scope', $scope) : $q->whereNull('ai_meta->scope');
    }

    public function planNow(SocialAutoPlanner $planner)
    {
        $cfg = $this->autoConfig();
        if (empty($cfg['enabled'])) {
            return back()->with('error', 'Os posts automáticos estão desligados. Clique em "Ligar posts automáticos" no topo da página e depois em "Gerar pauta agora".');
        }
        try {
            $n = $planner->plan(null, $cfg);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', $n
            ? "{$n} post(s) em geração. Em 1 a 3 minutos cada um aparece aqui para aprovar."
            : $this->emptyPlanMessage());
    }

    protected function emptyPlanMessage(): string
    {
        return 'A pauta dos próximos dias já está completa.';
    }

    public function approve(Request $request, int $post)
    {
        $p = $this->findAuto($post);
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
        $p = $this->findAuto($post);
        abort_unless(in_array($p->status, ['pending_approval', 'gen_error'], true), 422, 'Só dá para gerar outra versão de post que ainda não foi aprovado.');
        $left = $this->versionsLeft($p);
        if ($left !== null && $left < 1) {
            return back()->with('error', 'Este post já teve todas as versões permitidas. Edite a legenda, troque o visual ou descarte e gere outro.');
        }
        $meta = (array) $p->ai_meta;
        $meta['versions'] = (int) ($meta['versions'] ?? 1) + 1;
        $p->update(['status' => 'generating', 'error_message' => null, 'ai_meta' => $meta]);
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
    public function restyle(Request $request, int $post, SocialArtStore $store)
    {
        $p = $this->findAuto($post);
        abort_unless($p->status === 'pending_approval', 422, 'Só dá para trocar o visual de post aguardando aprovação.');
        $styles = $this->autoStyles();
        $visual = $request->validate(['visual' => 'required|in:' . implode(',', array_keys($styles))])['visual'];
        $meta = (array) $p->ai_meta;
        if (empty($meta['art'])) {
            return back()->with('error', 'Este post não tem os textos da arte guardados; use "Gerar outra versão".');
        }
        try {
            $saved = $store->store($p, (string) $meta['type'], $meta['art'], $visual);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        $upd = [
            'media_items' => $saved['items'],
            'media_url'   => $saved['items'][0]['url'],
            'ai_meta'     => array_merge($meta, ['visual' => $saved['visual'], 'files' => $saved['files'], 'photos' => $saved['photos']]),
        ];
        // o botão fica no formulário de aprovação: guarda a legenda que estava sendo editada
        $caption = $request->input('caption');
        if (is_string($caption) && trim($caption) !== '' && mb_strlen($caption) <= 2200) {
            $upd['caption'] = str_replace("\r\n", "\n", $caption);
        }
        $p->update($upd);
        $msg = $saved['visual'] === $visual
            ? 'Visual trocado para "' . $styles[$visual] . '".'
            : 'O banco de fotos está vazio, então a arte saiu no visual "' . ($styles[$saved['visual']] ?? $saved['visual']) . '". Envie fotos em "Banco de fotos" para usar o visual com foto.';
        return redirect(route($this->autoRoutes() . '.index') . '#post-' . $p->id)
            ->with($saved['visual'] === $visual ? 'success' : 'error', $msg);
    }

    /** Volta um post aprovado (ainda não publicado) para a aprovação. */
    public function unapprove(int $post)
    {
        $p = $this->findAuto($post);
        abort_unless($p->status === 'scheduled', 422, 'Este post não está agendado.');
        $p->update(['status' => 'pending_approval', 'approved_by' => null, 'approved_at' => null]);
        return back()->with('success', 'O post voltou para a aprovação e não será publicado até ser aprovado de novo.');
    }

    /** Post automático que falhou ao publicar: agenda de novo para daqui a pouco. */
    public function republish(int $post)
    {
        $p = $this->findAuto($post);
        abort_unless($p->status === 'failed', 422, 'Só dá para tentar de novo um post que falhou.');
        $p->update(['status' => 'scheduled', 'scheduled_at' => now()->addMinute(), 'error_message' => null]);
        $done = array_filter([$p->facebook_post_id ? 'Facebook' : null, $p->instagram_post_id ? 'Instagram' : null]);
        return back()->with('success', 'Vai tentar publicar de novo em até 5 minutos.'
            . ($done ? ' Já saiu no ' . implode(' e ', $done) . ', que não recebe o post de novo.' : ''));
    }

    public function discard(int $post)
    {
        $p = $this->findAuto($post);
        abort_if($p->status === 'published', 422, 'Post já publicado não pode ser descartado aqui.');
        $disk = Storage::disk('public');
        foreach ((array) ($p->ai_meta['files'] ?? []) as $f) {
            if (is_string($f) && str_contains($f, '/social-auto/')) $disk->delete($f);
        }
        // fica registrado como descartado para o horário não ser preenchido de novo
        $p->update(['status' => 'discarded', 'media_items' => null, 'media_url' => null]);
        return back()->with('success', 'Post descartado. A pauta não repõe este horário sozinha; use "Gerar um post" se quiser outro.');
    }

    protected function findAuto(int $id): ScheduledPost
    {
        $tenantId = (int) ($this->autoConfig()['tenant_id'] ?: auth()->user()->tenant_id);
        return $this->autoQuery($tenantId)->findOrFail($id);
    }
}

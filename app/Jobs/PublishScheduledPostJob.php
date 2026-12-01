<?php

namespace App\Jobs;

use App\Models\ScheduledPost;
use App\Services\MetaSocialPublisherService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PublishScheduledPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // 1 tentativa: repetir uma publicação pela metade pode duplicar o post.
    // Quem repete é a pessoa (botão "Tentar de novo"), e o publisher pula a
    // rede que já recebeu o post.
    public int $tries   = 1;
    public int $timeout = 280;

    public function __construct(public readonly int $postId)
    {
        // Fila "ai": trabalhadores fixos (supervisor + Horizon) com limite de
        // 300 s. Carrossel no Facebook + Instagram passa de 60 s, e na
        // "default" o Horizon mata tarefa longa ao reduzir trabalhadores.
        $this->onQueue('ai');
    }

    public function handle(MetaSocialPublisherService $publisher): void
    {
        // ── Bypass intencional do BelongsToTenant global scope ─────────────
        // Job é despachado pelo command posts:publish (cron) que opera
        // cross-tenant. O lookup eh por PK + status, e o tenant_id implícito
        // em $post->tenant_id eh respeitado pelo MetaSocialPublisherService
        // (que usa as credenciais Meta do tenant dono do post).
        // Filtro tenant_id no construtor seria defesa em profundidade — listado
        // como follow-up em AUDIT_JOBS_TENANT_FILTER.md (item 1.3.A).
        // Reserva o post ("publishing") numa operação só: se o posts:publish
        // rodar de novo enquanto este job trabalha, ele não manda publicar outra vez.
        $claimed = ScheduledPost::withoutGlobalScopes()
            ->whereKey($this->postId)
            ->where('status', 'scheduled')
            ->update(['status' => 'publishing', 'updated_at' => now()]);
        if (!$claimed) return;

        $post = ScheduledPost::withoutGlobalScopes()->with('account')->find($this->postId);
        if (!$post) return;

        $publisher->publish($post);

        // nada foi publicado e o publisher não registrou motivo (ex.: só
        // Instagram e a página não tem Instagram ligado)
        $post->refresh();
        if ($post->status === 'publishing') {
            $post->update(['status' => 'failed', 'error_message' => $post->error_message
                ?: 'Nada foi publicado: confira se a conta tem a rede escolhida (Facebook/Instagram) ligada.']);
        }
    }

    public function failed(\Throwable $e): void
    {
        ScheduledPost::withoutGlobalScopes()->whereKey($this->postId)->where('status', 'publishing')->update([
            'status'        => 'failed',
            'error_message' => mb_substr('A publicação foi interrompida (' . $e->getMessage() . '). Confira no Facebook/Instagram se o post saiu antes de tentar de novo.', 0, 1000),
        ]);
    }
}

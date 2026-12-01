<?php

namespace App\Jobs;

use App\Models\Post;
use App\Models\ScheduledPost;
use App\Services\Social\SocialArtService;
use App\Services\Social\SocialPostGeneratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Escreve (2 chamadas ao modelo "pro") e desenha um post automático.
 * O post já existe com status "generating"; no fim fica "pending_approval"
 * — quem publica é a pessoa que aprova.
 */
class GenerateAutoSocialPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;      // cada tentativa custa 2 chamadas; quem repete é o admin
    public int $timeout = 295;  // cabe no limite de 300 s dos trabalhadores da fila "ai"

    /**
     * Fila "ai": trabalhadores com número fixo e limite de 5 min. Na "default"
     * o Horizon reduz trabalhadores no meio do serviço e mata tarefa com mais
     * de 90 s (foi o que travou posts em "gerando").
     */
    public function __construct(public int $postId)
    {
        $this->onQueue('ai');
    }

    public function handle(SocialPostGeneratorService $generator, SocialArtService $art): void
    {
        $post = ScheduledPost::withoutGlobalScopes()->find($this->postId);
        if (!$post || $post->status !== 'generating') {
            return; // apagado, descartado ou já resolvido
        }
        $meta = (array) $post->ai_meta;
        $type = (string) ($meta['type'] ?? 'dica');

        $ctx = ['quando' => $post->scheduled_at->translatedFormat('d/m/Y')];
        if (!empty($meta['data'])) {
            $ctx['data'] = $meta['data'];
        } elseif (!empty($meta['blog_post_id']) && ($blog = Post::find($meta['blog_post_id']))) {
            $ctx['blog'] = [
                'titulo' => $blog->title,
                'resumo' => Str::limit(trim($blog->excerpt ?: $blog->meta_description ?: strip_tags((string) $blog->content)), 700),
                'url'    => url('/blog/' . $blog->slug),
            ];
        } else {
            $ctx['tema'] = (string) ($meta['theme_label'] ?? '');
        }

        $out = $generator->generate($type, $ctx);
        $images = $art->render($type, $out['art']);

        // grava as imagens novas e apaga as da versão anterior
        $disk = Storage::disk('public');
        $dir = "tenants/{$post->tenant_id}/social-auto";
        $files = [];
        $items = [];
        $tag = Str::lower(Str::random(6));
        foreach ($images as $i => $jpg) {
            $path = "{$dir}/{$post->id}-{$tag}-" . ($i + 1) . '.jpg';
            $disk->put($path, $jpg);
            $files[] = $path;
            $items[] = ['url' => url($disk->url($path)), 'type' => 'image'];
        }
        foreach ((array) ($meta['files'] ?? []) as $old) {
            if (is_string($old) && str_starts_with($old, $dir . '/')) $disk->delete($old);
        }

        $post->fill([
            'caption'       => SocialPostGeneratorService::fullCaption($out['caption'], $out['hashtags']),
            'media_url'     => $items[0]['url'],
            'media_items'   => $items,
            'media_type'    => 'image',
            'status'        => 'pending_approval',
            'error_message' => null,
            'ai_meta'       => array_merge($meta, [
                'art'       => $out['art'],
                'hashtags'  => $out['hashtags'],
                'conferir'  => $out['conferir'],
                'files'     => $files,
                'generated_at' => now()->toIso8601String(),
            ]),
        ])->save();

        Log::info('Social auto: post gerado', ['post_id' => $post->id, 'type' => $type, 'theme' => $meta['theme'] ?? null]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Social auto: geração falhou', ['post_id' => $this->postId, 'error' => $e->getMessage()]);
        ScheduledPost::withoutGlobalScopes()->whereKey($this->postId)->where('status', 'generating')->update([
            'status'        => 'gen_error',
            'error_message' => mb_substr('Não foi possível gerar o post: ' . $e->getMessage(), 0, 1000),
        ]);
    }
}

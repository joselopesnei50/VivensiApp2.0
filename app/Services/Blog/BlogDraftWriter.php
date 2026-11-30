<?php

namespace App\Services\Blog;

use App\Models\Post;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Grava no post o rascunho gerado pela IA e a capa no padrão da Vivensi.
 * Usado pelo job do botão "Gerar com IA" e pelo comando semanal.
 */
class BlogDraftWriter
{
    public function __construct(private BlogCoverService $covers) {}

    public function apply(Post $post, array $draft): Post
    {
        $notes = $draft['notes'] ?? [];

        $post->fill([
            'title'            => $draft['title'],
            'excerpt'          => $draft['excerpt'],
            'content'          => sanitize_user_html($draft['content']),
            'meta_description' => $draft['meta_description'],
            'tags'             => $draft['tags'],
            // mantém o tema original (usado em "gerar de novo")
            'cover_meta'       => isset($draft['cover'])
                ? array_merge(array_intersect_key((array) $post->cover_meta, ['theme' => true]), $draft['cover'])
                : $post->cover_meta,
            'ai_status'        => null,
            'ai_notes'         => $notes ? implode("\n", $notes) : null,
            'is_published'     => false,
            'published_at'     => null,
        ]);
        $post->slug = self::uniqueSlug(Str::slug($draft['title']), $post->id);
        $post->save();

        if (!empty($draft['cover'])) {
            $this->cover($post);
        }
        return $post->refresh();
    }

    /**
     * Gera (ou gera de novo) a capa a partir de cover_meta e troca a imagem do post.
     * Falha de imagem não derruba o rascunho: o post fica sem capa e o erro vai para o log.
     */
    public function cover(Post $post): ?string
    {
        $meta = (array) ($post->cover_meta ?? []);
        if (!BlogCoverService::available() || empty($meta['title'])) {
            return null;
        }

        try {
            $png = $this->covers->render(
                (string) ($meta['category'] ?? ''),
                (string) $meta['title'],
                (string) ($meta['subtitle'] ?? ''),
                (string) ($meta['illustration'] ?? 'passos'),
            );
        } catch (\Throwable $e) {
            Log::error('BlogDraftWriter: falha ao desenhar a capa', ['post_id' => $post->id, 'error' => $e->getMessage()]);
            return null;
        }

        $disk = Storage::disk('public');
        $path = 'blog/capas/' . Str::limit($post->slug, 60, '') . '-' . now()->format('YmdHis') . '.png';
        $disk->put($path, $png);

        // apaga a capa automática anterior (as enviadas à mão ficam)
        $old = (string) $post->image;
        if (str_starts_with($old, '/storage/blog/capas/')) {
            $disk->delete(substr($old, strlen('/storage/')));
        }

        $post->forceFill(['image' => '/storage/' . $path])->save();
        return $post->image;
    }

    public static function uniqueSlug(string $base, ?int $exceptId = null): string
    {
        $base = $base !== '' ? Str::limit($base, 180, '') : 'post-' . uniqid();
        $slug = $base;
        $n = 1;
        while (Post::where('slug', $slug)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->exists()) {
            $slug = $base . '-' . (++$n);
        }
        return $slug;
    }
}

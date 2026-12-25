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
        $oldContent = (string) $post->content;

        $post->fill([
            'title'            => $draft['title'],
            'excerpt'          => $draft['excerpt'],
            'content'          => sanitize_user_html($draft['content']),
            'meta_description' => $draft['meta_description'],
            'tags'             => $draft['tags'],
            // mantém o tema original (usado em "gerar de novo")
            'cover_meta'       => isset($draft['cover'])
                ? array_merge(
                    array_intersect_key((array) $post->cover_meta, ['theme' => true, 'pauta_id' => true]),
                    $draft['cover'],
                    !empty($draft['keyword']) ? ['keyword' => $draft['keyword']] : []
                )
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
        $this->inlineImages($post, $draft, $oldContent);
        return $post->refresh();
    }

    /**
     * Imagens do meio do texto: o passo a passo entra depois do primeiro
     * parágrafo da primeira seção e o checklist logo abaixo do título
     * "Checklist". Sem GD ou sem itens, o texto fica sem elas.
     */
    public function inlineImages(Post $post, array $draft, string $oldContent = ''): void
    {
        $this->deleteAutoImages($oldContent);
        if (!BlogCoverService::available()) return;

        $html = (string) $post->content;
        $steps = array_values((array) ($draft['steps'] ?? []));
        $check = array_values((array) ($draft['checklist'] ?? []));

        try {
            if (count($steps) >= 3) {
                $title = (string) (($draft['steps_title'] ?? '') ?: 'Passo a passo');
                $img = $this->storeImage($post, 'passos', $this->covers->renderList('passos', $title, $steps), 'Passo a passo: ' . $title);
                $html = $this->insertAfterFirstSectionParagraph($html, $img);
            }
            if (count($check) >= 3) {
                $img = $this->storeImage($post, 'checklist', $this->covers->renderList('checklist', 'Checklist da semana', $check), 'Checklist: ' . $post->title);
                $html = $this->insertAfterHeading($html, 'Checklist', $img);
            }
        } catch (\Throwable $e) {
            Log::error('BlogDraftWriter: falha nas imagens do texto', ['post_id' => $post->id, 'error' => $e->getMessage()]);
        }

        if ($html !== (string) $post->content) {
            $post->forceFill(['content' => sanitize_user_html($html)])->save();
        }
    }

    private function storeImage(Post $post, string $kind, string $png, string $alt): string
    {
        $path = 'blog/imagens/' . Str::limit($post->slug, 60, '') . "-{$kind}-" . now()->format('YmdHis') . '.png';
        Storage::disk('public')->put($path, $png);
        $size = @getimagesizefromstring($png) ?: [1200, 600];
        return '<div><img src="/storage/' . $path . '" alt="' . e(Str::limit($alt, 140, '')) . '" width="' . (int) $size[0] . '" height="' . (int) $size[1] . '"></div>';
    }

    private function insertAfterFirstSectionParagraph(string $html, string $img): string
    {
        $h2 = stripos($html, '<h2');
        if ($h2 === false) return $img . $html;
        $p = stripos($html, '</p>', $h2);
        if ($p === false) return $html . $img;
        $p += 4;
        return substr($html, 0, $p) . $img . substr($html, $p);
    }

    private function insertAfterHeading(string $html, string $heading, string $img): string
    {
        if (preg_match('#<h2[^>]*>\s*' . preg_quote($heading, '#') . '\s*</h2>#iu', $html, $m, PREG_OFFSET_CAPTURE)) {
            $at = $m[0][1] + strlen($m[0][0]);
            return substr($html, 0, $at) . $img . substr($html, $at);
        }
        // sem a seção: antes das perguntas frequentes, ou no fim
        $faq = stripos($html, '<h2>Perguntas frequentes');
        return $faq !== false ? substr($html, 0, $faq) . $img . substr($html, $faq) : $html . $img;
    }

    /** Apaga as imagens automáticas do texto anterior (ao gerar de novo). */
    private function deleteAutoImages(string $html): void
    {
        if ($html === '' || !preg_match_all('#/storage/(blog/imagens/[A-Za-z0-9._-]+\.png)#', $html, $m)) return;
        foreach (array_unique($m[1]) as $path) {
            Storage::disk('public')->delete($path);
        }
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

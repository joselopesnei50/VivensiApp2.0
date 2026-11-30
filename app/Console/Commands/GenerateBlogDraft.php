<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Services\Blog\BlogDraftWriter;
use App\Services\Blog\BlogPostGeneratorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GenerateBlogDraft extends Command
{
    protected $signature = 'blog:generate-draft
                            {--theme= : Chave de tema curado (ex: lgpd-terceiro-setor). Sorteio aleatorio quando omitido.}
                            {--dry-run : Chama a IA mas nao grava o Post}';

    protected $description = 'Gera rascunho de post do blog via IA. Escolhe tema curado nao usado nos ultimos 60 dias.';

    public function handle(BlogPostGeneratorService $generator, BlogDraftWriter $writer): int
    {
        $themeKey = $this->option('theme');
        $themes   = BlogPostGeneratorService::themeChoices();

        if ($themeKey) {
            if (!isset($themes[$themeKey])) {
                $this->error("Tema '{$themeKey}' nao existe. Use um destes:");
                foreach (array_keys($themes) as $k) {
                    $this->line("  - {$k}");
                }
                return self::FAILURE;
            }
        } else {
            $themeKey = $this->pickFreshTheme($themes);
            if ($themeKey === null) {
                $this->warn('Todos os temas curados foram usados nos ultimos 60 dias. Aguarde ou passe --theme=...');
                return self::SUCCESS;
            }
        }

        $themeLabel = $themes[$themeKey];
        $this->info("Gerando rascunho para tema: {$themeLabel}");

        try {
            $draft = $generator->generateDraft($themeKey);
        } catch (\Throwable $e) {
            $this->error('IA falhou: ' . $e->getMessage());
            Log::error('blog:generate-draft falhou', ['theme' => $themeKey, 'error' => $e->getMessage()]);
            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->line("--- DRY RUN ---");
            $this->line("Titulo: {$draft['title']}");
            $this->line("Excerpt: {$draft['excerpt']}");
            $this->line("Tags: {$draft['tags']}");
            $this->line('Content length: ' . mb_strlen($draft['content']));
            $this->line('Capa: ' . json_encode($draft['cover'], JSON_UNESCAPED_UNICODE));
            $this->line('Conferir: ' . implode(' | ', $draft['notes']));
            return self::SUCCESS;
        }

        $post = new Post(['content' => '', 'is_published' => false, 'cover_meta' => ['theme' => $themeKey]]);
        $post->title = $draft['title'];
        $post->slug  = BlogDraftWriter::uniqueSlug(\Illuminate\Support\Str::slug($draft['title']));
        $post->save();
        $post = $writer->apply($post, $draft);

        $this->info("Post rascunho #{$post->id} criado: /admin/blog/{$post->id}/edit" . ($post->image ? ' (com capa)' : ' (sem capa)'));
        Log::info('blog:generate-draft criou rascunho', ['post_id' => $post->id, 'theme' => $themeKey]);

        return self::SUCCESS;
    }

    /**
     * Sorteia tema que nao aparece em rascunho/post publicado dos ultimos 60 dias.
     * Compara pelo slug gerado a partir do label — heuristica leve, evita repetir
     * exatamente o mesmo tema em ondas consecutivas do scheduler.
     */
    private function pickFreshTheme(array $themes): ?string
    {
        $recentTitles = Post::where('created_at', '>=', now()->subDays(60))
            ->pluck('title')
            ->map(fn($t) => Str::slug($t))
            ->all();

        // posts novos guardam a chave do tema; os antigos só têm o título
        $recentThemes = Post::where('created_at', '>=', now()->subDays(60))
            ->get(['cover_meta'])
            ->map(fn ($p) => $p->cover_meta['theme'] ?? null)
            ->filter()
            ->all();

        $fresh = [];
        foreach ($themes as $key => $label) {
            $labelSlug = Str::slug($label);
            $collision = in_array($key, $recentThemes, true);
            foreach ($collision ? [] : $recentTitles as $t) {
                if (str_contains($t, Str::slug($key)) || str_contains($labelSlug, $t) || str_contains($t, $labelSlug)) {
                    $collision = true;
                    break;
                }
            }
            if (!$collision) {
                $fresh[] = $key;
            }
        }

        if (empty($fresh)) {
            return null;
        }

        return $fresh[array_rand($fresh)];
    }

}

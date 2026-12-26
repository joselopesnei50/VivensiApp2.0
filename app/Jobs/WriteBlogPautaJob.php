<?php

namespace App\Jobs;

use App\Models\BlogPauta;
use App\Models\Post;
use App\Services\Blog\BlogDraftWriter;
use App\Services\Blog\BlogPautaPlanner;
use App\Services\Blog\BlogPostGeneratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Escreve o texto de um tema aprovado da pauta. O resultado é rascunho:
 * só vai ao ar quando o Super Admin aprova o texto.
 */
class WriteBlogPautaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $pautaId)
    {
        $this->onQueue('ai');
    }

    public function handle(BlogPostGeneratorService $generator, BlogDraftWriter $writer): void
    {
        $pauta = BlogPauta::find($this->pautaId);
        if (! $pauta || $pauta->status !== BlogPauta::ESCREVENDO) {
            return;
        }

        $draft = $generator->generateFromBrief([
            'title' => $pauta->title,
            'keyword' => $pauta->keyword,
            'angle' => $pauta->angle,
            'questions' => $pauta->questions ?? [],
            'links' => BlogPautaPlanner::internalLinks($pauta->post_id),
        ]);

        $post = $pauta->post ?? new Post(['content' => '', 'is_published' => false]);
        if (! $post->exists) {
            $post->title = $draft['title'];
            $post->slug = BlogDraftWriter::uniqueSlug(\Illuminate\Support\Str::slug($draft['title']));
            $post->cover_meta = ['pauta_id' => $pauta->id];
            $post->save();
        }
        $writer->apply($post, $draft);

        $pauta->update(['status' => BlogPauta::RASCUNHO, 'post_id' => $post->id, 'error' => null]);

        \App\Models\Notification::toUsers(\App\Models\Notification::superAdminIds(), 'Texto do blog pronto para revisar',
            mb_strimwidth($post->title.' · vai ao ar em '.$pauta->scheduled_for->format('d/m'), 0, 160, '…'),
            '/admin/blog-pauta?aba=revisar', 'info', null, 'blog');
        Log::info('Blog: texto da pauta escrito', ['pauta_id' => $pauta->id, 'post_id' => $post->id]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Blog: escrita da pauta falhou', ['pauta_id' => $this->pautaId, 'error' => $e->getMessage()]);
        BlogPauta::whereKey($this->pautaId)->where('status', BlogPauta::ESCREVENDO)->update([
            'status' => BlogPauta::ERRO,
            'error' => mb_substr('Não foi possível escrever o texto: '.$e->getMessage(), 0, 1000),
        ]);
    }
}

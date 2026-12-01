<?php

namespace App\Jobs;

use App\Models\Post;
use App\Services\Blog\BlogDraftWriter;
use App\Services\Blog\BlogPostGeneratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Escreve o post com IA (3 chamadas ao modelo "pro", de 2 a 4 minutos) fora da requisição.
 * O post já existe como rascunho com ai_status = 'gerando'; aqui ele é preenchido.
 */
class GenerateBlogPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 1;   // cada tentativa custa 3 chamadas; quem repete é o admin
    public int $timeout = 900;

    /** Fila "ai" (trabalhadores fixos); na "default" o Horizon mata tarefa longa ao reduzir trabalhadores. */
    public function __construct(public int $postId, public string $theme)
    {
        $this->onQueue('ai');
    }

    public function handle(BlogPostGeneratorService $generator, BlogDraftWriter $writer): void
    {
        $post = Post::find($this->postId);
        if (!$post || $post->ai_status !== 'gerando') {
            return; // apagado ou já resolvido
        }

        $draft = $generator->generateDraft($this->theme);
        $writer->apply($post, $draft);

        Log::info('Blog: post gerado com IA', ['post_id' => $post->id, 'theme' => $this->theme]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Blog: geração com IA falhou', ['post_id' => $this->postId, 'error' => $e->getMessage()]);
        Post::whereKey($this->postId)->where('ai_status', 'gerando')->update([
            'ai_status' => 'erro',
            'ai_notes'  => mb_substr('Não foi possível gerar o texto: ' . $e->getMessage(), 0, 1000),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateBlogPostJob;
use App\Models\Post;
use App\Services\Blog\BlogCoverService;
use App\Services\Blog\BlogDraftWriter;
use App\Services\Blog\BlogPostGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BlogAiController extends Controller
{
    /**
     * Cria o rascunho na hora (com o aviso "gerando") e manda a IA escrever na fila.
     * A escrita leva de 2 a 4 minutos; a lista do blog se atualiza sozinha.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'theme'        => ['nullable', 'string', 'max:120'],
            'custom_theme' => ['nullable', 'string', 'max:255'],
        ]);

        $theme = trim($data['custom_theme'] ?? '') !== ''
            ? trim($data['custom_theme'])
            : trim((string) ($data['theme'] ?? ''));

        if ($theme === '') {
            return back()
                ->withErrors(['theme' => 'Escolha um tema curado ou digite um tema livre.'])
                ->withInput();
        }

        $label = BlogPostGeneratorService::themeLabel($theme);
        $post = Post::create([
            'title'        => mb_substr('Gerando: ' . $label, 0, 255),
            'slug'         => BlogDraftWriter::uniqueSlug('gerando-' . uniqid()),
            'content'      => '',
            'is_published' => false,
            'published_at' => null,
            'ai_status'    => 'gerando',
            'cover_meta'   => ['theme' => $theme],
        ]);

        GenerateBlogPostJob::dispatch($post->id, $theme);

        return redirect()
            ->route('admin.blog.index')
            ->with('success', 'A IA está escrevendo o post. Leva de 2 a 4 minutos; ele aparece aqui como rascunho para você revisar.');
    }

    /** Tenta de novo um post que falhou, com o mesmo tema. */
    public function retry(Post $post)
    {
        $theme = (string) (($post->cover_meta['theme'] ?? '') ?: '');
        if ($post->ai_status !== 'erro' || $theme === '') {
            return back()->with('error', 'Este post não pode ser gerado de novo.');
        }
        $post->update(['ai_status' => 'gerando', 'ai_notes' => null]);
        GenerateBlogPostJob::dispatch($post->id, $theme);

        return back()->with('success', 'Gerando de novo. Leva de 2 a 4 minutos.');
    }

    /** Gera a capa de novo, com os textos e a ilustração escolhidos no editor. */
    public function cover(Request $request, Post $post, BlogDraftWriter $writer)
    {
        $data = $request->validate([
            'cover_category'     => ['required', 'string', 'max:32'],
            'cover_title'        => ['required', 'string', 'max:80'],
            'cover_subtitle'     => ['nullable', 'string', 'max:90'],
            'cover_illustration' => ['required', Rule::in(array_keys(BlogCoverService::ILLUSTRATIONS))],
        ], [], [
            'cover_category'     => 'categoria da capa',
            'cover_title'        => 'título da capa',
            'cover_subtitle'     => 'subtítulo da capa',
            'cover_illustration' => 'ilustração',
        ]);

        $post->cover_meta = array_merge((array) $post->cover_meta, [
            'category'     => $data['cover_category'],
            'title'        => $data['cover_title'],
            'subtitle'     => (string) ($data['cover_subtitle'] ?? ''),
            'illustration' => $data['cover_illustration'],
        ]);
        $post->save();

        if ($writer->cover($post) === null) {
            return back()->with('error', 'Não foi possível gerar a capa neste servidor. Envie uma imagem à mão.');
        }
        return back()->with('success', 'Capa gerada.');
    }
}

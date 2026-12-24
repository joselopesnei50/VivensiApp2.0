<?php

namespace App\Http\Controllers;

use App\Jobs\NotifyNewBlogCommentJob;
use App\Models\BlogComment;
use App\Models\Post;
use App\Models\PostShare;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Blog público: comentários dos leitores (moderados) e contagem de
 * compartilhamentos por rede.
 */
class BlogEngagementController extends Controller
{
    /** Tempo mínimo entre abrir a página e enviar: robôs enviam na hora. */
    private const MIN_SECONDS_TO_SUBMIT = 3;

    public function comment(Request $request, string $slug)
    {
        $post = Post::where('slug', $slug)->where('is_published', true)->firstOrFail();
        $back = route('public.blog.show', $post->slug) . '#comentarios';
        $thanks = 'Recebemos seu comentário! Ele aparece aqui assim que for aprovado pela equipe.';

        // Armadilhas para robôs: campo invisível preenchido ou envio rápido
        // demais. Fingimos sucesso para não ensinar o robô a contornar.
        if (filled($request->input('website')) || !$this->sentByPerson($request->input('started_at'))) {
            return redirect()->to($back)->with('comment_success', $thanks);
        }

        $data = $request->validate([
            'name'         => 'required|string|min:2|max:80',
            'email'        => 'required|email:rfc|max:160',
            'organization' => 'nullable|string|max:120',
            'body'         => 'required|string|min:3|max:2000',
            'consent'      => 'accepted',
        ], [
            'consent.accepted' => 'Para comentar, aceite o uso dos seus dados conforme a política de privacidade.',
            'body.required'    => 'Escreva o seu comentário.',
        ]);

        $ipHash = hash('sha256', $request->ip() . '|' . config('app.key'));
        $body   = trim(strip_tags($data['body']));

        // Mesmo texto do mesmo leitor há pouco: não duplica.
        $dup = BlogComment::where('post_id', $post->id)->where('ip_hash', $ipHash)
            ->where('body', $body)->where('created_at', '>=', now()->subMinutes(30))->exists();

        if (!$dup) {
            $comment = BlogComment::create([
                'post_id'      => $post->id,
                'name'         => trim(strip_tags($data['name'])),
                'email'        => mb_strtolower(trim($data['email'])),
                'organization' => filled($data['organization'] ?? null) ? trim(strip_tags($data['organization'])) : null,
                'body'         => $body,
                'status'       => BlogComment::STATUS_PENDING,
                'ip_hash'      => $ipHash,
                'user_agent'   => Str::limit((string) $request->userAgent(), 250, ''),
            ]);
            NotifyNewBlogCommentJob::dispatch($comment->id);
        }

        return redirect()->to($back)->with('comment_success', $thanks);
    }

    public function share(Request $request, string $slug)
    {
        $post = Post::where('slug', $slug)->where('is_published', true)->firstOrFail();
        $network = (string) $request->input('network');

        if (!array_key_exists($network, PostShare::NETWORKS)) {
            return response()->json(['ok' => false], 422);
        }

        PostShare::create(['post_id' => $post->id, 'network' => $network]);

        return response()->json(['ok' => true]);
    }

    private function sentByPerson(?string $token): bool
    {
        if (!$token) return false;
        try {
            $startedAt = (int) Crypt::decryptString($token);
        } catch (\Throwable) {
            return false;
        }
        $elapsed = time() - $startedAt;
        return $elapsed >= self::MIN_SECONDS_TO_SUBMIT && $elapsed <= 60 * 60 * 24;
    }
}

<?php

namespace App\Jobs;

use App\Models\BlogComment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Novo comentário no blog: avisa a equipe por e-mail para moderar. */
class NotifyNewBlogCommentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 30;

    public function __construct(private int $commentId) {}

    public function handle(): void
    {
        $c = BlogComment::with('post')->find($this->commentId);
        if (!$c || !$c->post) return;

        if ($this->attempts() <= 1) {
            \App\Models\Notification::toUsers(\App\Models\Notification::superAdminIds(), 'Novo comentário no blog',
                Str::limit($c->name . ' em "' . $c->post->title . '"', 150), route('admin.blog.comments.index', [], false), 'info', null, 'blog');
        }

        $to = config('mail.from.address');
        if (!$to) return;

        $body = "Novo comentário no blog da Vivensi, aguardando aprovação.\n\n"
            . "Artigo: {$c->post->title}\n"
            . "De: {$c->name}" . ($c->organization ? " ({$c->organization})" : '') . "\n\n"
            . Str::limit($c->body, 600) . "\n\n"
            . "Aprovar ou recusar: " . route('admin.blog.comments.index') . "\n";

        try {
            Mail::raw($body, function ($m) use ($to, $c) {
                $m->to($to)->subject('[Vivensi] Novo comentário no blog: ' . Str::limit($c->post->title, 60));
            });
        } catch (\Throwable $e) {
            Log::warning('Blog: aviso de novo comentário falhou', ['comment' => $c->id, 'erro' => $e->getMessage()]);
        }
    }
}

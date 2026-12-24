<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogComment;
use Illuminate\Http\Request;

/** Moderação dos comentários do blog público (Super Admin). */
class BlogCommentController extends Controller
{
    public function index(Request $request)
    {
        $status = in_array($request->query('status'), ['pending', 'approved', 'rejected', 'all'], true)
            ? $request->query('status') : 'pending';

        $comments = BlogComment::with('post:id,title,slug')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest()->paginate(20)->withQueryString();

        $counts = BlogComment::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.blog.comments', compact('comments', 'status', 'counts'));
    }

    public function approve(BlogComment $comment)
    {
        $comment->update(['status' => BlogComment::STATUS_APPROVED, 'approved_at' => $comment->approved_at ?? now()]);
        return back()->with('success', 'Comentário aprovado. Ele já aparece no artigo.');
    }

    public function reject(BlogComment $comment)
    {
        $comment->update(['status' => BlogComment::STATUS_REJECTED]);
        return back()->with('success', 'Comentário recusado. Ele não aparece no artigo.');
    }

    public function reply(Request $request, BlogComment $comment)
    {
        $data = $request->validate(['admin_reply' => 'nullable|string|max:2000']);
        $reply = trim(strip_tags((string) ($data['admin_reply'] ?? '')));

        $comment->update([
            'admin_reply'      => $reply ?: null,
            'admin_replied_at' => $reply ? now() : null,
            // Responder um comentário pendente também o aprova.
            'status'           => $reply ? BlogComment::STATUS_APPROVED : $comment->status,
            'approved_at'      => $reply ? ($comment->approved_at ?? now()) : $comment->approved_at,
        ]);

        return back()->with('success', $reply ? 'Resposta publicada junto com o comentário.' : 'Resposta removida.');
    }

    public function destroy(BlogComment $comment)
    {
        $comment->delete();
        return back()->with('success', 'Comentário excluído.');
    }
}

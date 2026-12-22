<?php

namespace App\Http\Controllers;

use App\Jobs\NotifyLowSupportRatingJob;
use App\Jobs\SendSupportEmailJob;
use App\Models\SupportTicket;
use App\Models\SupportMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class SupportController extends Controller
{
    // --- USER METHODS ---

    public function index(Request $request)
    {
        $user = Auth::user();
        $query = SupportTicket::query();

        // 1. Authorization Scope
        if ($user->tenant_id) {
            $query->where('tenant_id', $user->tenant_id);
        } else {
            $query->where('user_id', $user->id);
        }

        // 2. Filters
        if ($request->filled('search')) {
            $query->where('subject', 'like', '%'.$request->search.'%');
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $tickets = $query->orderBy('created_at', 'desc')->get();
        
        return view('support.index', compact('tickets'));
    }

    public function create()
    {
        // Redirect to index because we use a Modal there and auto-open it
        return redirect()->route('support.index')->with('open_modal', true);
    }

    public function store(Request $request)
    {
        $request->validate([
            'subject' => 'required|string|max:255',
            'category' => 'required|string',
            'priority' => 'required|string',
            'message' => 'required|string'
        ]);

        $ticket = SupportTicket::create([
            'tenant_id' => Auth::user()->tenant_id,
            'user_id' => Auth::id(),
            'subject' => $request->subject,
            'category' => $request->category,
            'priority' => $request->priority,
            'status' => 'open'
        ]);

        SupportMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => Auth::id(),
            'message' => $request->message,
            'is_admin_reply' => false
        ]);

        SendSupportEmailJob::dispatch($ticket->id, false, Auth::user()->name);

        return redirect()->route('support.index')->with('success', 'Ticket criado com sucesso!');
    }

    public function show($id)
    {
        $ticket = SupportTicket::with(['messages.user', 'user'])->findOrFail($id);
        
        $this->authorizeTicketAccess($ticket);

        return view('support.show', compact('ticket'));
    }

    public function reply(Request $request, $id)
    {
        $ticket = SupportTicket::findOrFail($id);
        
        $this->authorizeTicketAccess($ticket);

        $request->validate(['message' => 'required']);

        $isAdmin = Auth::user()->isSuperAdmin();

        SupportMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => Auth::id(),
            'message' => $request->message,
            'is_admin_reply' => $isAdmin
        ]);

        // Update ticket status
        if ($isAdmin) {
            $ticket->update(['status' => 'answered_by_admin']);
        } else {
            $ticket->update(['status' => 'open']);
        }

        SendSupportEmailJob::dispatch($ticket->id, $isAdmin, Auth::user()->name);

        return back()->with('success', 'Resposta enviada!');
    }

    /**
     * Encerra o chamado. A equipe pode mandar uma última mensagem junto; o
     * cliente recebe o aviso por e-mail com o convite para avaliar.
     */
    public function close(Request $request, $id)
    {
        $ticket = SupportTicket::findOrFail($id);
        $this->authorizeTicketAccess($ticket);

        $request->validate(['message' => 'nullable|string|max:10000']);

        if ($ticket->isClosed()) {
            return back()->with('success', 'Este chamado já estava encerrado.');
        }

        $isAdmin = Auth::user()->isSuperAdmin();
        $message = trim((string) $request->input('message', ''));

        if ($message !== '') {
            SupportMessage::create([
                'ticket_id'      => $ticket->id,
                'user_id'        => Auth::id(),
                'message'        => $message,
                'is_admin_reply' => $isAdmin,
            ]);
        }

        $ticket->update(['status' => 'closed', 'closed_at' => now()]);

        if ($isAdmin) {
            SendSupportEmailJob::dispatch($ticket->id, true, Auth::user()->name, 'closed');
        }

        return back()->with('success', $isAdmin
            ? 'Chamado encerrado. O cliente foi convidado a avaliar o atendimento.'
            : 'Chamado encerrado. Conte para nós como foi o atendimento.');
    }

    /**
     * O cliente avalia o atendimento de um chamado encerrado (nota de 1 a 5).
     * Nota 1 ou 2 avisa a equipe no WhatsApp para retornar o contato.
     */
    public function rate(Request $request, $id)
    {
        $ticket = SupportTicket::findOrFail($id);
        $this->authorizeTicketAccess($ticket);

        // Quem avalia é o cliente, não a equipe.
        if (Auth::user()->isSuperAdmin()) abort(403);

        if (!$ticket->isClosed()) {
            return back()->with('error', 'A avaliação fica disponível quando o chamado é encerrado.');
        }

        $data = $request->validate([
            'rating'  => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
        ]);

        $wasLow = $ticket->isRated() && $ticket->rating <= 2;

        $ticket->update([
            'rating'         => (int) $data['rating'],
            'rating_comment' => trim((string) ($data['comment'] ?? '')) ?: null,
            'rated_at'       => now(),
        ]);

        if ($ticket->rating <= 2 && !$wasLow) {
            NotifyLowSupportRatingJob::dispatch($ticket->id);
        }

        return back()->with('success', 'Obrigado pela avaliação! Ela nos ajuda a melhorar o atendimento.');
    }

    // --- ADMIN METHODS (SAAS) ---
    
    public function adminIndex(Request $request)
    {
        Gate::authorize('access-admin');

        $query = SupportTicket::with('user');

        // Filters
        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(function($q) use ($term) {
                $q->where('subject', 'like', '%'.$term.'%')
                  ->orWhereHas('user', function($u) use ($term) {
                      $u->where('name', 'like', '%'.$term.'%');
                  });
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        // Sorting
        $tickets = $query->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'answered_by_user' THEN 2 WHEN 'answered_by_admin' THEN 3 ELSE 4 END")
                    ->orderBy('created_at', 'desc')
                    ->get();
        
        // Calculate Stats
        $totalOpen = $tickets->where('status', 'open')->count();
        $totalClosed = $tickets->where('status', 'closed')->count();
        $avgResponseTime = 'N/A';

        // Satisfação: média das notas dadas pelos clientes nos chamados encerrados.
        $rated = SupportTicket::whereNotNull('rating');
        $ratingCount = (clone $rated)->count();
        $avgRating = $ratingCount ? round((float) (clone $rated)->avg('rating'), 1) : null;
        $recentRatings = SupportTicket::with(['user', 'tenant'])->whereNotNull('rating')
            ->orderByDesc('rated_at')->limit(5)->get();

        try {
            // Calculate Average Response Time (Real Data)
            // We get tickets that have at least one admin reply
            $respondedTickets = SupportTicket::whereHas('messages', function($q) {
                $q->where('is_admin_reply', true);
            })->with(['messages' => function($q) {
                $q->where('is_admin_reply', true)->orderBy('created_at', 'asc'); // Get earliest admin reply
            }])->get();

            $totalMinutes = 0;
            $count = 0;

            foreach ($respondedTickets as $ticket) {
                $firstReply = $ticket->messages->first();
                if ($firstReply) {
                    // ABS to handle any potential clock skew, though normally Created < Reply
                    $minutes = $ticket->created_at->diffInMinutes($firstReply->created_at);
                    $totalMinutes += $minutes;
                    $count++;
                }
            }

            if ($count > 0) {
                $avgMinutes = $totalMinutes / $count;
                $hours = floor($avgMinutes / 60);
                $mins = $avgMinutes % 60;
                $avgResponseTime = "{$hours}h {$mins}m";
            }
        } catch (\Exception $e) {
            // Table support_messages might not exist yet
            \Log::error('Support Stats Error: ' . $e->getMessage());
        }

        return view('admin.support.index', compact(
            'tickets', 'totalOpen', 'totalClosed', 'avgResponseTime', 'avgRating', 'ratingCount', 'recentRatings'
        ));
    }

    // --- HELPER ---
    private function authorizeTicketAccess($ticket)
    {
        if (Auth::user()->isSuperAdmin()) return;

        if (Auth::user()->tenant_id) {
            if ($ticket->tenant_id != Auth::user()->tenant_id) abort(403);
        } else {
            if ($ticket->user_id != Auth::id()) abort(403);
        }
    }
}

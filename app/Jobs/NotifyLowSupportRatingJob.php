<?php

namespace App\Jobs;

use App\Models\SupportTicket;
use App\Services\Sdr\SdrNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Nota 1 ou 2 no suporte: avisa a equipe pelo WhatsApp do bot interno (mesmo
 * número dos relatórios) para retornar o contato antes que o cliente desista.
 */
class NotifyLowSupportRatingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 2;
    public int $backoff = 60;
    public int $timeout = 30;

    public function __construct(private int $ticketId) {}

    public function handle(SdrNotifier $notifier): void
    {
        $ticket = SupportTicket::withoutGlobalScopes()->with(['user', 'tenant'])->find($this->ticketId);
        if (!$ticket || $ticket->rating === null || $ticket->rating > 2) return;

        $org = $ticket->tenant->name ?? ($ticket->user->name ?? 'Cliente');

        if ($this->attempts() <= 1) {
            \App\Models\Notification::toUsers(\App\Models\Notification::superAdminIds(),
                "Avaliação {$ticket->rating}/5 no suporte · {$org}",
                $ticket->rating_comment ? Str::limit($ticket->rating_comment, 150) : 'Chamado #' . str_pad((string) $ticket->id, 5, '0', STR_PAD_LEFT) . ': vale ligar para o cliente hoje.',
                route('support.show', $ticket->id, false), 'danger', null, 'avaliacoes');
        }
        $lines = [
            '*Avaliação baixa no suporte*',
            'Chamado #' . str_pad((string) $ticket->id, 5, '0', STR_PAD_LEFT) . ' · ' . $org,
            'Assunto: ' . Str::limit((string) $ticket->subject, 80),
            "Nota: {$ticket->rating}/5",
        ];
        if ($ticket->rating_comment) {
            $lines[] = 'Comentário: ' . Str::limit($ticket->rating_comment, 300);
        }
        $lines[] = 'Vale ligar para o cliente hoje.';
        $lines[] = route('support.show', $ticket->id);

        try {
            $notifier->whatsapp(implode("\n", $lines));
        } catch (\Throwable $e) {
            Log::warning('Suporte: aviso de avaliação baixa falhou', ['ticket' => $ticket->id, 'erro' => $e->getMessage()]);
        }
    }
}

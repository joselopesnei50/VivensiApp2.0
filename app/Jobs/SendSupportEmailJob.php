<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Models\SupportTicket;
use App\Services\BrevoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendSupportEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 60;
    public int $timeout = 30;

    public function __construct(
        private int    $ticketId,
        private bool   $isAdminReply,
        private string $replierName = '',
        private string $kind = 'reply'   // 'reply' | 'closed'
    ) {}

    public function handle(BrevoService $brevo): void
    {
        $ticket = SupportTicket::with('user')->find($this->ticketId);
        if (!$ticket) return;

        // sininho + celular: só na 1ª tentativa (o e-mail pode ser tentado de novo)
        if ($this->attempts() <= 1) {
            $this->notifyBell($ticket);
        }

        try {
            if ($this->kind === 'closed') {
                // Equipe encerrou → avisa o cliente e convida para avaliar
                if ($ticket->user) {
                    $brevo->sendTicketClosedToUser($ticket->user, $ticket->id, $ticket->tenant_id);
                }
            } elseif ($this->isAdminReply) {
                // Admin respondeu → notifica o usuário do ticket
                $brevo->sendTicketReplyToUser($ticket->user, $ticket->id, $ticket->tenant_id);
            } else {
                // Usuário respondeu → notifica o admin
                $adminEmail = \App\Models\SystemSetting::getValue('email_from');
                if (!$adminEmail) return;

                $subject = $this->replierName
                    ? "Resposta no chamado #{$ticket->id}"
                    : $ticket->subject;

                $brevo->sendNewTicketToAdmin(
                    $adminEmail,
                    $this->replierName ?: ($ticket->user->name ?? 'Usuário'),
                    $subject,
                    $ticket->id,
                    $ticket->tenant_id
                );
            }
        } catch (\Throwable $e) {
            Log::warning("SendSupportEmailJob ticket #{$this->ticketId}: {$e->getMessage()}");
            throw $e;
        }
    }

    private function notifyBell(SupportTicket $ticket): void
    {
        $num = '#'.str_pad((string) $ticket->id, 5, '0', STR_PAD_LEFT);
        $link = route('support.show', $ticket->id, false);

        if ($this->kind === 'closed') {
            Notification::toUsers([$ticket->user_id], "Chamado {$num} encerrado",
                'Conte como foi o atendimento: leva 10 segundos.', $link, 'success', $ticket->tenant_id, 'suporte');
        } elseif ($this->isAdminReply) {
            Notification::toUsers([$ticket->user_id], "Respondemos seu chamado {$num}",
                mb_strimwidth((string) $ticket->subject, 0, 120, '…'), $link, 'info', $ticket->tenant_id, 'suporte');
        } else {
            $org = optional(\App\Models\Tenant::find($ticket->tenant_id))->name;
            $quem = $this->replierName ?: ($ticket->user->name ?? 'Cliente');
            Notification::toUsers(Notification::superAdminIds(), "Suporte {$num}".($org ? " · {$org}" : ''),
                $quem.': '.mb_strimwidth((string) $ticket->subject, 0, 110, '…'), $link, 'warning', null, 'suporte');
        }
    }
}

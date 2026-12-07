<?php

namespace App\Jobs;

use App\Mail\StrategyMinutesMail;
use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Services\StrategyRoom\StrategyMinutesService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envia a ata da reunião (resumo + PDF) por e-mail, um e-mail por
 * destinatário. Só envia reunião que tem a síntese do Bruce.
 */
class SendStrategyMinutesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;
    public int $tries   = 2;

    /** @param string[]|null $to  null = destinatários configurados da organização */
    public function __construct(
        public int $sessionId,
        public ?array $to = null,
    ) {}

    public function handle(StrategyMinutesService $minutes): void
    {
        $session = StrategySession::withoutGlobalScopes()->find($this->sessionId);
        if (!$session) {
            return;
        }

        $temSintese = StrategyMessage::withoutGlobalScopes()
            ->where('strategy_session_id', $session->id)
            ->where('agent', 'estrategista_chefe')
            ->exists();
        if (!$temSintese) {
            return;
        }

        $tenant = Tenant::find((int) $session->tenant_id);
        if (!$tenant) {
            return;
        }

        $to = $this->to !== null ? StrategyMinutesService::cleanEmails($this->to) : $minutes->recipients($tenant);
        if (!$to) {
            Log::info('StrategyRoom/Ata: sem destinatario', ['session' => $session->id]);
            return;
        }

        $ata = $minutes->data($session);
        $pdf = $minutes->pdf($session);
        $nome = StrategyMinutesService::filename($session);

        foreach ($to as $email) {
            Mail::to($email)->send(new StrategyMinutesMail($ata, $pdf, $nome));
        }

        $session->forceFill(['ata_sent_at' => now()])->saveQuietly();
    }
}

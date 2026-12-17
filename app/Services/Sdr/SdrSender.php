<?php

namespace App\Services\Sdr;

use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrTarget;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Envio dos e-mails aprovados. Só funciona com uma caixa própria para
 * prospecção (config/sdr.php: mailer + remetente). Sem ela, a abordagem
 * aprovada fica pronta para copiar e enviar à mão.
 */
class SdrSender
{
    public function __construct(private SdrCrm $crm) {}

    public function enabled(): bool
    {
        $m = (string) config('sdr.mailer');
        return $m !== '' && is_array(config("mail.mailers.{$m}")) && filter_var(config('sdr.from_address'), FILTER_VALIDATE_EMAIL);
    }

    public function sentToday(): int
    {
        return SdrTarget::where('approach_channel', 'email')->whereNotNull('sent_at')->where('sent_at', '>=', now()->startOfDay())->count();
    }

    public function send(SdrTarget $t, ?int $userId): void
    {
        if (!$this->enabled()) throw new RuntimeException('O envio de e-mail do agente ainda não está ligado.');
        if ($t->approach_channel !== 'email' || !filter_var($t->email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Esta abordagem não é por e-mail ou não tem e-mail válido.');
        if ($this->sentToday() >= (int) config('sdr.daily_send_limit')) throw new RuntimeException('Limite de e-mails do dia atingido. O resto sai amanhã.');

        Mail::mailer((string) config('sdr.mailer'))->raw((string) $t->approach_body, function ($m) use ($t) {
            $m->to($t->email)
              ->from((string) config('sdr.from_address'), (string) config('sdr.from_name'))
              ->subject((string) $t->approach_subject);
        });
        $this->markSent($t, $userId, 'E-mail enviado pelo agente SDR.');
    }

    public function markSent(SdrTarget $t, ?int $userId, string $how): void
    {
        $t->update(['status' => 'enviado', 'sent_at' => now()]);
        $this->crm->attach($t, $userId, $how . ' Assunto: ' . $t->approach_subject);
        SdrAction::log('envio', "{$t->name}: {$how}", $t->id);
    }
}

<?php

namespace App\Services\Sdr;

use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrTarget;

/** Quem foi abordado e não respondeu ganha um retorno (até 2, com intervalo). */
class SdrFollowUps
{
    public function __construct(private SdrWriter $writer) {}

    public function run(): int
    {
        $limit = now()->subDays((int) config('sdr.followup_after_days'));
        $due = SdrTarget::where('status', 'enviado')
            ->where('followups', '<', (int) config('sdr.max_followups'))
            ->where('sent_at', '<=', $limit)          // conta do último envio (o retorno também atualiza sent_at)
            ->orderBy('sent_at')->limit(20)->get();
        $done = 0;
        foreach ($due as $t) {
            try {
                $this->writer->followUp($t);
                $done++;
            } catch (\Throwable $e) {
                SdrAction::log('erro', "Não preparou o retorno de {$t->name}: " . $e->getMessage(), $t->id);
            }
        }
        return $done;
    }
}

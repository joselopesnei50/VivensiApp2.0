<?php

namespace App\Jobs\Sdr;

use App\Models\Sdr\SdrAction;
use App\Services\Sdr\SdrAgent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Plano refeito com o ajuste do dono. Se o agente ainda não pesquisou
 * hoje, já sai pesquisando com o plano novo.
 */
class SdrProposePlanJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 1200;

    public function __construct(public ?string $feedback = null) {}

    public function handle(SdrAgent $agent): void
    {
        SdrAgent::markBusy('plano');
        try {
            $agent->ensurePlan($this->feedback ?: 'Refaça o plano da semana com os números atuais.');
            $researchedToday = SdrAction::where('type', 'pesquisa')->where('created_at', '>=', now()->startOfDay())
                ->where('summary', 'like', '%busca(s) feitas%')->exists();
            if (SdrAgent::enabled() && !$researchedToday) {
                SdrAgent::markBusy('rodada');
                $agent->daily();
            }
        } finally {
            SdrAgent::clearBusy();
        }
    }
}

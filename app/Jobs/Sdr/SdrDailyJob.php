<?php

namespace App\Jobs\Sdr;

use App\Services\Sdr\SdrAgent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Rodada do agente SDR: plano (se faltar), contatos novos, retornos,
 * pesquisa e resumo. Roda sozinha nos dias úteis, ao ligar o agente e
 * pelo botão "Rodar agora".
 */
class SdrDailyJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 1200;
    public int $uniqueFor = 1500;

    public function __construct(public bool $force = false) {}

    public function handle(SdrAgent $agent): void
    {
        if (!$this->force && !SdrAgent::enabled()) return;
        SdrAgent::markBusy('rodada');
        try {
            $agent->daily();
        } finally {
            SdrAgent::clearBusy();
        }
    }
}

<?php

namespace App\Jobs\Sdr;

use App\Services\Sdr\SdrAgent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Dia de trabalho do agente SDR: contatos novos, pesquisa do plano e resumo. */
class SdrDailyJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 1200;
    public int $uniqueFor = 3600;

    public function __construct(public bool $force = false) {}

    public function handle(SdrAgent $agent): void
    {
        if (!$this->force && !SdrAgent::enabled()) return;
        $agent->daily();
    }
}

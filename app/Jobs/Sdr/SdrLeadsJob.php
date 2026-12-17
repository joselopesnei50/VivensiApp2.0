<?php

namespace App\Jobs\Sdr;

use App\Services\Sdr\SdrAgent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A cada 2 horas no horário comercial: próximo passo dos contatos novos. */
class SdrLeadsJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 600;
    public int $uniqueFor = 900;

    public function handle(SdrAgent $agent): void
    {
        if (!SdrAgent::enabled()) return;
        $agent->leadsOnly();
    }
}

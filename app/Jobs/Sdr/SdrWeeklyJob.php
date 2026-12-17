<?php

namespace App\Jobs\Sdr;

use App\Services\Sdr\SdrAgent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Segunda de manhã: plano da semana + relatório da semana anterior. */
class SdrWeeklyJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 600;
    public int $uniqueFor = 3600;

    public function handle(SdrAgent $agent): void
    {
        if (!SdrAgent::enabled()) return;
        $agent->weekly();
    }
}

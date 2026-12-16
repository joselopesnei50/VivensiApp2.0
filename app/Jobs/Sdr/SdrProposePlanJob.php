<?php

namespace App\Jobs\Sdr;

use App\Models\Sdr\SdrAction;
use App\Services\Sdr\SdrPlanner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Plano novo pedido pela tela (com ou sem ajuste do dono). */
class SdrProposePlanJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 300;

    public function __construct(public ?string $feedback = null) {}

    public function handle(SdrPlanner $planner): void
    {
        try {
            $planner->propose($this->feedback);
        } catch (\Throwable $e) {
            SdrAction::log('erro', 'Plano da semana falhou: ' . $e->getMessage());
        }
    }
}

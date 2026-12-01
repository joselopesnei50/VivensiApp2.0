<?php

namespace App\Console\Commands;

use App\Services\Social\SocialAutoPlanner;
use Illuminate\Console\Command;

class SocialAutoPlan extends Command
{
    protected $signature   = 'social:auto-plan';
    protected $description = 'Gera (em fila) os posts automáticos de Instagram/Facebook que faltam na pauta. Nunca publica: ficam aguardando aprovação.';

    public function handle(SocialAutoPlanner $planner): int
    {
        try {
            $n = $planner->plan();
        } catch (\RuntimeException $e) {
            $this->warn($e->getMessage());
            return self::SUCCESS; // configuração incompleta não é falha do agendador
        }
        $this->info($n ? "{$n} post(s) enviado(s) para geração." : 'Pauta em dia (ou posts automáticos desligados).');
        return self::SUCCESS;
    }
}

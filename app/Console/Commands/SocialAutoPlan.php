<?php

namespace App\Console\Commands;

use App\Services\Social\SocialAutoPlanner;
use Illuminate\Console\Command;

class SocialAutoPlan extends Command
{
    protected $signature   = 'social:auto-plan';
    protected $description = 'Gera (em fila) os posts automáticos de Instagram/Facebook que faltam na pauta (Vivensi e organizações). Nunca publica: ficam aguardando aprovação.';

    public function handle(SocialAutoPlanner $planner): int
    {
        try {
            $n = $planner->plan();
            $this->info($n ? "Vivensi: {$n} post(s) enviado(s) para geração." : 'Vivensi: pauta em dia (ou posts automáticos desligados).');
        } catch (\RuntimeException $e) {
            $this->warn('Vivensi: ' . $e->getMessage()); // configuração incompleta não é falha do agendador
        }

        // organizações (painel do cliente), cada uma no seu limite semanal
        $orgs = $planner->planOrgs();
        $this->info("Organizações: {$orgs['posts']} post(s) enviado(s) para geração.");
        foreach ($orgs['erros'] as $tenantId => $msg) {
            $this->warn("Organização {$tenantId}: {$msg}");
        }
        return self::SUCCESS;
    }
}

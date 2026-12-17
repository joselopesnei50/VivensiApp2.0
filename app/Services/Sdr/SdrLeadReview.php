<?php

namespace App\Services\Sdr;

use App\Models\SalesLead;
use App\Models\SalesStage;
use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrPlan;
use App\Models\Sdr\SdrTarget;

/**
 * Contatos novos que chegaram (anúncio, site, WhatsApp, cadastro no funil):
 * o agente prepara o próximo passo de cada um, focado na dor da organização,
 * para quem ainda não tem um.
 */
class SdrLeadReview
{
    public function __construct(private SdrWriter $writer) {}

    public function run(?SdrPlan $plan): int
    {
        $closed = SalesStage::where('is_won', true)->orWhere('is_lost', true)->pluck('id');
        $leads = SalesLead::where('created_at', '>=', now()->subDays((int) config('sdr.lead_window_days')))
            ->whereNull('converted_tenant_id')
            ->whereNotIn('stage_id', $closed)
            ->whereNotIn('id', SdrTarget::whereNotNull('sales_lead_id')->select('sales_lead_id'))
            ->orderBy('id')->limit(20)->get();

        $done = 0;
        foreach ($leads as $lead) {
            $t = SdrTarget::firstOrCreate(['dedupe_key' => 'lead:' . $lead->id], [
                'kind' => 'lead',
                'name' => SdrAi::s($lead->company ?: $lead->name, 200) ?: 'Contato #' . $lead->id,
                'email' => $lead->email,
                'phone' => $lead->phone,
                'snippet' => SdrAi::s(trim(($lead->notes ?? '') . ($lead->next_step ? "\nPróximo passo anotado: " . $lead->next_step : '')), 600) ?: null,
                'score' => 70,
                'status' => 'novo',
                'source' => 'lead',
                'sales_lead_id' => $lead->id,
                'plan_id' => $plan?->id,
            ]);
            try {
                $this->writer->write($t, $plan);
                $done++;
            } catch (\Throwable $e) {
                SdrAction::log('erro', "Não preparou o próximo passo do contato {$t->name}: " . $e->getMessage(), $t->id);
            }
        }
        if ($done) SdrAction::log('abordagem', "{$done} contato(s) novo(s) com o próximo passo preparado.");
        return $done;
    }
}

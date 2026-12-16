<?php

namespace App\Services\Sdr;

use App\Models\SalesLead;
use App\Models\SalesLeadActivity;
use App\Models\SalesStage;
use App\Models\Sdr\SdrTarget;

/** Leva a organização abordada para o funil de vendas (uma vez só). */
class SdrCrm
{
    public function attach(SdrTarget $t, ?int $userId, string $what): ?SalesLead
    {
        if ($t->sales_lead_id && ($lead = SalesLead::find($t->sales_lead_id))) {
            SalesLeadActivity::create(['lead_id' => $lead->id, 'user_id' => $userId, 'type' => 'note_added', 'content' => mb_substr($what, 0, 1000)]);
            return $lead;
        }
        $stage = SalesStage::where('is_won', false)->where('is_lost', false)->orderBy('position')->first();
        if (!$stage) return null;
        $lead = SalesLead::create([
            'name' => mb_substr($t->name, 0, 120),
            'company' => mb_substr($t->name, 0, 120),
            'email' => $t->email,
            'phone' => $t->phone,
            'origin' => 'manual',
            'stage_id' => $stage->id,
            'position' => (int) SalesLead::where('stage_id', $stage->id)->max('position') + 1,
            'next_step' => 'Aguardar resposta da abordagem do agente SDR',
            'next_step_date' => now()->addDays(4)->toDateString(),
            'notes' => mb_substr("Origem: agente SDR (" . (SdrTarget::KINDS[$t->kind] ?? $t->kind) . ")."
                . ($t->website ? "\nSite: {$t->website}" : '') . ($t->city ? "\nCidade: {$t->city}" . ($t->uf ? "/{$t->uf}" : '') : ''), 0, 2000),
        ]);
        SalesLeadActivity::create(['lead_id' => $lead->id, 'user_id' => $userId, 'type' => 'created', 'content' => mb_substr($what, 0, 1000)]);
        $t->update(['sales_lead_id' => $lead->id]);
        return $lead;
    }
}

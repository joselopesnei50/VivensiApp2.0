<?php

namespace App\Services\Sdr;

use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrPlan;
use App\Models\Sdr\SdrTarget;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\EvolutionApiService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Relatórios do agente SDR: resumo curto pelo bot interno de WhatsApp e
 * relatório da semana por e-mail, para os super admins.
 */
class SdrNotifier
{
    public function whatsapp(string $text): int
    {
        $instance = (string) SystemSetting::getValue('bot_instance_name', '');
        if (!SystemSetting::getValue('bot_enabled', false) || $instance === '') return 0;
        $ctx = new \stdClass();
        $ctx->evolution_instance_name = $instance;
        $ctx->evolution_instance_token = null;
        $evo = new EvolutionApiService($ctx);
        $sent = 0;
        foreach ($this->admins() as $u) {
            $phone = preg_replace('/\D/', '', (string) $u->phone);
            if (strlen($phone) < 10) continue;
            if (strlen($phone) <= 11) $phone = '55' . $phone;
            try {
                $r = $evo->sendMessage($phone, $text);
                if (empty($r['error'])) $sent++;
            } catch (\Throwable $e) {
                Log::warning('SDR: WhatsApp do relatório falhou', ['user_id' => $u->id]);
            }
        }
        return $sent;
    }

    public function email(string $subject, string $text): int
    {
        $sent = 0;
        foreach ($this->admins() as $u) {
            if (!filter_var($u->email, FILTER_VALIDATE_EMAIL)) continue;
            try {
                Mail::raw($text, fn ($m) => $m->to($u->email)->subject($subject));
                $sent++;
            } catch (\Throwable $e) {
                Log::warning('SDR: e-mail do relatório falhou', ['user_id' => $u->id, 'erro' => $e->getMessage()]);
            }
        }
        return $sent;
    }

    public function daily(array $stats): void
    {
        $waiting = SdrTarget::where('status', 'preparado')->count();
        $replied = SdrTarget::where('status', 'respondeu')->where('updated_at', '>=', now()->subDay())->count();
        $lines = ["*Agente SDR · " . now()->format('d/m') . "*"];
        if (isset($stats['sem_plano'])) {
            $lines[] = 'Não pesquisei hoje: o plano da semana ainda não foi aprovado.';
        } else {
            $lines[] = "Pesquisei {$stats['buscas']} busca(s) e achei {$stats['encontradas']} organização(ões) nova(s); {$stats['qualificadas']} valem a pena.";
        }
        if (!empty($stats['leads'])) $lines[] = "Preparei o próximo passo de {$stats['leads']} contato(s) novo(s) que chegaram.";
        $lines[] = "Aguardando sua aprovação: {$waiting} abordagem(ns).";
        if ($replied) $lines[] = "Responderam nas últimas 24h: {$replied}.";
        $lines[] = route('admin.sdr.index');
        $text = implode("\n", $lines);
        $n = $this->whatsapp($text);
        SdrAction::log('relatorio', 'Resumo do dia' . ($n ? " enviado no WhatsApp ({$n})." : ' (WhatsApp do bot desligado; ficou só na tela).'));
    }

    public function weekly(?SdrPlan $plan): void
    {
        $since = now()->subDays(7);
        $rows = SdrTarget::where('created_at', '>=', $since)->get(['kind', 'status']);
        $sent = SdrTarget::where('sent_at', '>=', $since)->count();
        $replied = SdrTarget::where('status', 'respondeu')->where('updated_at', '>=', $since)->count();
        $text = "Relatório da semana do agente SDR\n\n"
            . "Organizações encontradas: " . $rows->count() . "\n"
            . "Qualificadas: " . $rows->where('status', '!=', 'descartado')->count() . "\n"
            . "Abordadas: {$sent}\n"
            . "Responderam: {$replied}\n"
            . "Aguardando sua aprovação: " . SdrTarget::where('status', 'preparado')->count() . "\n\n"
            . ($plan ? "Plano proposto para esta semana:\n{$plan->summary}\n\n" : '')
            . "Aprove o plano e as abordagens em: " . route('admin.sdr.index') . "\n";
        $n = $this->email('Agente SDR: relatório da semana', $text);
        $this->whatsapp("*Agente SDR*\nO plano desta semana está pronto para você aprovar.\n" . ($plan?->summary ?? '') . "\n" . route('admin.sdr.index'));
        SdrAction::log('relatorio', "Relatório da semana enviado por e-mail ({$n}).");
    }

    private function admins()
    {
        return User::withoutGlobalScopes()->where('role', 'super_admin')->get();
    }
}

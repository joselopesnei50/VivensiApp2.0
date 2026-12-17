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
        foreach (self::reportPhones() as $phone) {
            try {
                $r = $evo->sendMessage($phone, $text);
                if (empty($r['error'])) $sent++;
            } catch (\Throwable $e) {
                Log::warning('SDR: WhatsApp do relatório falhou', ['erro' => $e->getMessage()]);
            }
        }
        return $sent;
    }

    /**
     * Números que recebem os relatórios: os da tela do agente; senão o padrão
     * do config; senão o telefone dos super admins. Com DDI 55.
     */
    public static function reportPhones(): array
    {
        $raw = (string) SystemSetting::getValue('sdr_report_phones', '');
        if (trim($raw) === '') $raw = (string) config('sdr.report_phone');
        $list = trim($raw) !== '' ? preg_split('/[,;\n]+/', $raw)
            : User::withoutGlobalScopes()->where('role', 'super_admin')->get()->map(fn ($u) => (string) $u->phone)->all();
        $out = [];
        foreach ($list as $p) {
            $d = preg_replace('/\D/', '', (string) $p);
            if (strlen($d) < 10 || strlen($d) > 13) continue;
            if (strlen($d) <= 11) $d = '55' . $d;
            $out[$d] = true;
        }
        return array_slice(array_map('strval', array_keys($out)), 0, 5);   // chaves numéricas viram int
    }

    /** Para mostrar na tela: (16) 95782-9177. */
    public static function pretty(string $d): string
    {
        $d = preg_replace('/^55/', '', $d);
        return strlen($d) === 11 ? sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7))
            : (strlen($d) === 10 ? sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6)) : $d);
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
            $lines[] = 'Não pesquisei hoje: não consegui montar o plano da semana (veja a Atividade).';
        } else {
            $lines[] = "Pesquisei {$stats['buscas']} busca(s) e achei {$stats['encontradas']} organização(ões) nova(s); {$stats['qualificadas']} valem a pena.";
        }
        if (!empty($stats['leads'])) $lines[] = "Preparei o próximo passo de {$stats['leads']} contato(s) novo(s) que chegaram.";
        if (!empty($stats['retornos'])) $lines[] = "Preparei {$stats['retornos']} retorno(s) para quem ainda não respondeu.";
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
            . ($plan ? "Plano desta semana (já em uso; ajuste quando quiser):\n{$plan->summary}\n\n" : '')
            . "Aprove as abordagens em: " . route('admin.sdr.index') . "\n";
        $n = $this->email('Agente SDR: relatório da semana', $text);
        if ($plan) $this->whatsapp("*Agente SDR*\nPlano da semana em uso: {$plan->summary}\nSe quiser mudar algo, peça o ajuste na tela.\n" . route('admin.sdr.index'));
        SdrAction::log('relatorio', "Relatório da semana enviado por e-mail ({$n}).");
    }

    private function admins()
    {
        return User::withoutGlobalScopes()->where('role', 'super_admin')->get();
    }
}

<?php

namespace App\Services\AiCosts;

use App\Mail\AiLowBalanceMail;
use App\Models\AiBalanceSnapshot;
use App\Models\Notification;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Saldo pré-pago da DeepSeek: consulta, histórico e aviso de saldo baixo. */
class AiBalanceService
{
    private const LEVEL_KEY = 'ai_balance_alert_level';

    public function threshold(): float
    {
        $v = SystemSetting::getValue('ai_low_balance_usd');
        return is_numeric($v) ? (float) $v : (float) config('ai_costs.low_balance_usd');
    }

    public function latest(): ?AiBalanceSnapshot
    {
        return AiBalanceSnapshot::latest('id')->first();
    }

    /** Consulta o saldo, guarda e avisa se estiver baixo. Null se não deu para consultar. */
    public function refresh(): ?AiBalanceSnapshot
    {
        $key = trim((string) SystemSetting::getValue('deepseek_api_key'));
        if ($key === '') {
            return null;
        }

        try {
            $res = Http::timeout(15)->withToken($key)->acceptJson()->get('https://api.deepseek.com/user/balance');
        } catch (\Throwable $e) {
            Log::warning('Saldo da DeepSeek: sem conexão', ['erro' => $e->getMessage()]);
            return null;
        }

        $infos = collect($res->successful() ? $res->json('balance_infos') : []);
        $info  = $infos->firstWhere('currency', 'USD') ?? $infos->first();
        if (!$info || !is_numeric($info['total_balance'] ?? null)) {
            Log::warning('Saldo da DeepSeek: resposta inesperada', ['status' => $res->status()]);
            return null;
        }

        $snapshot = AiBalanceSnapshot::create([
            'currency' => $info['currency'],
            'balance'  => (float) $info['total_balance'],
        ]);

        if ($snapshot->currency === 'USD') {
            $this->alert($snapshot->balance);
        }
        return $snapshot;
    }

    /** Um aviso ao ficar baixo e outro ao zerar. Recarregou, volta ao normal. */
    public function alert(float $balance): void
    {
        $level = match (true) {
            $balance < 0.05                => 'empty',
            $balance < $this->threshold()  => 'low',
            default                        => 'ok',
        };
        $previous = (string) SystemSetting::getValue(self::LEVEL_KEY, 'ok');
        if ($level === $previous) {
            return;
        }
        SystemSetting::setValue(self::LEVEL_KEY, $level, 'ai');

        if ($level === 'ok' || ($level === 'low' && $previous === 'empty')) {
            return;
        }

        $amount = 'US$ ' . number_format($balance, 2, ',', '.');
        $title  = $level === 'empty' ? 'O saldo da IA acabou' : 'Saldo da IA está baixo';
        $body   = $level === 'empty'
            ? 'As funções com IA pararam (Bruno, Bruce, posts, blog). Recarregue a DeepSeek.'
            : "Restam {$amount} na DeepSeek. Sem saldo, o Bruno e as outras funções com IA param.";

        User::withoutGlobalScopes()->where('role', 'super_admin')->get(['id', 'name', 'email'])
            ->each(function ($user) use ($title, $body, $amount, $level) {
                try {
                    Notification::create([
                        'user_id' => $user->id, 'title' => $title, 'message' => $body,
                        'type' => 'error', 'link' => '/admin/custos-ia',
                    ]);
                    Mail::to($user->email)->send(new AiLowBalanceMail($title, $body, $amount, $level === 'empty'));
                } catch (\Throwable $e) {
                    Log::error('Aviso de saldo da IA não enviado', ['user_id' => $user->id, 'erro' => $e->getMessage()]);
                }
            });
    }
}

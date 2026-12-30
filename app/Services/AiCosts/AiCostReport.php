<?php

namespace App\Services\AiCosts;

use App\Models\AiBalanceSnapshot;
use App\Models\AiUsageLog;
use App\Models\SystemSetting;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Monta os números da tela "Custos de IA". */
class AiCostReport
{
    public const PERIODS = ['7' => '7 dias', '30' => '30 dias', '90' => '90 dias', 'mes' => 'Este mês'];

    public function __construct(private AiBalanceService $balance)
    {
    }

    public static function usdBrl(): float
    {
        $v = SystemSetting::getValue('ai_usd_brl');
        return is_numeric($v) && $v > 0 ? (float) $v : (float) config('whatsapp_pricing.usd_brl_rate', 5.50);
    }

    public function build(string $period): array
    {
        $period = isset(self::PERIODS[$period]) ? $period : '30';
        $end    = now()->endOfDay();
        $start  = $period === 'mes' ? now()->startOfMonth() : now()->subDays((int) $period - 1)->startOfDay();

        $base  = fn () => AiUsageLog::whereBetween('created_at', [$start, $end]);
        $sums  = 'COUNT(*) as calls, SUM(cost_usd) as cost, SUM(input_tokens + cached_tokens + output_tokens) as tokens';
        $total = $base()->selectRaw($sums . ', SUM(CASE WHEN status >= 400 THEN 1 ELSE 0 END) as failures')->first();
        $cost  = (float) $total->cost;

        $group = fn (string $col): Collection => $base()->selectRaw("{$col} as k, {$sums}, SUM(CASE WHEN status >= 400 THEN 1 ELSE 0 END) as failures")
            ->groupBy($col)->orderByDesc('cost')->orderByDesc('calls')->get()
            ->map(fn ($r) => [
                'key' => $r->k, 'calls' => (int) $r->calls, 'cost' => (float) $r->cost, 'tokens' => (int) $r->tokens,
                'failures' => (int) $r->failures, 'pct' => $cost > 0 ? $r->cost / $cost * 100 : 0,
            ]);

        $orgs  = $group('tenant_id');
        $names = Tenant::withoutGlobalScopes()->whereIn('id', $orgs->pluck('key')->filter())->pluck('name', 'id');
        $models = $group('model');

        return [
            'period'   => $period,
            'start'    => $start,
            'end'      => now(),
            'cost'     => $cost,
            'calls'    => (int) $total->calls,
            'tokens'   => (int) $total->tokens,
            'failures' => (int) $total->failures,
            'today'    => (float) AiUsageLog::where('created_at', '>=', now()->startOfDay())->sum('cost_usd'),
            'since'    => ($first = AiUsageLog::min('created_at')) ? Carbon::parse($first) : null,
            'features' => $group('feature')->map(fn ($r) => $r + ['label' => AiFeature::label($r['key'])]),
            'models'   => $models,
            'unpriced' => $models->filter(fn ($r) => $r['tokens'] > 0 && !AiPricing::hasPrice($r['key']))->pluck('key'),
            'orgs'     => $orgs->map(fn ($r) => $r + ['label' => $r['key'] ? ($names[$r['key']] ?? "Organização #{$r['key']}") : 'Vivensi (uso interno)']),
            'daily'    => $this->daily($start, $end),
            'balance'  => $this->balanceBox(),
            'outside'  => $this->outsideUse($start, $end),
            'rate'     => self::usdBrl(),
            'gemini_free' => AiPricing::geminiFree(),
        ];
    }

    private function daily(Carbon $start, Carbon $end): array
    {
        $rows = AiUsageLog::whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as d, model, SUM(cost_usd) as cost')->groupBy('d', 'model')->get();

        $days = [];
        for ($d = $start->copy()->startOfDay(); $d->lte(now()); $d->addDay()) {
            $days[] = $d->format('Y-m-d');
        }
        $series = [];
        foreach ($rows->pluck('model')->unique()->sort()->values() as $model) {
            $byDay = $rows->where('model', $model)->pluck('cost', 'd');
            $series[$model] = array_map(fn ($d) => round((float) ($byDay[$d] ?? 0), 5), $days);
        }
        return ['labels' => array_map(fn ($d) => substr($d, 8, 2) . '/' . substr($d, 5, 2), $days), 'series' => $series];
    }

    private function balanceBox(): array
    {
        $last = $this->balance->latest();

        // Média dos últimos 7 dias, ou desde o primeiro registro, se for mais recente
        $first = AiUsageLog::where('provider', 'deepseek')->min('created_at');
        $from  = now()->subDays(7);
        $days  = $first ? max(1, min(7, Carbon::parse($first)->diffInHours(now()) / 24)) : 1;
        $avg   = (float) AiUsageLog::where('provider', 'deepseek')->where('created_at', '>=', $from)->sum('cost_usd') / $days;

        return [
            'last'      => $last,
            'threshold' => $this->balance->threshold(),
            'low'       => $last && $last->currency === 'USD' && $last->balance < $this->balance->threshold(),
            'days_left' => $last && $last->currency === 'USD' && $avg > 0 ? (int) floor($last->balance / $avg) : null,
        ];
    }

    /**
     * Gasto que saiu da conta DeepSeek sem passar pela Vivensi (outro programa
     * com a mesma conta, chave vazada): queda do saldo menos o que registramos.
     */
    private function outsideUse(Carbon $start, Carbon $end): ?float
    {
        $snaps = AiBalanceSnapshot::where('currency', 'USD')->whereBetween('created_at', [$start, $end])->orderBy('id')->get(['balance', 'created_at']);
        if ($snaps->count() < 2) {
            return null;
        }
        $drops = 0.0;
        for ($i = 1; $i < $snaps->count(); $i++) {
            $drops += max(0, $snaps[$i - 1]->balance - $snaps[$i]->balance);
        }
        $tracked = (float) AiUsageLog::where('provider', 'deepseek')
            ->whereBetween('created_at', [$snaps->first()->created_at, $snaps->last()->created_at])->sum('cost_usd');
        $outside = $drops - $tracked;

        // Diferenças pequenas são arredondamento do saldo e atraso da DeepSeek
        return $outside > max(0.10, $tracked * 0.15) ? $outside : null;
    }
}

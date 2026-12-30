<?php

namespace App\Services\AiCosts;

use App\Models\SystemSetting;
use Carbon\CarbonInterface;

class AiPricing
{
    /** Nomes antigos e novos do mesmo modelo viram um só na tela e no preço. */
    public static function normalizeModel(string $model): string
    {
        $model = strtolower(trim(str_replace('models/', '', $model)));
        if (str_starts_with($model, 'deepseek')) {
            return str_contains($model, 'pro') ? 'deepseek-v4-pro' : 'deepseek-flash';
        }
        return $model === '' ? 'desconhecido' : $model;
    }

    public static function geminiFree(): bool
    {
        return (bool) SystemSetting::getValue('ai_gemini_free', config('ai_costs.gemini_free'));
    }

    public static function hasPrice(string $model): bool
    {
        if (str_starts_with($model, 'gemini') && self::geminiFree()) {
            return true;
        }
        return isset(config('ai_costs.prices')[$model]);
    }

    public static function isPeak(string $model, CarbonInterface $at): bool
    {
        if (!isset(config('ai_costs.prices')[$model]['peak'])) {
            return false;
        }
        $utc = $at->copy()->utc();
        if ($utc->isWeekend()) {
            return false;
        }
        foreach (config('ai_costs.deepseek_peak_utc', []) as [$from, $to]) {
            if ($utc->hour >= $from && $utc->hour < $to) {
                return true;
            }
        }
        return false;
    }

    /** @param array{input:int,cached:int,output:int,audio?:int} $tokens */
    public static function cost(string $model, array $tokens, bool $peak = false): float
    {
        $p = config('ai_costs.prices')[$model] ?? null;
        if (!$p || (str_starts_with($model, 'gemini') && self::geminiFree())) {
            return 0.0;
        }
        $rate = $peak && isset($p['peak']) ? $p['peak'] : $p;

        return ($tokens['input'] * $rate['input']
            + ($tokens['audio'] ?? 0) * ($rate['audio'] ?? $rate['input'])
            + $tokens['cached'] * $rate['cached']
            + $tokens['output'] * $rate['output']) / 1_000_000;
    }
}

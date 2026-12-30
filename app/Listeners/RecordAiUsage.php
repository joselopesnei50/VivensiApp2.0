<?php

namespace App\Listeners;

use App\Models\AiUsageLog;
use App\Services\AiCosts\AiBalanceService;
use App\Services\AiCosts\AiFeature;
use App\Services\AiCosts\AiPricing;
use App\Services\AiCosts\AiUsageContext;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\Log;

/**
 * Registra o consumo de toda chamada de IA feita pelo cliente HTTP do Laravel,
 * venha do DeepSeekService, do GeminiService ou de uma chamada direta.
 *
 * Guarda só números (tokens, custo, modelo, função, organização). Nunca o
 * conteúdo, nem a URL (a do Gemini pode levar a chave). Uma falha aqui jamais
 * pode derrubar a chamada de IA.
 */
class RecordAiUsage
{
    public function handle(ResponseReceived $event): void
    {
        try {
            $url  = $event->request->url();
            $host = (string) parse_url($url, PHP_URL_HOST);
            $path = (string) parse_url($url, PHP_URL_PATH);

            if ($host === 'api.deepseek.com' && str_ends_with($path, '/chat/completions')) {
                $this->deepSeek($event);
            } elseif ($host === 'generativelanguage.googleapis.com' && preg_match('#/models/([^/:]+):generateContent$#', $path, $m)) {
                $this->gemini($event, $m[1]);
            }
        } catch (\Throwable $e) {
            Log::warning('Consumo de IA não registrado', ['erro' => $e->getMessage()]);
        }
    }

    private function deepSeek(ResponseReceived $event): void
    {
        $res   = $event->response;
        $usage = $res->successful() ? (array) $res->json('usage') : [];
        $hit   = (int) ($usage['prompt_cache_hit_tokens'] ?? 0);

        $this->save('deepseek', (string) ($event->request->data()['model'] ?? ''), $res->status(), [
            'cached' => $hit,
            'input'  => (int) ($usage['prompt_cache_miss_tokens'] ?? max(0, (int) ($usage['prompt_tokens'] ?? 0) - $hit)),
            'output' => (int) ($usage['completion_tokens'] ?? 0),
        ]);

        // 402 = saldo acabou: avisa na hora, sem esperar a verificação de hora em hora
        if ($res->status() === 402) {
            app(AiBalanceService::class)->alert(0.0);
        }
    }

    private function gemini(ResponseReceived $event, string $model): void
    {
        $res    = $event->response;
        $usage  = $res->successful() ? (array) $res->json('usageMetadata') : [];
        $cached = (int) ($usage['cachedContentTokenCount'] ?? 0);
        $audio  = (int) collect($usage['promptTokensDetails'] ?? [])->where('modality', 'AUDIO')->sum('tokenCount');

        $this->save('gemini', $model, $res->status(), [
            'cached' => $cached,
            'audio'  => $audio,
            'input'  => max(0, (int) ($usage['promptTokenCount'] ?? 0) - $cached - $audio),
            'output' => (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0),
        ]);
    }

    private function save(string $provider, string $model, int $status, array $tokens): void
    {
        $model   = AiPricing::normalizeModel($model);
        $feature = AiFeature::detect();
        $peak    = AiPricing::isPeak($model, now());

        AiUsageLog::create([
            'tenant_id'     => AiFeature::isInternal($feature) ? null : (AiUsageContext::tenantId() ?? auth()->user()?->tenant_id),
            'provider'      => $provider,
            'model'         => $model,
            'feature'       => $feature,
            'input_tokens'  => $tokens['input'] + ($tokens['audio'] ?? 0),
            'cached_tokens' => $tokens['cached'],
            'output_tokens' => $tokens['output'],
            'peak'          => $peak,
            'status'        => $status,
            'cost_usd'      => AiPricing::cost($model, $tokens, $peak),
        ]);
    }
}

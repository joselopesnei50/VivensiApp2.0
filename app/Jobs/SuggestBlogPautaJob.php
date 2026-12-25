<?php

namespace App\Jobs;

use App\Services\Blog\BlogPautaPlanner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Botão "Sugerir temas agora": a IA monta a pauta fora da requisição. */
class SuggestBlogPautaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const CACHE_KEY = 'blog_pauta_suggesting';

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct()
    {
        $this->onQueue('ai');
    }

    public function handle(BlogPautaPlanner $planner): void
    {
        try {
            $n = $planner->suggest();
            Cache::put(self::CACHE_KEY.':result', ['ok' => true, 'n' => $n, 'at' => now()->toIso8601String()], now()->addHour());
        } finally {
            Cache::forget(self::CACHE_KEY);
        }
    }

    public function failed(\Throwable $e): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::put(self::CACHE_KEY.':result', ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300), 'at' => now()->toIso8601String()], now()->addHour());
        Log::error('Blog: sugestão de pauta falhou', ['error' => $e->getMessage()]);
    }
}

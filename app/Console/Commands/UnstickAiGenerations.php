<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Models\ScheduledPost;
use Illuminate\Console\Command;

/**
 * Destrava gerações com IA que ficaram paradas (trabalhador interrompido no
 * meio): posts automáticos de redes sociais em "generating" e posts do blog
 * em "gerando" há muito tempo passam a "erro", com o botão "Tentar de novo".
 */
class UnstickAiGenerations extends Command
{
    protected $signature   = 'ia:destravar {--minutos=15}';
    protected $description = 'Marca como erro as gerações com IA (redes sociais e blog) e as publicações paradas há muito tempo.';

    public function handle(): int
    {
        $limit = now()->subMinutes(max(5, (int) $this->option('minutos')));

        $social = ScheduledPost::withoutGlobalScopes()
            ->where('origin', 'auto')->where('status', 'generating')
            ->where('updated_at', '<', $limit)
            ->update([
                'status'        => 'gen_error',
                'error_message' => 'A geração demorou demais e foi interrompida. Clique em "Tentar de novo".',
                'updated_at'    => now(),
            ]);

        $blog = Post::query()->where('ai_status', 'gerando')->where('updated_at', '<', $limit->copy()->subMinutes(5))
            ->update([
                'ai_status' => 'erro',
                'ai_notes'  => 'A geração demorou demais e foi interrompida. Clique em "Tentar de novo".',
            ]);

        // publicação interrompida no meio (qualquer organização): vira falha,
        // com aviso para conferir na rede antes de tentar de novo
        $pub = ScheduledPost::withoutGlobalScopes()
            ->where('status', 'publishing')
            ->where('updated_at', '<', $limit)
            ->update([
                'status'        => 'failed',
                'error_message' => 'A publicação foi interrompida. Confira no Facebook/Instagram se o post saiu antes de tentar de novo.',
                'updated_at'    => now(),
            ]);

        if ($social || $blog || $pub) {
            $this->info("Destravados: {$social} post(s) automático(s), {$blog} do blog, {$pub} publicação(ões) interrompida(s).");
        }
        return self::SUCCESS;
    }
}

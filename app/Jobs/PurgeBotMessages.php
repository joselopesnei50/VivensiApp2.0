<?php

namespace App\Jobs;

use App\Services\EvolutionApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Apaga "para todos" as mensagens de uma troca com o bot de gestão interna
 * (o que o cliente digitou + a resposta do bot).
 *
 * DESATIVADO em 2026-12-06: o bot nao agenda mais este job (o WhatsApp nao
 * deixa apagar o que o cliente digitou). A classe fica so para os jobs que
 * ja estavam na fila no deploy terminarem sem erro. Pode ser removida depois.
 */
class PurgeBotMessages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 30;

    /**
     * @param  array<int, array{id:?string, remoteJid:?string, fromMe:bool, participant:?string}>  $keys
     */
    public function __construct(
        public string $instanceName,
        public array $keys,
    ) {}

    public function handle(): void
    {
        $context = new \stdClass;
        $context->evolution_instance_name = $this->instanceName;
        $context->evolution_instance_token = null;
        $evo = new EvolutionApiService($context);

        foreach ($this->keys as $key) {
            if (! empty($key['id']) && ! empty($key['remoteJid'])) {
                $evo->deleteMessageForEveryone($key);
            }
        }
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/** Gera as chaves dos avisos no celular. Rode uma vez e cole as linhas no .env. */
class PushVapidKeys extends Command
{
    protected $signature = 'push:vapid';

    protected $description = 'Gera as chaves VAPID dos avisos no celular (cole as linhas no .env).';

    public function handle(): int
    {
        if (filled(config('webpush.public_key'))) {
            $this->warn('Já existem chaves no .env. Gerar outras desliga os avisos de todos os aparelhos (cada pessoa precisará ligar de novo).');
            if (! $this->confirm('Gerar novas chaves mesmo assim?', false)) {
                return self::SUCCESS;
            }
        }
        $keys = VAPID::createVapidKeys();
        $this->line('');
        $this->info('Cole estas duas linhas no final do arquivo .env do servidor:');
        $this->line('');
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->line('');
        $this->info('Depois rode: php artisan config:cache && sudo php artisan horizon:terminate');

        return self::SUCCESS;
    }
}

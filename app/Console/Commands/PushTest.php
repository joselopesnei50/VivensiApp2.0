<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Push\PushService;
use Illuminate\Console\Command;

/** Manda um aviso de teste para os aparelhos de uma pessoa. */
class PushTest extends Command
{
    protected $signature = 'push:test {email : E-mail da pessoa}';

    protected $description = 'Envia um aviso de teste para o celular de uma pessoa.';

    public function handle(PushService $push): int
    {
        if (! PushService::configured()) {
            $this->error('As chaves ainda não estão no .env. Rode: php artisan push:vapid');

            return self::FAILURE;
        }
        $user = User::withoutGlobalScopes()->where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('Usuário não encontrado.');

            return self::FAILURE;
        }
        $n = $push->sendToUser($user->id, ['title' => 'Teste da Vivensi', 'body' => 'Se você está vendo isto, os avisos no celular funcionam.', 'url' => '/dashboard', 'tag' => 'teste']);
        $n ? $this->info("Aviso enviado para {$n} aparelho(s).") : $this->warn('Nenhum aparelho com avisos ligados para essa pessoa.');

        return self::SUCCESS;
    }
}

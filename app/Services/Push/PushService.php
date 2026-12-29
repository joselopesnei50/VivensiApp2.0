<?php

namespace App\Services\Push;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** Envia avisos para os aparelhos de um usuário (Web Push). */
class PushService
{
    public static function configured(): bool
    {
        return filled(config('webpush.public_key')) && filled(config('webpush.private_key'));
    }

    /** Fábrica separada para os testes poderem trocar o envio. */
    public function client(): WebPush
    {
        // Sem GMP/BCMath a biblioteca solta um "notice" só recomendando instalar (funciona igual,
        // um pouco mais devagar). O Laravel transformaria isso em erro: ignora só essa mensagem.
        set_error_handler(fn (int $no, string $msg) => $no === E_USER_NOTICE && str_contains($msg, 'GMP or BCMath'), E_USER_NOTICE);
        try {
            return $this->makeClient();
        } finally {
            restore_error_handler();
        }
    }

    private function makeClient(): WebPush
    {
        return new WebPush([
            'VAPID' => [
                'subject' => config('webpush.subject'),
                'publicKey' => config('webpush.public_key'),
                'privateKey' => config('webpush.private_key'),
            ],
        ], ['TTL' => (int) config('webpush.ttl', 86400), 'urgency' => 'normal'], 20);
    }

    /**
     * @param  array{title:string, body:string, url?:string, tag?:string}  $payload
     * @return int aparelhos que receberam
     */
    public function sendToUser(int $userId, array $payload): int
    {
        if (! self::configured()) {
            return 0;
        }
        $subs = PushSubscription::where('user_id', $userId)->get();
        if ($subs->isEmpty()) {
            return 0;
        }

        $json = json_encode([
            'title' => mb_substr(trim($payload['title']), 0, 80),
            'body' => mb_substr(trim(strip_tags($payload['body'] ?? '')), 0, 180),
            'url' => self::safeUrl($payload['url'] ?? null),
            'tag' => $payload['tag'] ?? null,
            'icon' => '/img/app/icon-192.png',
            'badge' => '/img/app/badge-96.png',
            // número no ícone do app (iPhone e app no computador; o Android mostra só a bolinha)
            'unread' => self::unreadFor($userId),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $client = $this->client();
        $byEndpoint = [];
        foreach ($subs as $s) {
            $client->queueNotification(Subscription::create([
                'endpoint' => $s->endpoint,
                'publicKey' => $s->public_key,
                'authToken' => $s->auth_token,
                'contentEncoding' => $s->content_encoding ?: 'aes128gcm',
            ]), $json);
            $byEndpoint[$s->endpoint] = $s;
        }

        $ok = 0;
        foreach ($client->flush() as $report) {
            $sub = $byEndpoint[$report->getEndpoint()] ?? null;
            if (! $sub) {
                continue;
            }
            if ($report->isSuccess()) {
                $sub->forceFill(['last_sent_at' => now()])->saveQuietly();
                $ok++;
            } elseif ($report->isSubscriptionExpired()) {
                // aparelho desinstalou o app ou desligou os avisos
                $sub->delete();
            } else {
                Log::warning('Push: falha ao enviar', ['subscription_id' => $sub->id, 'reason' => mb_substr((string) $report->getReason(), 0, 300)]);
            }
        }

        return $ok;
    }

    /** Só links do próprio sistema; o resto vira o painel. */
    /** Avisos não lidos da pessoa (para o número no ícone do app). */
    public static function unreadFor(int $userId): ?int
    {
        try {
            return \App\Models\Notification::where('user_id', $userId)->unread()->count();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function safeUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '/dashboard';
        }
        $base = rtrim((string) config('app.url'), '/');
        if ($base !== '' && str_starts_with($url, $base)) {
            $url = substr($url, strlen($base)) ?: '/';
        }

        return (str_starts_with($url, '/') && ! str_starts_with($url, '//')) ? $url : '/dashboard';
    }
}

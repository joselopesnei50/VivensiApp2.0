<?php

/*
 * Notificações no celular (Web Push) do app Vivensi.
 * As chaves são geradas uma vez no servidor com: php artisan push:vapid
 */
return [
    'public_key' => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),
    'subject' => env('VAPID_SUBJECT', 'mailto:'.env('MAIL_FROM_ADDRESS', 'contato@vivensi.app.br')),
    // por quanto tempo o serviço de push guarda o aviso se o celular estiver desligado
    'ttl' => (int) env('VAPID_TTL', 86400),
];

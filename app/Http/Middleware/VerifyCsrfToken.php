<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        '/compartilhar',           // vem do menu Compartilhar do celular; só redireciona
        '/api/whatsapp/webhook',
        '/api/whatsapp/bot',       // Bot de Gestão Interna
        '/api/webhooks/asaas',
        '/api/abacatepay/webhook', // AbacatePay
        '/lp/*/lead',
        '/validar-recibo',
        '/openpix/webhook',
        '/social/facebook/deauthorize',   // Meta OAuth deauthorize callback
        '/social/facebook/data-deletion', // Meta data deletion callback
        '/api/whatsapp/cloud-webhook',    // Meta WhatsApp Business Cloud API webhook
        '/email/descadastro/*/1-clique',  // RFC 8058: POST do provedor de e-mail, sem sessão
    ];
}

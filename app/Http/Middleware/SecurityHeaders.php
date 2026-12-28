<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (method_exists($response, 'header')) {
            $response->header('X-Frame-Options', 'SAMEORIGIN');
            $response->header('X-XSS-Protection', '1; mode=block');
            $response->header('X-Content-Type-Options', 'nosniff');
            // Referrer-Policy: só define o default se nenhum middleware de rota
            // (ex.: NoReferrerPolicy nas rotas com token) já tiver definido um
            // valor mais restritivo. Global middleware roda no wrap DEPOIS do
            // route middleware — sem esse guard, ele sobrescreveria o
            // no-referrer que a rota específica pediu.
            if (!$response->headers->has('Referrer-Policy')) {
                $response->header('Referrer-Policy', 'strict-origin-when-cross-origin');
            }
            $response->header('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
            $response->header('Content-Security-Policy', $this->buildCsp());
            // microphone=(self) libera gravação de audio no chat WhatsApp e
            // camera=(self) libera o leitor de carteirinhas da chamada
            // (Permissions-Policy `()` vazio bloqueia inclusive o proprio site,
            // resultando em Permission denied no getUserMedia). Sites de fora
            // continuam sem acesso, e o navegador ainda pede permissão à pessoa.
            $response->header('Permissions-Policy', 'geolocation=(), microphone=(self), camera=(self), payment=()');
        }

        return $response;
    }

    private function buildCsp(): string
    {
        // Build WebSocket origin from broadcasting config (Soketi/Reverb self-hosted)
        $wsHost   = config('broadcasting.connections.pusher.options.host', '127.0.0.1');
        $wsPort   = config('broadcasting.connections.pusher.options.port', 6001);
        $wsScheme = (config('broadcasting.connections.pusher.options.scheme', 'http') === 'https') ? 'wss' : 'ws';
        $wsOrigin = "{$wsScheme}://{$wsHost}:{$wsPort}";

        $directives = [
            "default-src 'self'",
            "script-src 'self' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://www.googletagmanager.com https://connect.facebook.net 'unsafe-inline'",
            "style-src 'self' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com 'unsafe-inline'",
            "font-src 'self' https://fonts.gstatic.com https://fonts.googleapis.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net",
            "img-src 'self' data: blob: https:",
            "connect-src 'self' {$wsOrigin} https://viacep.com.br https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com https://www.facebook.com https://connect.facebook.net",
            // Vídeos e mapas embutidos (aulas da Academy, vídeo da home, landing pages, Destine IR).
            // Sem esta linha o navegador caía em default-src 'self' e bloqueava todo player externo.
            "frame-src 'self' https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com https://www.google.com https://maps.google.com https://www.googletagmanager.com",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self' https://abacatepay.com https://*.abacatepay.com", // checkout redireciona para a AbacatePay
        ];

        return implode('; ', $directives) . ';';
    }
}

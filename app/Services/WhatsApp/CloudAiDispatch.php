<?php

namespace App\Services\WhatsApp;

use App\Jobs\ProcessWhatsappAiResponse;
use App\Models\WhatsappChat;
use App\Models\WhatsappConfig;

/**
 * Decide se uma mensagem recebida pela Cloud API vai para o bot (Bruno no
 * tenant comercial, Bruce nos demais) e despacha a resposta.
 *
 * Saiu de dentro do ProcessCloudApiWebhook para ser usado também depois que
 * um áudio é baixado e transcrito (DownloadCloudMediaJob).
 */
class CloudAiDispatch
{
    /** Bot ativo e livre para responder esta conversa? */
    public static function botCanReply(int $tenantId, WhatsappChat $chat): ?WhatsappConfig
    {
        $config = WhatsappConfig::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();

        if (! $config
            || ! $config->ai_enabled
            || ! $chat->is_bot_active
            || $chat->assigned_to !== null
            || $chat->opt_out_at
            || $chat->blocked_at) {
            return null;
        }

        return $config;
    }

    /** Despacha a resposta da IA para um texto legível (não para marcadores como "[imagem]"). */
    public static function dispatchText(int $tenantId, WhatsappChat $chat, string $content): bool
    {
        $content = trim($content);
        if ($content === '' || $content[0] === '[') {
            return false;
        }
        $config = self::botCanReply($tenantId, $chat);
        if (! $config) {
            return false;
        }
        ProcessWhatsappAiResponse::dispatch((int) $config->id, (int) $chat->id, $content);

        return true;
    }
}

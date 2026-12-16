<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappChat;
use App\Models\WhatsappInstance;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mídia recebida pela API oficial do WhatsApp (Cloud API).
 *
 * O webhook da Meta não traz o arquivo: traz só um ID de mídia. Para tocar o
 * áudio, ver a foto ou transcrever, é preciso pedir à Graph API a URL
 * temporária desse ID e baixar o arquivo com o token do número. Antes disso
 * não era feito: o painel recebia o ID como se fosse um endereço e o áudio
 * não tocava nem podia ser transcrito.
 *
 * O arquivo fica no disco privado (storage/app/whatsapp-inbound/{tenant}/...)
 * e só é entregue pela rota autenticada /whatsapp/media/{id}, conferindo o
 * tenant. É conteúdo da entidade: nada vai para pasta pública.
 */
class CloudMediaStore
{
    /** Limite de arquivo guardado (WhatsApp: áudio e vídeo até 16 MB). */
    public const MAX_BYTES = 25 * 1024 * 1024;

    /** Hosts aceitos para a URL de download (o token vai junto na requisição). */
    private const ALLOWED_HOST_SUFFIXES = ['.fbsbx.com', '.facebook.com', '.fbcdn.net', '.whatsapp.net'];

    private const EXT = [
        'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac', 'audio/amr' => 'amr',
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'video/mp4' => 'mp4', 'video/3gpp' => '3gp',
        'application/pdf' => 'pdf',
    ];

    /** media_path guarda um ID de mídia da Cloud API (só dígitos), não uma URL. */
    public static function isCloudMediaId(?string $value): bool
    {
        return is_string($value) && preg_match('/^\d{5,30}$/', $value) === 1;
    }

    /** Mensagem tem mídia que esta classe sabe entregar (já guardada ou ainda por baixar). */
    public static function servable(WhatsappMessage $message): bool
    {
        return ! empty($message->media_storage_path) || self::isCloudMediaId($message->media_path);
    }

    /**
     * Garante o arquivo no disco privado. Idempotente: se já baixou, não
     * baixa de novo. Retorna false quando não dá (ID inválido, token
     * ausente, mídia expirada na Meta, arquivo grande demais).
     */
    public function ensureStored(WhatsappMessage $message): bool
    {
        if ($message->media_storage_path && Storage::disk('local')->exists($message->media_storage_path)) {
            return true;
        }
        if (! self::isCloudMediaId($message->media_path)) {
            return false;
        }

        $instance = $this->instanceFor($message);
        if (! $instance || empty($instance->graph_access_token)) {
            return false;
        }
        $token = (string) $instance->graph_access_token;
        $version = config('whatsapp.meta_api_version', 'v22.0');

        try {
            $meta = Http::withToken($token)->timeout(15)
                ->get("https://graph.facebook.com/{$version}/{$message->media_path}");
            if (! $meta->successful()) {
                Log::warning('CloudMediaStore: Graph não devolveu a mídia', [
                    'message_id' => $message->id, 'status' => $meta->status(),
                ]);

                return false;
            }

            $url = (string) $meta->json('url', '');
            $mime = strtolower(trim(explode(';', (string) $meta->json('mime_type', ''))[0]));
            $size = (int) $meta->json('file_size', 0);

            if (! $this->allowedUrl($url) || $size > self::MAX_BYTES) {
                Log::warning('CloudMediaStore: URL recusada ou arquivo grande demais', [
                    'message_id' => $message->id, 'size' => $size,
                ]);

                return false;
            }

            $file = Http::withToken($token)->timeout(30)->get($url);
            $body = $file->successful() ? $file->body() : '';
            if ($body === '' || strlen($body) > self::MAX_BYTES) {
                return false;
            }

            $ext = self::EXT[$mime] ?? 'bin';
            $path = 'whatsapp-inbound/'.(int) $message->tenant_id.'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$ext;
            Storage::disk('local')->put($path, $body);

            $message->forceFill([
                'media_storage_path' => $path,
                'media_mime' => $mime !== '' ? $mime : null,
            ])->save();

            return true;
        } catch (\Throwable $e) {
            Log::warning('CloudMediaStore: falha ao baixar mídia', [
                'message_id' => $message->id, 'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /** Conteúdo do arquivo guardado (baixa antes, se preciso). */
    public function bytes(WhatsappMessage $message): ?string
    {
        if (! $this->ensureStored($message)) {
            return null;
        }

        return Storage::disk('local')->get($message->media_storage_path);
    }

    /**
     * Número (instância Cloud) que recebeu a mensagem — sempre do MESMO
     * tenant da mensagem. Nunca usa o token de outra organização.
     */
    private function instanceFor(WhatsappMessage $message): ?WhatsappInstance
    {
        $chat = WhatsappChat::withoutGlobalScopes()->find($message->chat_id);
        if (! $chat || (int) $chat->tenant_id !== (int) $message->tenant_id) {
            return null;
        }

        $q = WhatsappInstance::withoutGlobalScopes()
            ->where('tenant_id', $message->tenant_id)
            ->where('provider', WhatsappInstance::PROVIDER_CLOUD_API);

        if ($chat->whatsapp_instance_id) {
            $own = (clone $q)->whereKey($chat->whatsapp_instance_id)->first();
            if ($own) {
                return $own;
            }
        }

        return $q->where('is_active', true)->orderByDesc('id')->first();
    }

    private function allowedUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach (self::ALLOWED_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }
}

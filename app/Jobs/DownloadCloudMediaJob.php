<?php

namespace App\Jobs;

use App\Models\WhatsappChat;
use App\Models\WhatsappMessage;
use App\Services\Messaging\AudioTranscriptionService;
use App\Services\WhatsApp\CloudAiDispatch;
use App\Services\WhatsApp\CloudMediaStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/**
 * Baixa a mídia de uma mensagem recebida pela Cloud API e, se for áudio de
 * uma conversa atendida pelo bot, transcreve e deixa o bot responder ao que
 * a pessoa falou. Em conversa atendida por humano, a transcrição fica no
 * botão "Transcrever áudio" (sob demanda, sem custo automático).
 */
class DownloadCloudMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [15, 60];

    public function __construct(public int $messageId) {}

    public function handle(CloudMediaStore $store, AudioTranscriptionService $stt): void
    {
        $message = WhatsappMessage::withoutGlobalScopes()->find($this->messageId);
        if (! $message || ! $store->ensureStored($message)) {
            return;
        }

        if ($message->type !== 'audio') {
            return;
        }

        $chat = WhatsappChat::withoutGlobalScopes()->find($message->chat_id);
        if (! $chat || (int) $chat->tenant_id !== (int) $message->tenant_id) {
            return;
        }
        if (! CloudAiDispatch::botCanReply((int) $message->tenant_id, $chat)) {
            return;
        }

        if (empty($message->transcription)) {
            $bytes = Storage::disk('local')->get($message->media_storage_path);
            $result = $stt->transcribe(base64_encode((string) $bytes), $message->media_mime ?: 'audio/ogg');
            if ($result['error'] !== null) {
                return;
            }
            $message->update(['transcription' => $result['text']]);
        }

        $text = trim((string) $message->transcription);
        if ($text === '' || $text === '[inaudível]') {
            return;
        }

        // Só responde se este áudio ainda é a última mensagem que a pessoa
        // mandou: se ela já escreveu depois, o bot responde àquela.
        $latestInbound = WhatsappMessage::withoutGlobalScopes()
            ->where('chat_id', $chat->id)
            ->where('direction', 'inbound')
            ->max('id');
        if ((int) $latestInbound !== (int) $message->id) {
            return;
        }

        CloudAiDispatch::dispatchText((int) $message->tenant_id, $chat, $text);
    }
}

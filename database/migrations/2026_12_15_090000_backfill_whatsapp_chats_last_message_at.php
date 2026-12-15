<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Disparos antigos gravavam a mensagem mas não atualizavam
 * whatsapp_chats.last_message_at, e a conversa ficava no fim da caixa de
 * entrada (ou fora dela, acima de 200 conversas). Acerta a data pela última
 * mensagem de cada conversa, só quando ela é mais nova. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('whatsapp_chats')
            ->select('id', 'last_message_at')
            ->orderBy('id')
            ->chunkById(500, function ($chats) {
                $ultimas = DB::table('whatsapp_messages')
                    ->whereIn('chat_id', $chats->pluck('id'))
                    ->groupBy('chat_id')
                    ->select('chat_id', DB::raw('MAX(created_at) as ultima'))
                    ->pluck('ultima', 'chat_id');

                foreach ($chats as $c) {
                    $ultima = $ultimas[$c->id] ?? null;
                    if ($ultima && (!$c->last_message_at || $ultima > $c->last_message_at)) {
                        DB::table('whatsapp_chats')->where('id', $c->id)->update(['last_message_at' => $ultima]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Só corrige datas; nada a desfazer.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat do site: de onde a conversa veio (link /conversar?origem=...) e,
 * quando veio de uma campanha de e-mail do Super Admin, qual campanha e
 * qual destinatário clicou. É o que deixa o Bruno reconhecer o lead e o
 * relatório da campanha mostrar conversas e reuniões.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_chat_conversations', function (Blueprint $table) {
            $table->string('origin', 30)->nullable()->after('source');
            $table->unsignedBigInteger('email_campaign_id')->nullable()->after('origin')->index();
            $table->unsignedBigInteger('email_campaign_recipient_id')->nullable()->after('email_campaign_id')->index();
        });

        // Destinatário que respondeu à campanha (chat do site ou WhatsApp com o código)
        Schema::table('email_campaign_recipients', function (Blueprint $table) {
            $table->timestamp('engaged_at')->nullable()->after('clicked_at');
            $table->string('engaged_channel', 20)->nullable()->after('engaged_at');
        });
    }

    public function down(): void
    {
        Schema::table('email_campaign_recipients', function (Blueprint $table) {
            $table->dropColumn(['engaged_at', 'engaged_channel']);
        });

        Schema::table('web_chat_conversations', function (Blueprint $table) {
            $table->dropIndex(['email_campaign_id']);
            $table->dropIndex(['email_campaign_recipient_id']);
            $table->dropColumn(['origin', 'email_campaign_id', 'email_campaign_recipient_id']);
        });
    }
};

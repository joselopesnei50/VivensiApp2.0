<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guarda de qual anúncio (clique para o WhatsApp) a conversa veio.
 * Preenchido pelo webhook da Cloud API a partir do bloco `referral`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_chats', function (Blueprint $table) {
            if (! Schema::hasColumn('whatsapp_chats', 'ad_referral')) {
                $table->json('ad_referral')->nullable();
            }
            if (! Schema::hasColumn('whatsapp_chats', 'ad_referral_at')) {
                $table->timestamp('ad_referral_at')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_chats', function (Blueprint $table) {
            if (Schema::hasColumn('whatsapp_chats', 'ad_referral_at')) {
                $table->dropIndex(['ad_referral_at']);
                $table->dropColumn('ad_referral_at');
            }
            if (Schema::hasColumn('whatsapp_chats', 'ad_referral')) {
                $table->dropColumn('ad_referral');
            }
        });
    }
};

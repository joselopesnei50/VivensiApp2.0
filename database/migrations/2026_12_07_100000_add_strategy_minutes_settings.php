<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sala de Estratégia — atas por e-mail e reunião mensal automática.
 *
 * tenants.strategy_ata_emails     lista de e-mails que recebem a ata (vazia = e-mail
 *                                 do relatório semanal ou administrador)
 * tenants.strategy_monthly_*      reunião automática na 1ª segunda-feira do mês
 * strategy_sessions.ata_sent_at   quando a ata foi enviada pela última vez
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->json('strategy_ata_emails')->nullable();
            $table->boolean('strategy_monthly_enabled')->default(false);
            $table->string('strategy_monthly_agenda', 500)->nullable();
        });

        Schema::table('strategy_sessions', function (Blueprint $table) {
            $table->timestamp('ata_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['strategy_ata_emails', 'strategy_monthly_enabled', 'strategy_monthly_agenda']);
        });

        Schema::table('strategy_sessions', function (Blueprint $table) {
            $table->dropColumn('ata_sent_at');
        });
    }
};

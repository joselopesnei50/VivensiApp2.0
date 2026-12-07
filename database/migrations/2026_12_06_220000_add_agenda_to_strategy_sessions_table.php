<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sala de Estratégia: pauta escrita pelo gestor ao convocar a reunião.
 * Nula = reunião geral (diagnóstico do momento), como antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_sessions', function (Blueprint $table) {
            $table->text('agenda')->nullable()->after('trigger_type');
        });
    }

    public function down(): void
    {
        Schema::table('strategy_sessions', function (Blueprint $table) {
            $table->dropColumn('agenda');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Posts automáticos no painel do cliente: a configuração de cada
 * organização (ligado, dias e horários, visual, conta Meta) em JSON.
 * A configuração da Vivensi (Super Admin) continua em system_settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_auto_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->unique();
            $table->boolean('enabled')->default(false)->index();
            $table->json('settings')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_auto_settings');
    }
};

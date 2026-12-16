<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Banco de fotos da organização para as artes dos posts automáticos.
 * Os arquivos ficam no disco privado; só a arte final (desenhada) vai para
 * a pasta pública, na hora de publicar. Cada envio registra quem confirmou
 * ter autorização de uso de imagem das pessoas nas fotos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('social_photos')) {
            return;
        }
        Schema::create('social_photos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('path', 255);
            $table->unsignedInteger('width')->default(0);
            $table->unsignedInteger('height')->default(0);
            $table->string('label', 120)->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->unsignedBigInteger('consent_by')->nullable();
            $table->unsignedInteger('use_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_photos');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            // Dados da capa (categoria, título curto, subtítulo, ilustração), para gerar de novo
            $table->json('cover_meta')->nullable()->after('image');
            // null = pronto; 'gerando' = a IA está escrevendo; 'erro' = falhou
            $table->string('ai_status', 20)->nullable()->after('cover_meta');
            // Pontos que o revisor da IA pede para conferir (leis, prazos, valores) ou o erro
            $table->text('ai_notes')->nullable()->after('ai_status');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['cover_meta', 'ai_status', 'ai_notes']);
        });
    }
};

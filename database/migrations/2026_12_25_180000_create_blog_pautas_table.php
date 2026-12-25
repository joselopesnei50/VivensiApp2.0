<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pauta do blog: temas sugeridos pela IA (ou criados à mão), cada um com data
 * de publicação. Caminho: sugerida → aprovada → escrevendo → rascunho →
 * agendada (texto aprovado) → publicada. Só "agendada" vai ao ar sozinha.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blog_pautas')) {
            return;
        }

        Schema::create('blog_pautas', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('keyword', 120)->nullable();
            $table->text('angle')->nullable();          // promessa / ângulo do texto
            $table->json('questions')->nullable();      // perguntas reais do leitor
            $table->text('reason')->nullable();         // por que este tema agora
            $table->dateTime('scheduled_for');
            $table->string('status', 16)->default('sugerida');
            $table->string('source', 12)->default('ia'); // ia | manual
            $table->foreignId('post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('text_approved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'scheduled_for']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_pautas');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orientações da Noêmia por caso (etapa 3). Guarda o que a IA respondeu,
 * quem pediu e quando — a IA recebeu só o código e dados estruturados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficiary_case_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('beneficiary_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('orientacao');
            $table->json('passos')->nullable();
            $table->string('atencao', 500)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'beneficiary_id']);
            $table->foreign('beneficiary_id')->references('id')->on('beneficiaries')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiary_case_reviews');
    }
};

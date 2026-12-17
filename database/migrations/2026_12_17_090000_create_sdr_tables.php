<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agente SDR da Vivensi (super admin): plano semanal, organizações
 * encontradas/qualificadas com a abordagem preparada, e o registro de tudo
 * o que o agente fez. São dados de prospecção da própria Vivensi, não de
 * clientes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sdr_plans')) {
            Schema::create('sdr_plans', function (Blueprint $table) {
                $table->id();
                $table->date('week_start')->index();
                $table->string('status', 20)->default('proposto'); // proposto | aprovado | substituido
                $table->text('summary')->nullable();
                $table->json('content')->nullable();
                $table->text('feedback')->nullable();             // ajuste pedido pelo dono
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('sdr_targets')) {
            Schema::create('sdr_targets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('plan_id')->nullable()->index();
                $table->string('kind', 12)->index();              // ong | orgao | lead
                $table->string('name', 200);
                $table->string('dedupe_key', 191)->unique();
                $table->string('cnpj', 20)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('uf', 2)->nullable();
                $table->string('website', 255)->nullable();
                $table->string('email', 191)->nullable();
                $table->string('phone', 40)->nullable();
                $table->text('snippet')->nullable();
                $table->json('areas')->nullable();
                $table->unsignedTinyInteger('score')->default(0);
                $table->json('score_reasons')->nullable();
                $table->json('diagnosis')->nullable();            // editais que combinam (ONGs)
                $table->string('approach_channel', 20)->nullable(); // email | whatsapp | ligacao
                $table->string('approach_subject', 200)->nullable();
                $table->text('approach_body')->nullable();
                $table->string('status', 20)->default('novo')->index(); // novo | preparado | aprovado | enviado | respondeu | descartado
                $table->string('discard_reason', 120)->nullable();
                $table->string('source', 20)->default('web');     // web | maps | lead
                $table->unsignedBigInteger('sales_lead_id')->nullable()->index();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('sdr_actions')) {
            Schema::create('sdr_actions', function (Blueprint $table) {
                $table->id();
                $table->string('type', 20)->index();   // plano | pesquisa | qualificacao | diagnostico | abordagem | aprovacao | envio | relatorio | erro
                $table->unsignedBigInteger('target_id')->nullable()->index();
                $table->text('summary');
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sdr_actions');
        Schema::dropIfExists('sdr_targets');
        Schema::dropIfExists('sdr_plans');
    }
};

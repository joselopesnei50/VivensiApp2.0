<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Posts automáticos (IA) das redes sociais: de onde veio o post, os dados da
 * arte e quem aprovou. Status novos usados por eles: generating,
 * pending_approval, gen_error e discarded (o campo status já é string).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduled_posts', function (Blueprint $table) {
            $table->string('origin', 20)->nullable()->after('status');      // null = manual | auto
            $table->json('ai_meta')->nullable()->after('origin');            // tipo, tema, slides, horário da pauta
            $table->unsignedBigInteger('approved_by')->nullable()->after('ai_meta');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->index(['tenant_id', 'origin', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('scheduled_posts', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'origin', 'status']);
            $table->dropColumn(['origin', 'ai_meta', 'approved_by', 'approved_at']);
        });
    }
};

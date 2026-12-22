<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avaliação do atendimento: quando o chamado é encerrado, o cliente dá uma
 * nota de 1 a 5 e, se quiser, um comentário.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('support_tickets', 'closed_at')) {
                $table->timestamp('closed_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('support_tickets', 'rating')) {
                $table->unsignedTinyInteger('rating')->nullable()->after('closed_at');
            }
            if (!Schema::hasColumn('support_tickets', 'rating_comment')) {
                $table->text('rating_comment')->nullable()->after('rating');
            }
            if (!Schema::hasColumn('support_tickets', 'rated_at')) {
                $table->timestamp('rated_at')->nullable()->after('rating_comment');
            }
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            foreach (['rated_at', 'rating_comment', 'rating', 'closed_at'] as $col) {
                if (Schema::hasColumn('support_tickets', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

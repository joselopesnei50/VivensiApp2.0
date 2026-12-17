<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Retornos automáticos do agente SDR para quem não respondeu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sdr_targets', function (Blueprint $table) {
            if (!Schema::hasColumn('sdr_targets', 'followups')) {
                $table->unsignedTinyInteger('followups')->default(0)->after('sent_at');
            }
            if (!Schema::hasColumn('sdr_targets', 'last_followup_at')) {
                $table->timestamp('last_followup_at')->nullable()->after('followups');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sdr_targets', function (Blueprint $table) {
            $table->dropColumn(['followups', 'last_followup_at']);
        });
    }
};

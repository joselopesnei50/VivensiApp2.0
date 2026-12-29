<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vivensi Academy: o admin escolhe o curso em destaque e a ordem da lista.
 * A ordem atual da página (do mais antigo ao mais novo) é mantida; os cursos
 * criados depois entram no começo da lista.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            if (!Schema::hasColumn('courses', 'is_featured')) {
                $table->boolean('is_featured')->default(false)->after('is_active');
            }
            if (!Schema::hasColumn('courses', 'position')) {
                $table->integer('position')->default(0)->after('is_featured');
                $table->index('position');
            }
        });

        $i = 0;
        foreach (DB::table('courses')->orderBy('id')->pluck('id') as $id) {
            DB::table('courses')->where('id', $id)->update(['position' => ++$i]);
        }
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            if (Schema::hasColumn('courses', 'position')) {
                $table->dropIndex(['position']);
                $table->dropColumn('position');
            }
            if (Schema::hasColumn('courses', 'is_featured')) {
                $table->dropColumn('is_featured');
            }
        });
    }
};

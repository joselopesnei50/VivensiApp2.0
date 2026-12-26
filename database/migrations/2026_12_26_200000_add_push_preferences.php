<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Escolher quais avisos vão para o celular: tipo do aviso + preferências da pessoa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('category', 30)->nullable()->after('type');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->json('push_prefs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notifications', fn (Blueprint $t) => $t->dropColumn('category'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('push_prefs'));
    }
};

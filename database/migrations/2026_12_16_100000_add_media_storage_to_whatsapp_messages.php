<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mídia recebida pela API oficial (Cloud API) passa a ser baixada e guardada
 * no disco privado. A Meta manda só o ID da mídia no webhook; media_path
 * continua com esse ID e estas colunas guardam o arquivo baixado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('whatsapp_messages', 'media_storage_path')) {
                $table->string('media_storage_path', 255)->nullable();
            }
            if (! Schema::hasColumn('whatsapp_messages', 'media_mime')) {
                $table->string('media_mime', 100)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            foreach (['media_storage_path', 'media_mime'] as $col) {
                if (Schema::hasColumn('whatsapp_messages', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

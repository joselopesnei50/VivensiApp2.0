<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Atendimentos completos:
 *  - código do beneficiário (B-00042), único por organização e nunca reaproveitado
 *    pelo sistema. Serve de pseudônimo: relatórios e agentes de IA usam o código
 *    no lugar do nome.
 *  - encaminhamentos de cada evolução (CRAS, CREAS, Saúde, Conselho Tutelar...)
 *    com registro do retorno.
 *  - complementos: a evolução não é editada; o que faltou entra como complemento
 *    com autor e data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficiaries', function (Blueprint $table) {
            $table->unsignedInteger('codigo_seq')->nullable()->after('tenant_id');
            $table->unique(['tenant_id', 'codigo_seq'], 'beneficiaries_tenant_codigo_unique');
        });

        // Numera os cadastros existentes por organização, na ordem de criação.
        $tenants = DB::table('beneficiaries')->select('tenant_id')->distinct()->pluck('tenant_id');
        foreach ($tenants as $tenantId) {
            $seq = 0;
            DB::table('beneficiaries')
                ->where('tenant_id', $tenantId)
                ->orderBy('id')
                ->select('id')
                ->chunk(500, function ($rows) use (&$seq) {
                    foreach ($rows as $row) {
                        $seq++;
                        DB::table('beneficiaries')->where('id', $row->id)->update(['codigo_seq' => $seq]);
                    }
                });
        }

        Schema::create('attendance_referrals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('beneficiary_id');
            $table->unsignedBigInteger('attendance_id');
            $table->string('destino', 30);
            $table->string('detalhe', 255)->nullable();
            $table->timestamp('retorno_em')->nullable();
            $table->text('retorno_obs')->nullable();
            $table->unsignedBigInteger('retorno_user_id')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'beneficiary_id']);
            $table->index(['tenant_id', 'destino', 'retorno_em']);
            $table->foreign('attendance_id')->references('id')->on('attendances')->cascadeOnDelete();
        });

        Schema::create('attendance_complements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('attendance_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('text');
            $table->timestamps();

            $table->foreign('attendance_id')->references('id')->on('attendances')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_complements');
        Schema::dropIfExists('attendance_referrals');

        // No SQLite, remover coluna recria a tabela; com as chaves estrangeiras
        // ligadas isso apagaria em cascata os atendimentos. Desliga só aqui.
        Schema::disableForeignKeyConstraints();
        try {
            Schema::table('beneficiaries', function (Blueprint $table) {
                $table->dropUnique('beneficiaries_tenant_codigo_unique');
                $table->dropColumn('codigo_seq');
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};

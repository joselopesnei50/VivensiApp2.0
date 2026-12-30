<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uma linha por chamada de IA: só números, nunca o conteúdo.
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('provider', 20);
            $table->string('model', 60);
            $table->string('feature', 40);
            $table->unsignedInteger('input_tokens')->default(0);   // sem cache
            $table->unsignedInteger('cached_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->boolean('peak')->default(false);
            $table->unsignedSmallInteger('status')->default(200);
            $table->decimal('cost_usd', 14, 8)->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('ai_balance_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20)->default('deepseek');
            $table->string('currency', 3);
            $table->decimal('balance', 12, 4);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_balance_snapshots');
        Schema::dropIfExists('ai_usage_logs');
    }
};

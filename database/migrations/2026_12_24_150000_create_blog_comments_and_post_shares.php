<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Blog público: comentários (com moderação) e registro de compartilhamentos
 * por rede, para as métricas do Blog CMS.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('blog_comments')) {
            Schema::create('blog_comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
                $table->string('name', 80);
                $table->string('email', 160);
                $table->string('organization', 120)->nullable();
                $table->text('body');
                $table->string('status', 12)->default('pending'); // pending | approved | rejected
                $table->text('admin_reply')->nullable();
                $table->timestamp('admin_replied_at')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->string('ip_hash', 64)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamps();
                $table->index(['post_id', 'status']);
                $table->index('status');
            });
        }

        if (!Schema::hasTable('post_shares')) {
            Schema::create('post_shares', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
                $table->string('network', 20);
                $table->timestamp('created_at')->nullable();
                $table->index(['post_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('post_shares');
        Schema::dropIfExists('blog_comments');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aparelhos cadastrados para entrar com digital ou rosto (WebAuthn/passkey).
 * Guarda só a chave pública: a digital/o rosto nunca saem do aparelho.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webauthn_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('credential_id', 512)->unique();   // base64url
            $table->text('public_key');                        // PEM
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->string('name', 120)->nullable();           // "Android · Chrome"
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webauthn_credentials');
    }
};

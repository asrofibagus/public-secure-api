<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Metadata OAuth untuk adapter league/oauth2-server.
     *
     * Sumber: docs/DATABASE_DICTIONARY.md §4 dan docs/OAUTH_JWT_DESIGN.md.
     * Tidak ada tabel oauth_clients/oauth_scopes. Tidak ada token/code plaintext.
     */
    public function up(): void
    {
        Schema::create('oauth_token_families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('api_client_id');
        });

        Schema::create('oauth_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('jti', 64)->unique();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('scopes')->nullable();
            $table->enum('token_type', ['access'])->default('access');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['api_client_id', 'expires_at']);
            $table->index('expires_at');
        });

        Schema::create('oauth_refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('family_id')->constrained('oauth_token_families')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('oauth_refresh_tokens')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('expires_at');
        });

        Schema::create('oauth_authorization_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('code_hash', 64)->unique();
            $table->text('scopes')->nullable();
            $table->string('redirect_uri', 2048);
            $table->string('code_challenge', 255)->nullable();
            $table->string('code_challenge_method', 10)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index('expires_at');
        });

        // Rekomendasi metadata public key untuk JWKS. Private key tetap di file
        // terenkripsi di luar webroot. Keputusan final tabel ini masih pending;
        // migration belum dijalankan sehingga masih dapat direvisi.
        Schema::create('oauth_signing_keys', function (Blueprint $table) {
            $table->id();
            $table->string('kid', 64)->unique();
            $table->text('public_key');
            $table->enum('status', ['active', 'retiring', 'retired'])->default('active');
            $table->timestamp('activated_at');
            $table->timestamp('retired_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('oauth_signing_keys');
        Schema::dropIfExists('oauth_authorization_codes');
        Schema::dropIfExists('oauth_refresh_tokens');
        Schema::dropIfExists('oauth_access_tokens');
        Schema::dropIfExists('oauth_token_families');
    }
};

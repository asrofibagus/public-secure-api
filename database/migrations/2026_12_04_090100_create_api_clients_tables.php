<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * API client registry, credentials, dan IP allowlist.
     *
     * Sumber: docs/DATABASE_DICTIONARY.md §3.
     */
    public function up(): void
    {
        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->enum('client_type', ['confidential', 'public'])->default('confidential');
            $table->enum('status', ['draft', 'pending', 'approved', 'suspended', 'revoked'])->default('draft');
            $table->string('contact_email', 190);
            $table->json('redirect_uris')->nullable();
            $table->json('allowed_origins')->nullable();
            $table->json('grant_types');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('owner_user_id');
        });

        Schema::create('api_client_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->string('secret_hash', 255);
            $table->string('secret_prefix', 12);
            $table->enum('status', ['active', 'rotating', 'revoked', 'expired'])->default('active');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('rotated_from_id')->nullable()->constrained('api_client_credentials')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('revoked_at')->nullable();

            $table->index(['api_client_id', 'status']);
            $table->index('secret_prefix');
        });

        Schema::create('api_client_ips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->string('cidr', 45);
            $table->string('description', 255)->nullable();
            $table->enum('status', ['active', 'disabled'])->default('active');
            $table->timestamps();

            $table->unique(['api_client_id', 'cidr']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_client_ips');
        Schema::dropIfExists('api_client_credentials');
        Schema::dropIfExists('api_clients');
    }
};

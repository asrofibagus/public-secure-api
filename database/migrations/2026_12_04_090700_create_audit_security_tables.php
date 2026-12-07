<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit, security events, failed auth, blocked IP, rotasi, dan revokasi.
     *
     * Sumber: docs/DATABASE_DICTIONARY.md §9.
     * Retensi audit belum final (P-12 PENDING_USER); migration tidak
     * menetapkan kebijakan hapus data.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->char('request_id', 26)->nullable();
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->nullOnDelete();
            $table->string('action', 100);
            $table->string('entity_type', 100)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->binary('ip_address', 16)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->char('hash_prev', 64)->nullable();
            $table->char('hash_current', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('request_id');
            $table->index('action');
            $table->index('created_at');
        });

        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->char('request_id', 26)->nullable();
            $table->string('event_type', 100);
            $table->enum('severity', ['low', 'medium', 'high', 'critical']);
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->binary('ip_address', 16)->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('event_type');
            $table->index('severity');
            $table->index('created_at');
        });

        Schema::create('failed_authentications', function (Blueprint $table) {
            $table->id();
            $table->string('identifier_hash', 64);
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->nullOnDelete();
            $table->binary('ip_address', 16)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('reason', 100);
            $table->timestamp('created_at')->useCurrent();

            $table->index('identifier_hash');
            $table->index('created_at');
        });

        Schema::create('blocked_ips', function (Blueprint $table) {
            $table->id();
            $table->string('cidr', 45)->unique();
            $table->string('reason', 255)->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('credential_rotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('credential_id')->nullable()->constrained('api_client_credentials')->nullOnDelete();
            $table->foreignId('rotated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->char('old_fingerprint', 64)->nullable();
            $table->char('new_fingerprint', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['api_client_id', 'created_at']);
        });

        Schema::create('token_revocations', function (Blueprint $table) {
            $table->id();
            $table->string('jti', 64)->unique();
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->string('reason', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('token_revocations');
        Schema::dropIfExists('credential_rotations');
        Schema::dropIfExists('blocked_ips');
        Schema::dropIfExists('failed_authentications');
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('audit_logs');
    }
};

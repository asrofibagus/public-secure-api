<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Webhook endpoint dan riwayat delivery.
     *
     * Sumber: docs/DATABASE_DICTIONARY.md §10.1–§10.2.
     * URL wajib HTTPS; validasi SSRF dilakukan di aplikasi.
     */
    public function up(): void
    {
        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->string('url', 2048);
            $table->text('secret_encrypted');
            $table->json('events');
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'disabled'])->default('active');
            $table->timestamps();

            $table->index('api_client_id');
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
            $table->char('event_id', 26)->unique();
            $table->string('event_type', 100);
            $table->json('payload');
            $table->enum('status', ['pending', 'delivered', 'failed', 'retrying']);
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->text('response_body')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('event_type');
            $table->index('status');
            $table->index('next_retry_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
    }
};

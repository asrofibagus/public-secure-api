<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Usage log dan agregat harian.
     *
     * Sumber: docs/DATABASE_DICTIONARY.md §8.
     * request_id unik; IP disimpan sebagai VARBINARY(16).
     */
    public function up(): void
    {
        Schema::create('api_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->char('request_id', 26)->unique();
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('api_endpoint_id')->nullable()->constrained('api_endpoints')->nullOnDelete();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->unsignedSmallInteger('status_code');
            $table->unsignedInteger('latency_ms');
            $table->binary('ip_address', 16)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unsignedInteger('bytes_in')->default(0);
            $table->unsignedInteger('bytes_out')->default(0);
            $table->boolean('rate_limited')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['api_client_id', 'created_at']);
            $table->index(['status_code', 'created_at']);
            $table->index(['api_endpoint_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('api_usage_daily', function (Blueprint $table) {
            $table->id();
            $table->date('usage_date');
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('api_endpoint_id')->nullable()->constrained('api_endpoints')->nullOnDelete();
            $table->unsignedBigInteger('total_requests')->default(0);
            $table->unsignedBigInteger('success_requests')->default(0);
            $table->unsignedBigInteger('client_error_requests')->default(0);
            $table->unsignedBigInteger('server_error_requests')->default(0);
            $table->unsignedBigInteger('rate_limited_requests')->default(0);
            $table->unsignedInteger('avg_latency_ms')->default(0);

            // Generated stored column agar unique tetap efektif saat
            // api_endpoint_id NULL (MySQL mengizinkan banyak NULL pada unique).
            $table->unsignedBigInteger('api_endpoint_key')
                ->storedAs('COALESCE(api_endpoint_id, 0)');

            $table->timestamps();

            $table->unique(
                ['usage_date', 'api_client_id', 'api_endpoint_key'],
                'api_usage_daily_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_usage_daily');
        Schema::dropIfExists('api_usage_logs');
    }
};

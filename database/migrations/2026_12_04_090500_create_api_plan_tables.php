<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plan, subscription, quota, dan rate limit.
     *
     * Sumber: docs/DATABASE_DICTIONARY.md §7.
     * Nilai rate limit belum final (P-14 PENDING_USER); migration hanya
     * menyediakan struktur, bukan angka produksi.
     */
    public function up(): void
    {
        Schema::create('api_plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 50)->unique();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->unsignedInteger('rate_limit_per_minute');
            $table->unsignedInteger('rate_limit_per_day');
            $table->unsignedBigInteger('quota_per_month');
            $table->unsignedInteger('burst_limit');
            $table->enum('status', ['active', 'disabled'])->default('active');
            $table->timestamps();
        });

        Schema::create('api_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('api_plan_id')->constrained('api_plans')->cascadeOnDelete();
            $table->enum('status', ['pending', 'active', 'suspended', 'expired', 'cancelled']);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['api_client_id', 'status']);
            $table->index('api_plan_id');
        });

        Schema::create('api_quotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->enum('period_type', ['daily', 'monthly']);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('limit_value');
            $table->unsignedBigInteger('used_value')->default(0);
            $table->enum('status', ['active', 'exhausted', 'reset'])->default('active');
            $table->timestamps();

            $table->unique(['api_client_id', 'period_type', 'period_start']);
        });

        Schema::create('api_rate_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('api_plan_id')->nullable()->constrained('api_plans')->cascadeOnDelete();
            $table->unsignedInteger('window_seconds');
            $table->unsignedInteger('max_requests');
            $table->enum('strategy', ['fixed_window', 'sliding_window', 'token_bucket']);
            $table->enum('status', ['active', 'disabled']);
            $table->timestamps();

            // Sama seperti api_endpoint_permissions: NULL pada unique key tidak
            // menjamin keunikan. Aplikasi wajib menormalkan baris default plan.
            $table->unique(['api_client_id', 'api_plan_id', 'window_seconds'], 'api_rate_limits_unique');
            $table->index('api_plan_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_rate_limits');
        Schema::dropIfExists('api_quotas');
        Schema::dropIfExists('api_subscriptions');
        Schema::dropIfExists('api_plans');
    }
};

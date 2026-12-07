<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Scope registry dan grant per client.
     *
     * Sumber: docs/DATABASE_DICTIONARY.md §5.
     */
    public function up(): void
    {
        Schema::create('api_scopes', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->string('resource', 50);
            $table->string('action', 50);
            $table->text('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->enum('status', ['active', 'disabled'])->default('active');
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('api_client_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
            $table->foreignId('api_scope_id')->constrained('api_scopes')->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['api_client_id', 'api_scope_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_client_scopes');
        Schema::dropIfExists('api_scopes');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Katalog API: products, endpoints, dan mapping permission/scope.
     *
     * Sumber: docs/DATABASE_DICTIONARY.md §6.
     * Default deny: ketiadaan baris allow berarti deny.
     */
    public function up(): void
    {
        Schema::create('api_products', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('version', 20);
            $table->enum('status', ['active', 'deprecated', 'disabled']);
            $table->string('owner_team', 100)->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('api_endpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_product_id')->constrained('api_products')->cascadeOnDelete();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->string('route_name', 150)->nullable();
            $table->foreignId('api_scope_id')->nullable()->constrained('api_scopes')->nullOnDelete();
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'deprecated', 'disabled']);
            $table->string('version', 20);
            $table->timestamps();

            $table->unique(['method', 'path', 'version']);
            $table->index('api_product_id');
            $table->index('api_scope_id');
        });

        Schema::create('api_endpoint_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_endpoint_id')->constrained('api_endpoints')->cascadeOnDelete();
            $table->foreignId('permission_id')->nullable()->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('api_scope_id')->nullable()->constrained('api_scopes')->cascadeOnDelete();
            $table->enum('effect', ['allow', 'deny'])->default('deny');
            $table->timestamp('created_at')->useCurrent();

            // Catatan: MySQL mengizinkan banyak NULL pada unique key, sehingga
            // kombinasi dengan permission_id/api_scope_id NULL belum sepenuhnya unik.
            // Aplikasi wajib menegakkan aturan default-deny.
            $table->unique(['api_endpoint_id', 'permission_id', 'api_scope_id'], 'api_endpoint_permissions_unique');
            $table->index(['permission_id', 'api_scope_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_endpoint_permissions');
        Schema::dropIfExists('api_endpoints');
        Schema::dropIfExists('api_products');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_mcp_clients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->json('redirect_uris');
            $table->string('auth_method', 32);
            $table->char('secret_hash', 64)->nullable();
            $table->boolean('refreshable');
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('anslet_mcp_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('client_id')->index()->constrained('anslet_mcp_clients');
            $table->string('resource', 1024);
            $table->string('redirect_uri', 1024);
            $table->string('user_id');
            $table->char('owner_hash', 64)->index();
            $table->string('name');
            $table->char('code_hash', 64)->nullable()->unique();
            $table->dateTime('code_expires_at');
            $table->char('token_hash', 64)->nullable()->unique();
            $table->dateTime('access_expires_at')->nullable();
            $table->char('refresh_hash', 64)->nullable()->unique();
            $table->json('permissions');
            $table->dateTime('expires_at');
            $table->dateTime('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_mcp_connections');
        Schema::dropIfExists('anslet_mcp_clients');
    }
};

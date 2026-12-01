<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * OAuth storage (docs/SPEC.md §7). users.id and api_keys.id are unsigned INT in the panel schema,
 * so the foreign keys use unsignedInteger. Deleting the linked panel API key (Account -> API
 * Credentials) cascades to the connection and its tokens, which revokes the connection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_empire_mcp_clients', function (Blueprint $table): void {
            $table->string('id', 32)->primary();
            $table->string('client_name', 100);
            $table->json('redirect_uris');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
        });

        Schema::create('ext_empire_mcp_connections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->string('client_id', 32);
            $table->unsignedInteger('api_key_id')->unique();
            $table->text('api_key_secret');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('revoked_at')->nullable();

            $table->index('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('client_id')->references('id')->on('ext_empire_mcp_clients');
            $table->foreign('api_key_id')->references('id')->on('api_keys')->cascadeOnDelete();
        });

        Schema::create('ext_empire_mcp_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('connection_id');
            $table->string('type', 10);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['connection_id', 'type']);
            $table->foreign('connection_id')->references('id')->on('ext_empire_mcp_connections')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_empire_mcp_tokens');
        Schema::dropIfExists('ext_empire_mcp_connections');
        Schema::dropIfExists('ext_empire_mcp_clients');
    }
};

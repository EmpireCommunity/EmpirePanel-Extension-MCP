<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_empire_mcp_audit', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('user_id');
            // The OAuth connection that made the call (null for raw API keys). No foreign key: the connections
            // table belongs to a separate migration and the audit trail must outlive a revoked connection.
            $table->unsignedBigInteger('connection_id')->nullable();
            $table->string('tool', 64);
            $table->string('server', 8)->nullable();
            $table->boolean('success');
            $table->string('error', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['user_id', 'id']);
            $table->index('created_at');
            $table->index('tool');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_empire_mcp_audit');
    }
};

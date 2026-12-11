<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sellora / Feeder Integration API — HMAC replay-protection nonces.
 *
 * Additive only. Unique (client_id, nonce) prevents concurrent reuse.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_request_nonces')) {
            return;
        }

        Schema::create('integration_request_nonces', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('integration_client_id');
            $table->string('nonce', 128);
            $table->timestamp('expires_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['integration_client_id', 'nonce'],
                'integration_request_nonces_client_nonce_unique'
            );
            $table->index('expires_at', 'integration_request_nonces_expires_idx');

            $table->foreign('integration_client_id', 'integration_request_nonces_client_fk')
                ->references('id')->on('integration_clients')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_request_nonces');
    }
};

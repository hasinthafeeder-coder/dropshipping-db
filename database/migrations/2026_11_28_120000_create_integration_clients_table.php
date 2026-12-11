<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sellora / Feeder Integration API — platform service client registry.
 *
 * Additive only. Stores hashed secrets (never plaintext). Distinct from
 * file-server API keys and storefront tokens.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_clients')) {
            return;
        }

        Schema::create('integration_clients', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 32)->unique();
            $table->string('provider', 32);
            $table->string('name', 120);
            $table->string('environment_namespace', 64);
            $table->string('secret_hash', 255);
            $table->string('secret_hash_previous', 255)->nullable();
            $table->timestamp('previous_secret_expires_at')->nullable();
            $table->string('status', 32);
            $table->json('allowed_ips')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'status'], 'integration_clients_provider_status_idx');
            $table->unique(
                ['provider', 'environment_namespace', 'name'],
                'integration_clients_provider_env_name_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_clients');
    }
};

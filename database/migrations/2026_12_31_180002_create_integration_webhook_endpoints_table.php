<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Signed webhook destinations for Integration API grants.
 *
 * Additive only. Signing secrets are stored encrypted. MariaDB 10.5 compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_webhook_endpoints')) {
            return;
        }

        Schema::create('integration_webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 32)->unique();
            $table->unsignedBigInteger('integration_client_id');
            $table->unsignedBigInteger('integration_grant_id')->nullable();
            $table->string('url', 500);
            $table->text('signing_secret_encrypted');
            $table->string('status', 32);
            $table->timestamps();

            $table->index(['integration_grant_id', 'status'], 'integration_webhook_endpoints_grant_status_idx');
            $table->index(['integration_client_id', 'status'], 'integration_webhook_endpoints_client_status_idx');

            $table->foreign('integration_client_id', 'integration_webhook_endpoints_client_fk')
                ->references('id')->on('integration_clients')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('integration_grant_id', 'integration_webhook_endpoints_grant_fk')
                ->references('id')->on('integration_grants')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_webhook_endpoints');
    }
};

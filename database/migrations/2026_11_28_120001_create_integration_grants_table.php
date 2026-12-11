<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sellora / Feeder Integration API — company authorization grants.
 *
 * Additive only. Company identity is always derived from this row, never from
 * a caller-supplied company UUID. active_company_guard enforces at most one
 * active grant per (provider, environment_namespace, company) via unique index
 * (NULL when inactive so revoked rows do not collide).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_grants')) {
            return;
        }

        Schema::create('integration_grants', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 32)->unique();
            $table->string('provider', 32);
            $table->unsignedBigInteger('integration_client_id');
            $table->unsignedBigInteger('company_id');
            $table->string('environment_namespace', 64);
            $table->unsignedBigInteger('authorized_by_user_id');
            $table->unsignedBigInteger('catalog_principal_user_id');
            $table->string('external_tenant_id', 191)->nullable();
            $table->string('grant_token_hash', 64);
            $table->string('grant_token_hash_previous', 64)->nullable();
            $table->timestamp('previous_token_expires_at')->nullable();
            $table->json('scopes');
            $table->string('status', 32);
            $table->unsignedBigInteger('active_company_guard')->nullable();
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by_user_id')->nullable();
            $table->string('revocation_reason', 255)->nullable();
            $table->string('revoked_by_actor', 32)->nullable();
            $table->timestamps();

            $table->unique('grant_token_hash', 'integration_grants_token_hash_unique');
            $table->unique(
                ['provider', 'environment_namespace', 'active_company_guard'],
                'integration_grants_active_company_unique'
            );
            $table->index(
                ['provider', 'external_tenant_id'],
                'integration_grants_provider_tenant_idx'
            );
            $table->index(['company_id', 'status'], 'integration_grants_company_status_idx');
            $table->index('integration_client_id', 'integration_grants_client_idx');

            $table->foreign('integration_client_id', 'integration_grants_client_fk')
                ->references('id')->on('integration_clients')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('company_id', 'integration_grants_company_fk')
                ->references('id')->on('companies')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('authorized_by_user_id', 'integration_grants_authorized_by_fk')
                ->references('id')->on('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('catalog_principal_user_id', 'integration_grants_catalog_principal_fk')
                ->references('id')->on('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('revoked_by_user_id', 'integration_grants_revoked_by_fk')
                ->references('id')->on('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_grants');
    }
};

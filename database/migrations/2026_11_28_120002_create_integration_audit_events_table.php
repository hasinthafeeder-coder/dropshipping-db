<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sellora / Feeder Integration API — append-only audit events.
 *
 * Additive only. meta must never contain secrets, tokens, or PII dumps.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_audit_events')) {
            return;
        }

        Schema::create('integration_audit_events', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 32)->unique();
            $table->string('provider', 32);
            $table->unsignedBigInteger('integration_client_id')->nullable();
            $table->unsignedBigInteger('integration_grant_id')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('event_type', 64);
            $table->string('request_id', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['provider', 'event_type'], 'integration_audit_events_provider_type_idx');
            $table->index('integration_grant_id', 'integration_audit_events_grant_idx');
            $table->index('company_id', 'integration_audit_events_company_idx');
            $table->index('created_at', 'integration_audit_events_created_idx');

            $table->foreign('integration_client_id', 'integration_audit_events_client_fk')
                ->references('id')->on('integration_clients')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('integration_grant_id', 'integration_audit_events_grant_fk')
                ->references('id')->on('integration_grants')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('company_id', 'integration_audit_events_company_fk')
                ->references('id')->on('companies')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('actor_user_id', 'integration_audit_events_actor_fk')
                ->references('id')->on('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_audit_events');
    }
};

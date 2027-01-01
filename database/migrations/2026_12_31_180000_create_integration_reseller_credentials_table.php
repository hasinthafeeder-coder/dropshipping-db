<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reseller-issued API key/secret pairs for BizBot connect exchange.
 *
 * Additive only. One active key pair per company and provider.
 * Secrets are stored hashed. MariaDB 10.5 compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_reseller_credentials')) {
            return;
        }

        Schema::create('integration_reseller_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 32)->unique();
            $table->string('provider', 32);
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('issued_by_user_id');
            $table->string('api_key', 80)->unique();
            $table->string('secret_hash', 255);
            $table->string('status', 32);
            $table->unsignedBigInteger('active_company_guard')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('rotated_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['provider', 'active_company_guard'],
                'integration_reseller_credentials_active_company_unique'
            );
            $table->index(['company_id', 'status'], 'integration_reseller_credentials_company_status_idx');

            $table->foreign('company_id', 'integration_reseller_credentials_company_fk')
                ->references('id')->on('companies')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('issued_by_user_id', 'integration_reseller_credentials_issued_by_fk')
                ->references('id')->on('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_reseller_credentials');
    }
};

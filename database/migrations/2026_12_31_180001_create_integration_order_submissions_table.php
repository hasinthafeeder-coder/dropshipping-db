<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent Integration API order submissions.
 *
 * Additive only. Unique (grant, idempotency_key). MariaDB 10.5 compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_order_submissions')) {
            return;
        }

        Schema::create('integration_order_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 32)->unique();
            $table->unsignedBigInteger('integration_grant_id');
            $table->unsignedBigInteger('company_id');
            $table->string('idempotency_key', 191);
            $table->string('request_fingerprint', 64);
            $table->string('external_order_id', 191)->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('status', 32);
            $table->timestamps();

            $table->unique(
                ['integration_grant_id', 'idempotency_key'],
                'integration_order_submissions_grant_key_unique'
            );
            $table->index(['company_id', 'external_order_id'], 'integration_order_submissions_company_external_idx');

            $table->foreign('integration_grant_id', 'integration_order_submissions_grant_fk')
                ->references('id')->on('integration_grants')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('company_id', 'integration_order_submissions_company_fk')
                ->references('id')->on('companies')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('order_id', 'integration_order_submissions_order_fk')
                ->references('id')->on('orders')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_order_submissions');
    }
};

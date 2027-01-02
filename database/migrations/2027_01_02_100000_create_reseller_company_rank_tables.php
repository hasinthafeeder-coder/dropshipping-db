<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reseller company rank state and award history.
 *
 * Additive only. One rank row per company. Awards are unique per company/rank
 * so popup acknowledgement is idempotent. This migration does not backfill ranks.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reseller_company_ranks')) {
            Schema::create('reseller_company_ranks', function (Blueprint $table) {
                $table->id();
                $table->string('uuid', 10)->unique();
                $table->unsignedBigInteger('reseller_company_id');
                $table->string('current_rank_code', 40)->nullable();
                $table->timestamp('current_rank_activated_at')->nullable();
                $table->string('pending_rank_code', 40)->nullable();
                $table->timestamp('pending_qualified_at')->nullable();
                $table->date('pending_activation_on')->nullable();
                $table->timestamp('last_evaluated_at')->nullable();
                $table->timestamps();

                $table->unique('reseller_company_id', 'rcr_company_unique');
                $table->index('pending_activation_on', 'rcr_pending_activation_idx');
                $table->index('current_rank_code', 'rcr_current_rank_idx');

                $table->foreign('reseller_company_id', 'rcr_company_fk')
                    ->references('id')
                    ->on('companies')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();
            });
        }

        if (! Schema::hasTable('reseller_company_rank_awards')) {
            Schema::create('reseller_company_rank_awards', function (Blueprint $table) {
                $table->id();
                $table->string('uuid', 10)->unique();
                $table->unsignedBigInteger('reseller_company_id');
                $table->string('rank_code', 40);
                $table->timestamp('qualified_at')->nullable();
                $table->timestamp('awarded_at')->useCurrent();
                $table->timestamp('acknowledged_at')->nullable();
                $table->unsignedBigInteger('acknowledged_by')->nullable();
                $table->timestamps();

                $table->unique(['reseller_company_id', 'rank_code'], 'rcra_company_rank_unique');
                $table->index(['reseller_company_id', 'acknowledged_at'], 'rcra_company_ack_idx');

                $table->foreign('reseller_company_id', 'rcra_company_fk')
                    ->references('id')
                    ->on('companies')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();
                $table->foreign('acknowledged_by', 'rcra_ack_by_fk')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete()
                    ->cascadeOnUpdate();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_company_rank_awards');
        Schema::dropIfExists('reseller_company_ranks');
    }
};

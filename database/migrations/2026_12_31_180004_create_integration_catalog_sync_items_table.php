<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-grant catalog membership used to emit deletion markers after unassignment.
 *
 * Additive only. MariaDB 10.5 compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_catalog_sync_items')) {
            return;
        }

        Schema::create('integration_catalog_sync_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('integration_grant_id');
            $table->string('product_uuid', 64);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['integration_grant_id', 'product_uuid'],
                'integration_catalog_sync_items_grant_product_unique'
            );

            $table->foreign('integration_grant_id', 'integration_catalog_sync_items_grant_fk')
                ->references('id')->on('integration_grants')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_catalog_sync_items');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 — Durable storefront COD submission idempotency.
 *
 * Not a parallel order table. Maps a client submission key to at most one
 * created order so retries/concurrent posts cannot create duplicates.
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('storefront_cod_submissions')) {
            return;
        }

        Schema::create('storefront_cod_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 10)->unique();
            $table->string('submission_key', 64)->unique();
            $table->string('request_fingerprint', 64);
            $table->unsignedBigInteger('storefront_product_link_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('status', 20);
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamps();

            $table->index('storefront_product_link_id', 'storefront_cod_submissions_link_idx');
            $table->index('order_id', 'storefront_cod_submissions_order_idx');
            $table->index('status', 'storefront_cod_submissions_status_idx');

            $table->foreign('storefront_product_link_id', 'storefront_cod_submissions_link_fk')
                ->references('id')->on('storefront_product_links')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('order_id', 'storefront_cod_submissions_order_fk')
                ->references('id')->on('orders')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_cod_submissions');
    }
};

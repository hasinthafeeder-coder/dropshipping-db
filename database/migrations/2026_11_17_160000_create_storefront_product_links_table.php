<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 — Public storefront product referral links.
 *
 * One cryptographically random short token per reseller/product pair.
 * Additive only. Eligibility is revalidated at resolve time; rows are kept
 * when a product becomes temporarily ineligible.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('storefront_product_links')) {
            return;
        }

        Schema::create('storefront_product_links', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 10)->unique();
            $table->unsignedBigInteger('reseller_id');
            $table->unsignedBigInteger('product_id');
            $table->string('token', 8)->unique();
            $table->timestamps();

            $table->unique(
                ['reseller_id', 'product_id'],
                'storefront_product_links_reseller_product_unique'
            );
            $table->index('reseller_id', 'storefront_product_links_reseller_idx');
            $table->index('product_id', 'storefront_product_links_product_idx');

            $table->foreign('reseller_id', 'storefront_product_links_reseller_fk')
                ->references('id')->on('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('product_id', 'storefront_product_links_product_fk')
                ->references('id')->on('products')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_product_links');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storefront Phase follow-up — persist reseller-selected selling price on
 * unlocked-price product links. Locked-price products keep null and continue
 * using each variant's locked selling price at order time.
 *
 * Additive only. Does not alter existing tokens or overwrite historical rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('storefront_product_links')) {
            return;
        }

        if (Schema::hasColumn('storefront_product_links', 'selected_selling_price')) {
            return;
        }

        Schema::table('storefront_product_links', function (Blueprint $table) {
            $table->decimal('selected_selling_price', 12, 2)
                ->nullable()
                ->after('token');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('storefront_product_links')) {
            return;
        }

        if (! Schema::hasColumn('storefront_product_links', 'selected_selling_price')) {
            return;
        }

        Schema::table('storefront_product_links', function (Blueprint $table) {
            $table->dropColumn('selected_selling_price');
        });
    }
};

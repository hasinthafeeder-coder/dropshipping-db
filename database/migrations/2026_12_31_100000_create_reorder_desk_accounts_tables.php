<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive Manufacturer Reorder Desk account and product-assignment tables.
 *
 * MariaDB 10.5.29 compatible: standard InnoDB foreign keys, unique constraints,
 * and indexes only. No JSON, CTEs, window functions, or MySQL 8-only syntax.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reorder_desk_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 10)->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('parent_supplier_user_id');
            $table->unsignedBigInteger('company_id');
            $table->timestamps();

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreign('parent_supplier_user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreign('company_id')
                ->references('id')
                ->on('companies')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->unique('user_id');
            $table->index('parent_supplier_user_id');
            $table->index('company_id');
        });

        Schema::create('product_reorder_desk_account', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('reorder_desk_account_id');
            $table->timestamps();

            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreign('reorder_desk_account_id')
                ->references('id')
                ->on('reorder_desk_accounts')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();

            $table->unique(
                ['product_id', 'reorder_desk_account_id'],
                'prd_rda_product_account_unique'
            );
            $table->index('reorder_desk_account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_reorder_desk_account');
        Schema::dropIfExists('reorder_desk_accounts');
    }
};

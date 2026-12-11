<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly eligible-order target obligations and fine-payment receipts.
 *
 * Settings (target / fine / enforcement) live in the existing settings table
 * via market-scoped keys. Company suspension_reason tracks attribution without
 * replacing the existing CompanyStatus / UserStatus architecture.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('suspension_reason', 64)->nullable()->after('status');
            $table->timestamp('suspended_at')->nullable()->after('suspension_reason');
            $table->unsignedBigInteger('suspended_by')->nullable()->after('suspended_at');

            $table->foreign('suspended_by', 'companies_suspended_by_fk')
                ->references('id')->on('users')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('reseller_monthly_order_target_obligations', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 10)->unique();
            $table->unsignedBigInteger('reseller_company_id');
            $table->unsignedBigInteger('reseller_owner_user_id')->nullable();
            $table->unsignedBigInteger('market_id');
            $table->string('market_code_snapshot', 10);
            $table->string('timezone_snapshot', 64);
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->unsignedInteger('target_count_snapshot');
            $table->unsignedInteger('eligible_order_count')->default(0);
            $table->decimal('fine_amount_snapshot', 15, 2);
            $table->unsignedBigInteger('currency_id');
            $table->string('currency_code_snapshot', 3);
            $table->boolean('enforcement_enabled_snapshot')->default(true);
            $table->string('status', 30);
            $table->boolean('target_met')->default(false);
            $table->boolean('suspension_applied')->default(false);
            $table->timestamp('suspension_applied_at')->nullable();
            $table->timestamp('auto_suspend_suppressed_at')->nullable();
            $table->unsignedBigInteger('auto_suspend_suppressed_by')->nullable();
            $table->string('auto_suspend_suppressed_reason', 255)->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamp('notification_sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->timestamps();

            $table->unique(
                ['reseller_company_id', 'market_id', 'period_year', 'period_month'],
                'rmoto_company_market_period_unique'
            );

            $table->index(['status', 'period_year', 'period_month'], 'rmoto_status_period_idx');
            $table->index(['market_id', 'period_year', 'period_month'], 'rmoto_market_period_idx');

            $table->foreign('reseller_company_id', 'rmoto_company_fk')
                ->references('id')->on('companies')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('reseller_owner_user_id', 'rmoto_owner_fk')
                ->references('id')->on('users')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('market_id', 'rmoto_market_fk')
                ->references('id')->on('markets')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('currency_id', 'rmoto_currency_fk')
                ->references('id')->on('currencies')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('auto_suspend_suppressed_by', 'rmoto_suppress_by_fk')
                ->references('id')->on('users')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('paid_by', 'rmoto_paid_by_fk')
                ->references('id')->on('users')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('reseller_monthly_order_target_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 10)->unique();
            $table->unsignedBigInteger('obligation_id');
            $table->string('file_uuid', 10);
            $table->string('original_name', 255)->nullable();
            $table->string('review_status', 30);
            $table->unsignedBigInteger('submitted_by');
            $table->timestamp('submitted_at');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_remark')->nullable();
            $table->unsignedBigInteger('replaces_receipt_id')->nullable();
            $table->timestamps();

            $table->index(['obligation_id', 'review_status'], 'rmotr_obligation_status_idx');
            $table->index('file_uuid', 'rmotr_file_uuid_idx');

            $table->foreign('obligation_id', 'rmotr_obligation_fk')
                ->references('id')->on('reseller_monthly_order_target_obligations')
                ->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('submitted_by', 'rmotr_submitted_by_fk')
                ->references('id')->on('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('reviewed_by', 'rmotr_reviewed_by_fk')
                ->references('id')->on('users')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('replaces_receipt_id', 'rmotr_replaces_fk')
                ->references('id')->on('reseller_monthly_order_target_receipts')
                ->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_monthly_order_target_receipts');
        Schema::dropIfExists('reseller_monthly_order_target_obligations');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropForeign('companies_suspended_by_fk');
            $table->dropColumn(['suspension_reason', 'suspended_at', 'suspended_by']);
        });
    }
};

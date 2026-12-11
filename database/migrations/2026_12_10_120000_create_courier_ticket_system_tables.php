<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('courier_user_assignments')) {
            Schema::create('courier_user_assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->foreignId('courier_service_id')->constrained('courier_services');
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index('courier_service_id', 'idx_cua_courier_service');
            });
        }

        if (! Schema::hasTable('courier_tickets')) {
            Schema::create('courier_tickets', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid', 36)->unique();
                $table->string('reference', 32)->unique();

                $table->foreignId('order_id')->constrained('orders');
                $table->foreignId('shipment_id')->constrained('shipments');
                $table->foreignId('reseller_id')->constrained('users');
                $table->foreignId('reseller_company_id')->constrained('companies');
                $table->foreignId('courier_id')->constrained('couriers');
                $table->foreignId('courier_service_id')->constrained('courier_services');

                $table->string('tracking_number', 120)->nullable();
                $table->string('issue_type', 40);
                $table->string('status', 30)->default('OPEN');
                $table->text('description')->nullable();

                $table->text('latest_proposed_resolution')->nullable();
                $table->timestamp('latest_proposed_resolution_at')->nullable();
                $table->foreignId('latest_proposed_resolution_by')->nullable()->constrained('users')->nullOnDelete();

                $table->timestamp('resolved_at')->nullable();
                $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('resolved_by_admin')->default(false);
                $table->text('admin_closure_reason')->nullable();

                $table->unsignedInteger('reopened_count')->default(0);
                $table->timestamp('last_reopened_at')->nullable();
                $table->foreignId('last_reopened_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('last_reopen_reason')->nullable();

                $table->timestamp('last_activity_at')->nullable();
                $table->foreignId('created_by')->constrained('users');
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['courier_service_id', 'status', 'last_activity_at'], 'idx_ct_courier_status_activity');
                $table->index(['reseller_company_id', 'status', 'last_activity_at'], 'idx_ct_reseller_status_activity');
                $table->index(['order_id', 'issue_type', 'status'], 'idx_ct_order_issue_status');
                $table->index('tracking_number', 'idx_ct_tracking');
            });
        }

        if (! Schema::hasTable('courier_ticket_comments')) {
            Schema::create('courier_ticket_comments', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid', 36)->unique();
                $table->foreignId('ticket_id')->constrained('courier_tickets')->cascadeOnDelete();
                $table->foreignId('author_id')->constrained('users');
                $table->string('author_role', 30);
                $table->string('comment_type', 40)->default('COMMENT');
                $table->text('body');
                $table->timestamps();

                $table->index(['ticket_id', 'created_at'], 'idx_ctc_ticket_created');
            });
        }

        if (! Schema::hasTable('courier_ticket_resolutions')) {
            Schema::create('courier_ticket_resolutions', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid', 36)->unique();
                $table->foreignId('ticket_id')->constrained('courier_tickets')->cascadeOnDelete();
                $table->unsignedInteger('attempt_number');
                $table->foreignId('proposed_by')->constrained('users');
                $table->text('summary');
                $table->timestamp('proposed_at');
                $table->string('outcome', 30)->default('PENDING');
                $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('responded_at')->nullable();
                $table->text('response_note')->nullable();
                $table->timestamps();

                $table->unique(['ticket_id', 'attempt_number'], 'uq_ctr_ticket_attempt');
            });
        }

        if (! Schema::hasTable('courier_ticket_status_histories')) {
            Schema::create('courier_ticket_status_histories', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid', 36)->unique();
                $table->foreignId('ticket_id')->constrained('courier_tickets')->cascadeOnDelete();
                $table->string('from_status', 30)->nullable();
                $table->string('to_status', 30);
                $table->foreignId('actor_id')->constrained('users');
                $table->string('actor_role', 30);
                $table->text('note')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['ticket_id', 'created_at'], 'idx_ctsh_ticket_created');
            });
        }

        if (! Schema::hasTable('courier_ticket_attachments')) {
            Schema::create('courier_ticket_attachments', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid', 36)->unique();
                $table->foreignId('ticket_id')->constrained('courier_tickets')->cascadeOnDelete();
                $table->foreignId('comment_id')->nullable()->constrained('courier_ticket_comments')->nullOnDelete();
                $table->foreignId('uploaded_by')->constrained('users');
                $table->string('uploader_role', 30);
                $table->string('storage_disk', 40)->default('local');
                $table->string('storage_path', 500)->nullable();
                $table->string('file_uuid', 36)->nullable();
                $table->string('original_name', 255);
                $table->string('mime_type', 120);
                $table->unsignedBigInteger('size_bytes');
                $table->timestamps();

                $table->index(['ticket_id', 'comment_id'], 'idx_cta_ticket_comment');
            });
        }

        if (! Schema::hasTable('courier_ticket_notifications')) {
            Schema::create('courier_ticket_notifications', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid', 36)->unique();
                $table->foreignId('ticket_id')->constrained('courier_tickets')->cascadeOnDelete();
                $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('event_type', 50);
                $table->string('dedupe_key', 120)->unique();
                $table->string('title', 200);
                $table->text('body');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['recipient_user_id', 'read_at', 'created_at'], 'idx_ctn_recipient_read');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_ticket_notifications');
        Schema::dropIfExists('courier_ticket_attachments');
        Schema::dropIfExists('courier_ticket_status_histories');
        Schema::dropIfExists('courier_ticket_resolutions');
        Schema::dropIfExists('courier_ticket_comments');
        Schema::dropIfExists('courier_tickets');
        Schema::dropIfExists('courier_user_assignments');
    }
};

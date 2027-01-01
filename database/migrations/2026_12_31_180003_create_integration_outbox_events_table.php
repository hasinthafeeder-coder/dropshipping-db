<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Durable webhook outbox written in the same transaction as order status changes.
 *
 * Additive only. event_uuid is unique so retries do not create a second event.
 * MariaDB 10.5 compatible. Payload is stored as JSON text.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integration_outbox_events')) {
            return;
        }

        Schema::create('integration_outbox_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_uuid', 36)->unique();
            $table->unsignedBigInteger('integration_grant_id');
            $table->unsignedBigInteger('order_id');
            $table->string('event_type', 64);
            $table->longText('payload');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->index(['delivered_at', 'next_attempt_at'], 'integration_outbox_events_dispatch_idx');
            $table->index(['order_id', 'id'], 'integration_outbox_events_order_idx');

            $table->foreign('integration_grant_id', 'integration_outbox_events_grant_fk')
                ->references('id')->on('integration_grants')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('order_id', 'integration_outbox_events_order_fk')
                ->references('id')->on('orders')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_outbox_events');
    }
};

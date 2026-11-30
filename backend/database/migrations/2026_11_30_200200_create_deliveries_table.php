<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per message (D-18, D-41): its status, attempts and references. The text itself is not stored; it is
        // produced at send time from the content and the recipient.
        Schema::create('deliveries', function (Blueprint $table) {
            // Also the provider's idempotency key (D-18, D-63).
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_wave_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_recipient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 16);
            // The content version this message uses (D-41).
            $table->foreignId('campaign_content_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16);
            $table->timestampTz('send_at');
            $table->timestampTz('next_attempt_at');
            $table->unsignedSmallInteger('attempts')->default(0);
            // The last attempt's outcome and reason, e.g. `uncertain` / `internal_error` (D-83).
            $table->string('last_outcome', 16)->nullable();
            $table->string('last_reason', 64)->nullable();
            $table->string('provider_message_id', 64)->nullable();
            $table->timestampTz('queued_at')->nullable();
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampsTz();

            // Layer 1 against duplicate sends: one message per send, customer and channel (D-18).
            $table->unique(['campaign_wave_id', 'customer_id', 'channel']);
            $table->index(['status', 'channel', 'next_attempt_at']);
            $table->index(['campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};

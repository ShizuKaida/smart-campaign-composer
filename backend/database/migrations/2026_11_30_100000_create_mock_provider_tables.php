<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The mock provider's tables live in its own database (D-44, D-83). The application never reads them.
 */
return new class extends Migration
{
    protected $connection = 'provider';

    public function up(): void
    {
        // Every message the provider accepted, for the inbox and for idempotency (D-18, D-41).
        Schema::create('provider_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('idempotency_key', 191)->unique();
            $table->string('channel', 16);
            $table->string('to');
            $table->text('text')->nullable();
            $table->string('subject')->nullable();
            $table->string('preheader')->nullable();
            $table->longText('html')->nullable();
            $table->jsonb('metadata')->nullable();
            // Copied from the metadata, so the inbox can filter by campaign.
            $table->string('campaign_id', 64)->nullable()->index();
            $table->timestampTz('accepted_at');
            $table->timestampsTz();
            $table->index(['channel', 'accepted_at']);
        });

        // Outcomes queued for a recipient, used in order before the random simulation (D-83).
        Schema::create('provider_scenarios', function (Blueprint $table) {
            $table->id();
            $table->string('to')->index();
            $table->string('outcome', 32);
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_scenarios');
        Schema::dropIfExists('provider_messages');
    }
};

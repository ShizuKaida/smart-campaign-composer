<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every LLM call, for debugging and for measuring cost and failures (D-74).
     */
    public function up(): void
    {
        Schema::create('llm_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 32);
            $table->string('channel', 16)->nullable();
            $table->string('driver', 16);
            $table->string('model')->nullable();
            $table->unsignedSmallInteger('attempt');
            $table->jsonb('request');
            $table->jsonb('response')->nullable();
            $table->string('stop_reason', 32)->nullable();
            $table->boolean('valid')->default(false);
            $table->jsonb('errors')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('latency_ms');
            $table->timestampTz('created_at');

            $table->index(['campaign_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('llm_calls');
    }
};

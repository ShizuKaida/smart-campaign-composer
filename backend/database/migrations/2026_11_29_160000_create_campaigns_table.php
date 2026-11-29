<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            // UUIDs keep campaign URLs from exposing sequential numbers (D-63).
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->text('brief');
            $table->jsonb('channels');
            $table->string('status', 32);
            $table->jsonb('segment_rule')->nullable();
            $table->string('segment_rule_source', 16)->nullable();
            $table->jsonb('segment_assumptions')->nullable();
            // Which LLM driver produced the rule, so the UI can say when the fake one did (D-75).
            $table->string('segment_generated_by', 16)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};

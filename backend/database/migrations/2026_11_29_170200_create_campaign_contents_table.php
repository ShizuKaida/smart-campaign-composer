<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The template of a send for one channel, with {{placeholders}}. Rendered texts are never stored (D-41).
        Schema::create('campaign_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_wave_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 16);
            $table->jsonb('fields');
            $table->string('source', 16);
            // Which LLM driver wrote it, so the UI can say when the fake one did (D-75).
            $table->string('generated_by', 16)->nullable();
            // The template that turns the fields into a message, so a message can be traced to it later (D-41).
            $table->string('template_version', 32);
            $table->timestampsTz();
            $table->unique(['campaign_wave_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_contents');
    }
};

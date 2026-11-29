<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per send of a campaign (D-08). The MVP has a single send; scheduling columns come with M8.
        Schema::create('campaign_waves', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('campaign_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();
            $table->unique(['campaign_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_waves');
    }
};

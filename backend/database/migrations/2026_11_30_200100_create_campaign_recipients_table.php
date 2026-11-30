<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The recipient list fixed at approval, with the products chosen for each person (D-19, D-41). Names are not
        // copied; they are read from `customers` at send time.
        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            // At most 10 products (D-23); the link uses the first one (D-79).
            $table->jsonb('product_ids');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['campaign_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_recipients');
    }
};

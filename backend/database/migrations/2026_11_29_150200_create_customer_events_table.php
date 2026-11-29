<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Product views and cart additions. Purchases live in the order tables, not here (D-65).
     */
    public function up(): void
    {
        Schema::create('customer_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->foreignId('product_id')->nullable()->constrained();
            $table->timestampTz('occurred_at');
            $table->string('source', 16);

            $table->index(['customer_id', 'type', 'occurred_at']);
            $table->index(['type', 'occurred_at']);
            $table->index(['product_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_events');
    }
};

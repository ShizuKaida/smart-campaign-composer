<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a customer uses their phone, used by the "by usage hours" send mode (D-21, D-25).
     */
    public function up(): void
    {
        Schema::create('customer_activity_profiles', function (Blueprint $table) {
            $table->foreignId('customer_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('pattern', 32);
            // 24 weights, index 0 = 00:00-00:59 Turkey time.
            $table->jsonb('hourly_weights');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_activity_profiles');
    }
};

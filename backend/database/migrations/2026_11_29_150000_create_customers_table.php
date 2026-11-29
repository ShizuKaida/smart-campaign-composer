<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->unique();
            $table->string('phone')->unique();
            $table->string('city')->index();
            $table->date('birth_date');
            $table->timestampTz('signed_up_at');
            // Consent is not part of the segment rule; it is checked per channel right before sending (D-29, rule 5).
            $table->boolean('sms_opt_in')->default(false);
            $table->boolean('email_opt_in')->default(false);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};

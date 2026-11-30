<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The dashboard counts the messages sent in the last seconds, every second (D-14, D-85).
        Schema::table('deliveries', function (Blueprint $table) {
            $table->index('sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropIndex(['sent_at']);
        });
    }
};

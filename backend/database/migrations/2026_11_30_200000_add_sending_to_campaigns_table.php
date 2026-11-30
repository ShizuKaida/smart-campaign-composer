<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            // How the marketer chose to send (D-21, D-22); the time each message goes out is on `deliveries`.
            $table->string('send_mode', 16)->nullable()->after('link_url');
            $table->timestampTz('starts_at')->nullable()->after('send_mode');
            $table->string('quiet_start', 5)->nullable()->after('starts_at');
            $table->string('quiet_end', 5)->nullable()->after('quiet_start');
            $table->timestampTz('completed_at')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['send_mode', 'starts_at', 'quiet_start', 'quiet_end', 'completed_at']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            // When the brief was last changed after creation (D-87); content saved before it was written for the old brief.
            $table->timestamp('brief_updated_at')->nullable()->after('brief');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn('brief_updated_at');
        });
    }
};

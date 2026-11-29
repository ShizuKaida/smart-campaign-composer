<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            // Which page {{link}} opens (D-79); the URL itself is built for each recipient, except a custom one.
            $table->string('link_type', 16)->nullable()->after('segment_generated_by');
            $table->string('link_category', 32)->nullable()->after('link_type');
            $table->string('link_url', 2048)->nullable()->after('link_category');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['link_type', 'link_category', 'link_url']);
        });
    }
};

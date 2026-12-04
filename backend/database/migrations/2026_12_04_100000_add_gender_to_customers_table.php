<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nullable, so a database that already has customers can migrate; the seed fills it for everyone (D-91).
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('gender', 16)->nullable()->after('last_name')->index();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('gender');
        });
    }
};

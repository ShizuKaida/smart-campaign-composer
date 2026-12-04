<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The campaign's offer on its products (D-92); null columns mean no offer.
     */
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('offer_type', 16)->nullable()->after('link_url');
            $table->unsignedTinyInteger('offer_percent')->nullable()->after('offer_type');
            $table->unsignedTinyInteger('offer_buy')->nullable()->after('offer_percent');
            $table->unsignedTinyInteger('offer_pay')->nullable()->after('offer_buy');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['offer_type', 'offer_percent', 'offer_buy', 'offer_pay']);
        });
    }
};

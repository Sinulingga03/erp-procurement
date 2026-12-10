<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->string('lead_time_unit', 10)->default('hari')->after('lead_time');
        });

        Schema::table('price_options', function (Blueprint $table) {
            $table->string('lead_time_unit', 10)->default('hari')->after('lead_time_days');
        });
    }

    public function down(): void
    {
        Schema::table('price_options', function (Blueprint $table) {
            $table->dropColumn('lead_time_unit');
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->dropColumn('lead_time_unit');
        });
    }
};

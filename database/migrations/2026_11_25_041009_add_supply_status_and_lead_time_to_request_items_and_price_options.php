<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            if (! Schema::hasColumn('request_items', 'availability')) {
                $table->string('availability', 20)->nullable()->after('notes');
            }
            if (! Schema::hasColumn('request_items', 'lead_time')) {
                $table->string('lead_time', 100)->nullable()->after('availability');
            }
        });

        Schema::table('price_options', function (Blueprint $table) {
            if (! Schema::hasColumn('price_options', 'availability')) {
                $table->string('availability', 20)->nullable()->after('brand');
            }
        });
    }

    public function down(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->dropColumn(['availability', 'lead_time']);
        });

        Schema::table('price_options', function (Blueprint $table) {
            $table->dropColumn(['availability']);
        });
    }
};

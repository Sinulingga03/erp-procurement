<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            if (! Schema::hasColumn('request_items', 'return_marked')) {
                $table->boolean('return_marked')->default(false)->after('needs_review');
            }
            if (! Schema::hasColumn('request_items', 'return_comment')) {
                $table->text('return_comment')->nullable()->after('return_marked');
            }
        });
    }

    public function down(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->dropColumn(['return_marked', 'return_comment']);
        });
    }
};

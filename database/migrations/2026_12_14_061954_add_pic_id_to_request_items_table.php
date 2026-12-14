<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->foreignId('pic_id')->nullable()->after('request_id')->constrained('users')->nullOnDelete();
            $table->index('pic_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->dropForeign(['pic_id']);
            $table->dropIndex(['pic_id']);
            $table->dropColumn('pic_id');
        });
    }
};

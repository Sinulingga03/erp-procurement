<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // requests sudah memiliki softDeletes dari migrasi 2026_10_30_041316
        Schema::table('requests', function (Blueprint $table) {
            $table->text('deleted_reason')->nullable()->after('deleted_at');
            $table->foreignId('deleted_by')->nullable()->after('deleted_reason')->constrained('users');
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->softDeletes();
            $table->text('deleted_reason')->nullable()->after('deleted_at');
            $table->foreignId('deleted_by')->nullable()->after('deleted_reason')->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropColumn('deleted_reason');
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropColumn('deleted_reason');
            $table->dropSoftDeletes();
        });
    }
};

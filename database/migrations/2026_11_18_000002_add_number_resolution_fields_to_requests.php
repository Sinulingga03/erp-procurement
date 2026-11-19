<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->string('number_source', 50)->nullable()->after('vessel_name_custom');
            $table->decimal('number_confidence', 5, 2)->nullable()->after('number_source');
            $table->boolean('number_needs_confirmation')->default(false)->after('number_confidence');
            $table->text('number_conflict_note')->nullable()->after('number_needs_confirmation');
            $table->string('number_confirmed_by_source', 50)->nullable()->after('number_conflict_note');
        });
    }

    public function down(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->dropColumn([
                'number_source',
                'number_confidence',
                'number_needs_confirmation',
                'number_conflict_note',
                'number_confirmed_by_source',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->unsignedInteger('line_no')->default(1)->after('request_id');
            $table->string('name_raw')->nullable()->after('line_no'); // teks nama item asli dari PDF
            $table->foreignId('unit_id')->nullable()->after('quantity')->constrained('units')->nullOnDelete();
            $table->text('spec')->nullable()->after('unit_id'); // spesifikasi/keterangan
            $table->boolean('needs_review')->default(false)->after('spec');
            $table->unsignedInteger('version')->default(1)->after('needs_review');
        });

        // Ubah foreign key item_id menjadi nullable (untuk item yang belum dipetakan ke master)
        // Di MySQL InnoDB, drop FK dulu, alter kolom nullable, pasang kembali FK.
        Schema::table('request_items', function (Blueprint $table) {
            $table->dropForeign(['item_id']);
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->foreignId('item_id')->nullable()->change();
            $table->foreign('item_id')->references('id')->on('items')->nullOnDelete();
            $table->index(['request_id', 'line_no']);
        });
    }

    public function down(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->dropIndex(['request_id', 'line_no']);
            $table->dropForeign(['item_id']);
            $table->dropConstrainedForeignId('unit_id');
            $table->dropColumn(['line_no', 'name_raw', 'unit_id', 'spec', 'needs_review', 'version']);
        });

        Schema::table('request_items', function (Blueprint $table) {
            $table->foreignId('item_id')->nullable(false)->change();
            $table->foreign('item_id')->references('id')->on('items');
        });
    }
};

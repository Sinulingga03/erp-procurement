<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->string('kind')->default('other')->after('file_type'); // pdf_source, quo_pdf, other
            $table->string('original_name')->nullable()->after('kind');
            $table->string('mime')->nullable()->after('original_name');
            $table->unsignedBigInteger('size')->nullable()->after('mime');
            $table->char('sha256', 64)->nullable()->after('size')->index();
            $table->boolean('is_private')->default(true)->after('sha256'); // simpan di luar public
        });

        Schema::table('items', function (Blueprint $table) {
            $table->string('normalized_name')->nullable()->after('name')->index();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('normalized_name');
        });

        Schema::table('attachments', function (Blueprint $table) {
            $table->dropIndex(['sha256']);
            $table->dropColumn(['kind', 'original_name', 'mime', 'size', 'sha256', 'is_private']);
        });
    }
};

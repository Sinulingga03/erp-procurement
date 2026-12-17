<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // extraction_runs: jejak setiap percobaan ekstraksi PDF
        Schema::create('extraction_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('requests')->cascadeOnDelete();
            $table->foreignId('attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->enum('method', ['text', 'ocr', 'llm'])->default('text');
            $table->string('parser_version')->nullable();
            $table->enum('status', ['queued', 'running', 'success', 'partial', 'failed'])->default('queued');
            $table->json('raw_output')->nullable();
            $table->json('field_confidence')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index('request_id');
            $table->index('status');
        });

        // item_aliases: alias nama barang untuk pencarian & saran
        Schema::create('item_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('alias');
            $table->string('alias_normalized')->index();
            $table->timestamps();

            $table->unique(['item_id', 'alias_normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_aliases');
        Schema::dropIfExists('extraction_runs');
    }
};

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
        Schema::create('tukar_faktur_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tukar_faktur_id')->constrained()->cascadeOnDelete();
            $table->string('document_type'); // surat_jalan, invoice_vendor, berkas_pendukung, bukti_terima
            $table->string('document_name');
            $table->string('file_path');
            $table->boolean('is_verified')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tukar_faktur_documents');
    }
};

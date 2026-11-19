<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->integer('revision_number'); // 1, 2, 3...
            $table->foreignId('company_id')->constrained(); // PT/CV pada revisi ini
            $table->foreignId('pic_id')->constrained('users'); // PIC pada revisi ini
            $table->date('revision_date');
            $table->text('revision_reason')->nullable(); // alasan revisi
            $table->json('changes_summary')->nullable(); // ringkasan perubahan vs revisi sebelumnya
            $table->enum('status', ['draft', 'sent', 'approved', 'rejected'])->default('draft');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_revisions');
    }
};

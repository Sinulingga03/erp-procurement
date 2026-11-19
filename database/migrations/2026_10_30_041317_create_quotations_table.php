<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quotation_number')->unique(); // QUO-2026-0001
            $table->foreignId('request_id')->constrained();
            $table->foreignId('company_id')->constrained(); // PT/CV pengirim
            $table->foreignId('pic_id')->constrained('users'); // PIC Admin
            $table->date('quotation_date');
            $table->enum('status', ['draft', 'sent', 'revision', 'approved', 'rejected'])->default('draft');
            $table->integer('current_revision')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};

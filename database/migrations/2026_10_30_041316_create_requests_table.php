<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number')->unique(); // REQ-2026-0001
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('vessel_id')->nullable()->constrained(); // kapal yang disuplai
            $table->foreignId('pic_id')->constrained('users'); // PIC Purchasing (User)
            $table->date('request_date');
            $table->enum('status', ['draft', 'submitted', 'in_quotation', 'po_received', 'completed', 'cancelled'])->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requests');
    }
};

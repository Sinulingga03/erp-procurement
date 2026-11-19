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
        Schema::create('vendor_pos', function (Blueprint $table) {
            $table->id();
            $table->string('po_number')->unique(); // PO-VEND-2026-0001
            $table->foreignId('company_id')->constrained(); // diterbitkan atas nama 1 dari 6 PT/CV
            $table->foreignId('vendor_id')->constrained();
            $table->foreignId('vendor_quotation_id')->nullable()->constrained();
            $table->foreignId('customer_po_id')->nullable()->constrained();
            $table->date('po_date');
            $table->integer('top_days')->default(30);
            $table->enum('status', ['draft', 'issued', 'confirmed', 'partially_received', 'fully_received', 'cancelled'])->default('draft');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_pos');
    }
};

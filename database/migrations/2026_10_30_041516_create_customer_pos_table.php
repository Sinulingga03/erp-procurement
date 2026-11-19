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
        Schema::create('customer_pos', function (Blueprint $table) {
            $table->id();
            $table->string('po_number')->unique(); // PO-CUST-2026-0001
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('vessel_id')->nullable()->constrained();
            $table->foreignId('quotation_id')->nullable()->constrained(); // link ke quotation disetujui
            $table->date('po_date');
            $table->date('delivery_due_date')->nullable();
            $table->enum('status', ['draft', 'active', 'in_delivery', 'completed', 'cancelled'])->default('draft');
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
        Schema::dropIfExists('customer_pos');
    }
};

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
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->unique(); // GR-2026-0001
            $table->foreignId('vendor_po_id')->constrained();
            $table->foreignId('received_by')->constrained('users'); // Logistik
            $table->date('receipt_date');
            $table->string('vendor_delivery_note_number')->nullable(); // surat jalan vendor
            $table->string('vendor_delivery_note_path')->nullable();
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
        Schema::dropIfExists('goods_receipts');
    }
};

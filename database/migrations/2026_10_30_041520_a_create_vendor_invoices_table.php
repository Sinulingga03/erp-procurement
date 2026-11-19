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
        Schema::create('vendor_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number'); // dari vendor
            $table->foreignId('vendor_id')->constrained();
            $table->foreignId('vendor_po_id')->constrained();
            $table->date('invoice_date');
            $table->date('received_date');
            $table->decimal('amount', 15, 2);
            $table->string('status')->default('received'); // received, matched, in_tukar_faktur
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
        Schema::dropIfExists('vendor_invoices');
    }
};

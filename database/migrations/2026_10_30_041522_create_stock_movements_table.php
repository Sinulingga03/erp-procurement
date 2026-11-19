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
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained();
            $table->foreignId('vessel_id')->nullable()->constrained(); // dialokasikan untuk kapal apa
            $table->foreignId('customer_po_id')->nullable()->constrained();
            $table->enum('type', ['in_receipt', 'out_delivery', 'adjustment']);
            $table->decimal('quantity', 15, 2);
            $table->string('reference_type'); // GoodsReceipt, DeliveryOrder
            $table->unsignedBigInteger('reference_id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};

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
        Schema::create('delivery_orders', function (Blueprint $table) {
            $table->id();
            $table->string('do_number')->unique(); // DO-0142 (auto atau manual)
            $table->boolean('is_manual_number')->default(false);
            $table->foreignId('company_id')->constrained(); // PT/CV penerbit
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('vessel_id')->nullable()->constrained(); // bisa kapal atau kantor customer
            $table->string('delivery_destination_type')->default('vessel'); // 'vessel' (kapal) atau 'office' (ATK/GA kantor)
            $table->foreignId('customer_po_id')->nullable()->constrained(); // acuan langsung dari PO customer
            $table->date('do_date');
            // Draf -> in_progress (sejak penerimaan dari vendor) -> delivered (sampai di kapal / kantor ATK/GA)
            $table->enum('status', ['draft', 'printed', 'in_progress', 'delivered', 'cancelled'])->default('draft');
            $table->string('driver_name')->nullable();
            $table->string('driver_phone')->nullable();
            $table->string('prepared_by_name')->nullable(); // nama admin pembuat
            $table->string('recipient_name')->nullable(); // nama penerima di kapal/kantor
            $table->string('signed_do_path')->nullable(); // upload bukti tanda tangan DO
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
        Schema::dropIfExists('delivery_orders');
    }
};

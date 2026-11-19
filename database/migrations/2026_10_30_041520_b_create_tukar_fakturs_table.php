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
        Schema::create('tukar_fakturs', function (Blueprint $table) {
            $table->id();
            $table->string('tf_number')->unique(); // TF-0051
            $table->foreignId('company_id')->constrained(); // PT/CV internal
            $table->foreignId('vendor_id')->constrained();
            $table->foreignId('vendor_invoice_id')->nullable()->constrained();
            $table->date('tf_date');
            $table->integer('top_days'); // TOP vendor
            $table->date('due_date'); // tf_date + top_days (bisa override)
            $table->text('due_date_override_reason')->nullable();
            $table->enum('status', ['draft', 'submitted', 'scheduled_payment', 'paid', 'cancelled'])->default('draft');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->text('notes')->nullable(); // Catatan, PO Sillo, DO Sillo
            $table->string('po_sillo')->nullable();
            $table->string('do_sillo')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tukar_fakturs');
    }
};

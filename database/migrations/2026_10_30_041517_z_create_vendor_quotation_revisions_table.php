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
        Schema::create('vendor_quotation_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_quotation_id')->constrained()->cascadeOnDelete();
            $table->integer('revision_number');
            $table->date('revision_date');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->text('revision_reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_quotation_revisions');
    }
};

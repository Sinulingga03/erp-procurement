<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. request_remark_columns: definisi kolom remark dinamis per request (Remark 1, Remark 2, dst)
        Schema::create('request_remark_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('requests')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(1); // 1, 2, 3...
            $table->string('label'); // e.g. "Part Number", "Spesifikasi", "Remark 1"
            $table->boolean('print_on_quotation')->default(true);
            $table->unsignedInteger('print_order')->default(1);
            $table->string('print_label')->nullable(); // label khusus saat cetak QUO
            $table->timestamps();

            $table->index(['request_id', 'position']);
        });

        // 2. request_item_remarks: nilai remark per baris item
        Schema::create('request_item_remarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_item_id')->constrained('request_items')->cascadeOnDelete();
            $table->foreignId('column_id')->constrained('request_remark_columns')->cascadeOnDelete();
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['request_item_id', 'column_id']);
        });

        // 3. price_options: entitas pembanding harga tak terbatas per item
        Schema::create('price_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_item_id')->constrained('request_items')->cascadeOnDelete();
            $table->string('kind')->default('vendor'); // vendor, brand, other
            $table->string('label'); // e.g. "Vendor A", "Merk Krisbow"
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->string('brand')->nullable();
            $table->decimal('cost_price', 15, 2)->default(0); // harga beli dari vendor
            $table->boolean('price_includes_tax')->default(false); // apakah harga sudah termasuk PPN
            $table->unsignedInteger('lead_time_days')->nullable();
            $table->date('valid_until')->nullable();
            $table->text('note')->nullable();
            $table->string('source')->default('manual'); // manual, history, vendor_quotation, import
            $table->boolean('is_selected')->default(false); // tepat satu yang true per item
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['request_item_id', 'is_selected']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_options');
        Schema::dropIfExists('request_item_remarks');
        Schema::dropIfExists('request_remark_columns');
    }
};

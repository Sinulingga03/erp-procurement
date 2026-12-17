<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique(); // NMS, SLM, TIP, SSM, SIM, ITN
            $table->string('name'); // PT NMS Marine Logistik
            $table->string('type')->default('PT'); // PT or CV
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('npwp')->nullable();
            $table->json('bank_accounts')->nullable(); // [{bank, account_name, account_number}]
            $table->string('logo_path')->nullable();
            $table->string('kop_surat_path')->nullable(); // header untuk cetak
            $table->json('numbering_formats')->nullable(); // format nomor per jenis dokumen
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
